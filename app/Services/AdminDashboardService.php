<?php

namespace App\Services;

use App\Support\SessionPayloadDecoder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Everything the system admin's Dashboard shows beyond the four Control Panel counters: who is online, sign-in
 * trouble, accounts without 2FA, the newest security events, failed jobs and audit entries, plus the scheduler, queue,
 * disk and backup state.
 *
 * Each block is read on its own and falls back to an empty value when its table is missing or the read fails, so one
 * broken source never takes the whole Dashboard down (it is logged instead). Every list is short (a handful of rows);
 * the full detail stays on the Control Center page each block links to.
 */
class AdminDashboardService
{
    /** Failed sign-ins in 24 hours from which the Dashboard raises it as something to look at. */
    public const FAILED_LOGIN_ALERT = 20;

    /** A backup older than this many hours is flagged. */
    public const BACKUP_MAX_AGE_HOURS = 48;

    /** Blocks whose read failed during the current snapshot() call, so the Dashboard can say "could not be read" instead of showing a calm empty value. */
    private static array $unavailable = [];

    public static function snapshot(): array
    {
        self::$unavailable = [];
        $status = self::safe('schedule', [], fn () => ScheduleMonitorService::getStatusData());

        $snapshot = [
            'online_sessions'  => self::safe('online_sessions', 0, fn () => self::onlineSessions()),
            'failed_logins'    => self::safe('failed_logins', ['count' => 0, 'recent' => []], fn () => self::failedLogins()),
            'accounts_no_2fa'  => self::safe('accounts_no_2fa', 0, fn () => self::accountsWithoutTwoFactor()),
            'security_events'  => self::safe('security_events', [], fn () => self::recentSecurityEvents()),
            'failed_jobs'      => self::safe('failed_jobs', [], fn () => self::recentFailedJobs()),
            'audit'            => self::safe('audit', [], fn () => self::recentAudit()),
            'schedule_tasks'   => self::orderTasks($status),
            'queues'           => self::safe('queues', [], fn () => ScheduleMonitorService::getQueueHealth()),
            'disk'             => self::safe('disk', ['available' => false], fn () => ScheduleMonitorService::getDiskSpace()),
            'backup'           => self::safe('backup', ['count' => 0, 'last_at' => null], fn () => self::backupState()),
            'system_lock'      => self::safe('system_lock', ['is_locked' => false], fn () => SystemLockService::state()),
            'locked_accounts'  => self::safe('locked_accounts', [], fn () => self::lockedAccounts()),
        ];

        $snapshot['unavailable'] = array_values(array_unique(self::$unavailable));

        return $snapshot;
    }

    private static function safe(string $block, mixed $fallback, callable $read): mixed
    {
        try {
            return $read();
        } catch (Throwable $e) {
            self::$unavailable[] = $block;
            Log::warning('AdminDashboardService: block unavailable', ['block' => $block, 'error' => $e->getMessage()]);

            return $fallback;
        }
    }

    /** Signed-in people seen in the last 15 minutes. Guests on the login page have no user in the payload and are not counted. */
    private static function onlineSessions(): int
    {
        $since = now()->subMinutes(15)->timestamp;
        $ids = [];

        foreach (DB::table('sessions')->where('last_activity', '>', $since)->select('payload')->limit(500)->get() as $row) {
            $user = SessionPayloadDecoder::decode($row->payload);
            if (!empty($user['id'])) {
                $ids[$user['id']] = true;
            }
        }

        return count($ids);
    }

    private static function failedLogins(): array
    {
        $base = DB::table('login_activity')->where('status', 'failed')->where('created_at', '>=', now()->subDay());

        return [
            'count'  => (clone $base)->count(),
            'recent' => (clone $base)->orderByDesc('created_at')->limit(5)
                ->get(['user_name', 'ip_address', 'created_at'])
                ->map(fn ($r) => [
                    'who' => $r->user_name ?: 'Unknown account',
                    'ip'  => $r->ip_address,
                    'at'  => self::ago($r->created_at),
                    'at_full' => self::full($r->created_at),
                ])->all(),
        ];
    }

    /** Active, not blocked accounts that have not confirmed a 2FA app. */
    private static function accountsWithoutTwoFactor(): int
    {
        return DB::table('auth_users as a')
            ->join('employee as e', 'e.employee_id', '=', 'a.employee_id')
            ->where('e.is_active', true)
            ->where(fn ($q) => $q->whereNull('a.two_factor_secret')->orWhereNull('a.two_factor_confirmed_at'))
            ->count();
    }

    private static function recentSecurityEvents(): array
    {
        return DB::table('security_events')->where('status', 'open')
            ->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'high' THEN 2 WHEN 'medium' THEN 3 ELSE 4 END")
            ->orderByDesc('created_at')->limit(6)
            ->get(['severity', 'module', 'title', 'ip_address', 'created_at'])
            ->map(fn ($r) => [
                'severity' => $r->severity,
                'module'   => $r->module,
                'title'    => $r->title,
                'ip'       => $r->ip_address,
                'at'       => self::ago($r->created_at),
                'at_full'  => self::full($r->created_at),
            ])->all();
    }

    private static function recentFailedJobs(): array
    {
        return DB::table('failed_jobs')->orderByDesc('failed_at')->limit(5)
            ->get(['queue', 'payload', 'exception', 'failed_at'])
            ->map(function ($r) {
                $payload = json_decode((string) $r->payload, true);
                $name = $payload['displayName'] ?? ($payload['job'] ?? 'Job');

                return [
                    'job'   => class_basename((string) $name),
                    'queue' => $r->queue,
                    'error' => mb_strimwidth($firstLine = trim(strtok((string) $r->exception, "\n") ?: ''), 0, 140, '...'),
                    'error_full' => mb_strimwidth($firstLine, 0, 500, '...'),
                    'at'    => self::ago($r->failed_at),
                    'at_full' => self::full($r->failed_at),
                ];
            })->all();
    }

    /** Accounts locked out right now (too many failed sign-ins), soonest to unlock first. */
    private static function lockedAccounts(): array
    {
        return DB::table('auth_users as a')
            ->leftJoin('employee_basic_data as b', 'b.employee_id', '=', 'a.employee_id')
            ->where('a.locked_until', '>', now())
            ->orderBy('a.locked_until')->limit(5)
            ->get(['a.email', 'b.first_name', 'b.last_name', 'a.locked_until'])
            ->map(fn ($r) => [
                'who'   => trim((($r->first_name ?? '') . ' ' . ($r->last_name ?? ''))) ?: ($r->email ?: 'Unknown account'),
                'email' => $r->email,
                'until' => \Carbon\Carbon::parse($r->locked_until)->diffForHumans(['parts' => 1, 'syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE]),
                'until_full' => self::full($r->locked_until),
            ])->all();
    }

    private static function recentAudit(): array
    {
        return DB::table('audit_logs')->orderByDesc('created_at')->limit(6)
            ->get(['module', 'event', 'description', 'actor_name', 'created_at'])
            ->map(fn ($r) => [
                'module' => $r->module,
                'event'  => $r->event,
                'text'   => mb_strimwidth((string) ($r->description ?: $r->event), 0, 110, '...'),
                'actor'  => $r->actor_name ?: 'System',
                'at'     => self::ago($r->created_at),
            ])->all();
    }

    /** Tasks that need attention first (failed, stale, never run), then the rest by name. */
    private static function orderTasks(array $tasks): array
    {
        $rank = fn (array $t) => ($t['status'] === 'failed' ? 0 : ($t['status'] === 'never_run' ? 1 : ($t['is_stale'] ? 2 : 3)));
        usort($tasks, fn ($a, $b) => [$rank($a), $a['label']] <=> [$rank($b), $b['label']]);

        return $tasks;
    }

    private static function backupState(): array
    {
        // Same place and file types as Control Center > Backup. Cached briefly: it walks a directory.
        return Cache::remember('admin_dashboard_backup_state', now()->addMinutes(5), function () {
            $disk  = Storage::disk('local');
            $files = $disk->exists('backups') ? $disk->files('backups') : [];
            $times = [];
            foreach ($files as $f) {
                if (str_ends_with($f, '.sql') || str_ends_with($f, '.sql.gz')) {
                    $times[] = $disk->lastModified($f);
                }
            }

            return [
                'count'   => count($times),
                'last_at' => $times ? date('Y-m-d H:i:s', max($times)) : null,
                'last_ago' => $times ? self::ago(date('Y-m-d H:i:s', max($times))) : null,
                'age_hours' => $times ? (int) floor((time() - max($times)) / 3600) : null,
            ];
        });
    }

    private static function full($datetime): string
    {
        return $datetime ? \Carbon\Carbon::parse($datetime)->format('d M Y H:i') : '';
    }

    private static function ago($datetime): string
    {
        return $datetime ? \Carbon\Carbon::parse($datetime)->diffForHumans() : '-';
    }
}
