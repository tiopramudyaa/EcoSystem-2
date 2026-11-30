<?php

namespace App\Services\Microsoft365;

use App\Models\AuthUser;
use App\Models\M365SyncRun;
use App\Models\M365SyncSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

class M365DirectorySyncService
{
    private readonly M365IdentityConfig $identity;

    public function __construct(private readonly M365DirectoryClient $client, ?M365IdentityConfig $identity = null)
    {
        $this->identity = $identity ?? app(M365IdentityConfig::class);
    }

    public function execute(M365SyncRun $run): void
    {
        $lock = Cache::lock('m365-directory-sync', 840);
        if (! $lock->get()) {
            $run->update(['status' => 'failed', 'error' => 'Another Microsoft 365 sync is already running.', 'completed_at' => now()]);

            return;
        }

        try {
            $run->update(['status' => 'running', 'started_at' => now(), 'error' => null]);
            $setting = M365SyncSetting::current()->fresh();

            if (! filled($setting->group_id) || $run->group_id !== $setting->group_id) {
                throw new RuntimeException('The selected group changed. Run a new preview before continuing.');
            }
            if ($run->action === M365SyncRun::ACTION_SYNC && ! $setting->isEnforced()) {
                throw new RuntimeException('Enforcement is paused. Activate a fresh preview first.');
            }

            $snapshot = $this->client->directorySnapshot($setting->group_id);
            $plan = $this->buildPlan($snapshot, $setting);

            if ($run->action === M365SyncRun::ACTION_PREVIEW) {
                $this->completePreview($run, $setting, $snapshot, $plan);

                return;
            }

            if ($run->action === M365SyncRun::ACTION_ACTIVATE) {
                $preview = M365SyncRun::query()->find($run->expected_preview_run_id);
                if (! $preview || $preview->status !== 'success'
                    || $preview->action !== M365SyncRun::ACTION_PREVIEW
                    || $preview->id !== $setting->latest_preview_run_id
                    || $preview->group_id !== $setting->group_id
                    || ! hash_equals((string) $preview->snapshot_hash, $plan['hash'])) {
                    $run->update([
                        'status' => 'stale', 'snapshot_hash' => $plan['hash'],
                        'counts' => $plan['counts'], 'issues' => $plan['issues'],
                        'error' => 'Microsoft 365 changed after the preview. Review a new preview before activation.',
                        'completed_at' => now(),
                    ]);

                    return;
                }
            }

            if ($plan['counts']['conflicts'] > 0) {
                throw new RuntimeException('Identity conflicts must be resolved before enforcement can run.');
            }

            $this->applyPlan($plan, $setting, $run->action);
            $run->update([
                'status' => 'success', 'group_name' => $snapshot['group']['displayName'],
                'snapshot_hash' => $plan['hash'], 'counts' => $plan['counts'],
                'issues' => $plan['issues'], 'completed_at' => now(),
            ]);
        } catch (Throwable $e) {
            $run->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 4000), 'completed_at' => now()]);
            report($e);
        } finally {
            $lock->release();
        }
    }

    /**
     * Build a deterministic plan without writing local accounts.
     *
     * @param  array{group: array{id:string,displayName:string}, users:list<array<string,mixed>>}  $snapshot
     * @return array{hash:string,matches:array<int,array<string,mixed>>,unmatched:list<int>,counts:array<string,int>,issues:array<string,mixed>}
     */
    public function buildPlan(array $snapshot, M365SyncSetting $setting): array
    {
        $locals = AuthUser::query()->whereNotNull('employee_id')
            ->get(['id', 'employee_id', 'email', 'username', 'microsoft_oid', 'is_active', 'microsoft_sync_disabled_at']);
        $byOid = [];
        $byEmail = [];

        foreach ($locals as $local) {
            if (filled($local->microsoft_oid)) {
                $byOid[mb_strtolower($local->microsoft_oid)][] = $local->id;
            }
            foreach ([$local->email, filter_var($local->username, FILTER_VALIDATE_EMAIL) ? $local->username : null] as $email) {
                if (filled($email)) {
                    $byEmail[mb_strtolower(trim($email))][] = $local->id;
                }
            }
        }

        // Employee Data → Address → Email (Work) is the canonical corporate
        // identity. Include every currently valid work email as an alias while
        // keeping conflict detection on the owning auth_user.
        if (Schema::hasTable('employee_address') && $locals->isNotEmpty()) {
            $today = now()->toDateString();
            $localIdsByEmployee = $locals->whereNotNull('employee_id')->pluck('id', 'employee_id');
            DB::table('employee_address')
                ->whereIn('employee_id', $localIdsByEmployee->keys())
                ->whereNotNull('email_work')
                ->where('email_work', '<>', '')
                ->where(function ($query) use ($today): void {
                    $query->whereNull('valid_from')->orWhere('valid_from', '<=', $today);
                })
                ->where(function ($query) use ($today): void {
                    $query->whereNull('valid_to')->orWhere('valid_to', '>=', $today);
                })
                ->get(['employee_id', 'email_work'])
                ->each(function ($address) use (&$byEmail, $localIdsByEmployee): void {
                    $email = mb_strtolower(trim((string) $address->email_work));
                    $localId = $localIdsByEmployee->get($address->employee_id);
                    if ($email !== '' && $localId) {
                        $byEmail[$email][] = (int) $localId;
                    }
                });
        }

        $matches = [];
        $conflicts = [];
        $unmatchedGraph = [];
        $canonicalUsers = [];
        $guestCount = $disabledCount = $eligibleCount = 0;

        foreach ($snapshot['users'] as $user) {
            $oid = mb_strtolower(trim((string) ($user['id'] ?? '')));
            $aliases = $this->aliases($user);
            $isMember = strcasecmp((string) ($user['userType'] ?? ''), 'Member') === 0;
            $isEnabled = ($user['accountEnabled'] ?? false) === true;
            $canonicalUsers[] = ['id' => $oid, 'member' => $isMember, 'enabled' => $isEnabled, 'aliases' => $aliases];

            if (! $isMember) {
                $guestCount++;
            } elseif (! $isEnabled) {
                $disabledCount++;
            } else {
                $eligibleCount++;
            }

            $candidateIds = collect($byOid[$oid] ?? []);
            foreach ($aliases as $alias) {
                $candidateIds = $candidateIds->concat($byEmail[$alias] ?? []);
            }
            $candidateIds = $candidateIds->unique()->values();

            if ($candidateIds->count() > 1) {
                $conflicts[] = [
                    'microsoft' => $user['displayName'] ?? ($user['mail'] ?? $oid),
                    'local_ids' => $candidateIds->all(),
                    'reason' => 'Microsoft identity matches multiple local accounts.',
                ];

                continue;
            }
            if (! $isMember || ! $isEnabled) {
                continue;
            }

            if ($candidateIds->isEmpty()) {
                $unmatchedGraph[] = ['name' => (string) ($user['displayName'] ?? ''), 'email' => $aliases[0] ?? null];

                continue;
            }

            $localId = (int) $candidateIds->first();
            if (isset($matches[$localId])) {
                $conflicts[] = [
                    'microsoft' => $user['displayName'] ?? $oid, 'local_ids' => [$localId],
                    'reason' => 'Multiple Microsoft identities match the same local account.',
                ];
                unset($matches[$localId]);

                continue;
            }
            $matches[$localId] = [
                'oid' => (string) $user['id'], 'email' => $aliases[0] ?? null,
                'name' => (string) ($user['displayName'] ?? ''),
            ];
        }

        usort($canonicalUsers, fn (array $a, array $b): int => strcmp($a['id'], $b['id']));
        $hash = hash('sha256', json_encode(['group' => $snapshot['group']['id'], 'users' => $canonicalUsers], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $protected = $setting->break_glass_auth_user_id ? [(int) $setting->break_glass_auth_user_id] : [];
        $unmatched = $locals->pluck('id')->map(fn ($id) => (int) $id)->diff(array_keys($matches))->diff($protected)->values()->all();
        $localById = $locals->keyBy('id');
        $toDisable = collect($unmatched)->filter(fn (int $id): bool => (bool) $localById[$id]->is_active)->count();
        $toReactivate = collect(array_keys($matches))->filter(
            fn (int $id): bool => ! $localById[$id]->is_active && filled($localById[$id]->microsoft_sync_disabled_at)
        )->count();
        $toLink = collect(array_keys($matches))->filter(fn (int $id): bool => blank($localById[$id]->microsoft_oid))->count();

        return [
            'hash' => $hash, 'matches' => $matches, 'unmatched' => $unmatched,
            'counts' => [
                'graph_total' => count($snapshot['users']), 'eligible_members' => $eligibleCount,
                'guests_excluded' => $guestCount, 'disabled_excluded' => $disabledCount,
                'local_total' => $locals->count(), 'matched' => count($matches),
                'unmatched_graph' => count($unmatchedGraph), 'unmatched_local' => count($unmatched),
                'conflicts' => count($conflicts), 'to_link' => $toLink,
                'to_disable' => $toDisable, 'to_reactivate' => $toReactivate,
            ],
            'issues' => ['conflicts' => array_slice($conflicts, 0, 50), 'unmatched_graph' => array_slice($unmatchedGraph, 0, 50)],
        ];
    }

    private function completePreview(M365SyncRun $run, M365SyncSetting $setting, array $snapshot, array $plan): void
    {
        DB::transaction(function () use ($run, $setting, $snapshot, $plan): void {
            $lockedSetting = M365SyncSetting::query()->lockForUpdate()->findOrFail(1);
            if ($lockedSetting->group_id !== $run->group_id
                || $lockedSetting->break_glass_auth_user_id !== $setting->break_glass_auth_user_id) {
                throw new RuntimeException('The organization scope changed while previewing. Run a new preview.');
            }
            $run->update([
                'status' => 'success', 'group_name' => $snapshot['group']['displayName'],
                'snapshot_hash' => $plan['hash'], 'counts' => $plan['counts'],
                'issues' => $plan['issues'], 'completed_at' => now(),
            ]);
            $lockedSetting->update([
                'group_name' => $snapshot['group']['displayName'], 'latest_preview_run_id' => $run->id,
                'mode' => $lockedSetting->isEnforced() ? M365SyncSetting::MODE_ENFORCED : M365SyncSetting::MODE_PREVIEW,
            ]);
        });
    }

    private function applyPlan(array $plan, M365SyncSetting $setting, string $action): void
    {
        DB::transaction(function () use ($plan, $setting, $action): void {
            $lockedSetting = M365SyncSetting::query()->lockForUpdate()->findOrFail(1);
            if ($lockedSetting->group_id !== $setting->group_id
                || $lockedSetting->break_glass_auth_user_id !== $setting->break_glass_auth_user_id
                || ($action === M365SyncRun::ACTION_SYNC && ! $lockedSetting->isEnforced())
                || ($action === M365SyncRun::ACTION_ACTIVATE
                    && $lockedSetting->latest_preview_run_id !== $setting->latest_preview_run_id)) {
                throw new RuntimeException('The organization scope or enforcement state changed while syncing. No accounts were changed.');
            }
            $this->assertBreakGlass($lockedSetting);
            $now = now();
            $newlyDisabled = [];

            foreach ($plan['matches'] as $authUserId => $identity) {
                $user = AuthUser::query()->lockForUpdate()->findOrFail($authUserId);
                $reactivate = ! $user->is_active && filled($user->microsoft_sync_disabled_at)
                    && ! \App\Support\OrangeHrmDirectory::isFormer((int) $user->employee_id);
                $user->forceFill([
                    'microsoft_oid' => $identity['oid'],
                    'microsoft_email' => $identity['email'],
                    'microsoft_linked_at' => $user->microsoft_linked_at ?: $now,
                    'microsoft_sync_managed' => true, 'microsoft_last_synced_at' => $now,
                    'microsoft_sync_disabled_at' => null, 'microsoft_sync_disabled_reason' => null,
                    'is_active' => $reactivate ? true : $user->is_active,
                ])->save();
            }

            foreach ($plan['unmatched'] as $authUserId) {
                $user = AuthUser::query()->lockForUpdate()->findOrFail($authUserId);
                $values = ['microsoft_sync_managed' => true, 'microsoft_last_synced_at' => $now];
                if ($user->is_active) {
                    $values += [
                        'is_active' => false, 'remember_token' => null,
                        'microsoft_sync_disabled_at' => $now,
                        'microsoft_sync_disabled_reason' => 'Not an enabled member of the selected Microsoft 365 security group.',
                    ];
                    $newlyDisabled[] = $user->id;
                }
                $user->forceFill($values)->save();
            }

            if ($newlyDisabled !== []) {
                DB::table('sessions')->whereIn('user_id', $newlyDisabled)->delete();
                DB::table('personal_access_tokens')->where('tokenable_type', AuthUser::class)
                    ->whereIn('tokenable_id', $newlyDisabled)->delete();
            }
            $lockedSetting->update([
                'mode' => $action === M365SyncRun::ACTION_ACTIVATE
                    ? M365SyncSetting::MODE_ENFORCED
                    : $lockedSetting->mode,
            ]);
        });
    }

    private function assertBreakGlass(M365SyncSetting $setting): void
    {
        $user = $setting->breakGlassUser()->first();
        if (! $user || ! $user->is_active || blank($user->password) || ! $user->employee_id) {
            throw new RuntimeException('A live local break-glass administrator with a password is required.');
        }
        $isAdmin = DB::table('employee_role_assignment as era')->join('employee_role as er', 'er.id', '=', 'era.role_id')
            ->where('era.employee_id', $user->employee_id)
            ->where('er.name', config('roles.admin_role_name', 'EC Administrator'))->exists();
        if (! $isAdmin) {
            throw new RuntimeException('The break-glass account must have the EC Administrator role.');
        }
    }

    /** @return list<string> */
    private function aliases(array $user): array
    {
        $aliases = [$user['mail'] ?? null, $user['userPrincipalName'] ?? null];
        foreach (($user['proxyAddresses'] ?? []) as $proxy) {
            if (is_string($proxy) && str_contains($proxy, ':')) {
                [, $proxy] = explode(':', $proxy, 2);
                $aliases[] = $proxy;
            }
        }

        return collect($aliases)
            ->filter(fn ($email) => is_string($email) && filter_var(trim($email), FILTER_VALIDATE_EMAIL))
            ->map(fn (string $email): string => mb_strtolower(trim($email)))
            ->unique()->values()->all();
    }
}
