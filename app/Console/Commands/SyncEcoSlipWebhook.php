<?php

namespace App\Console\Commands;

use App\Http\Controllers\EcoSlipActualAttendanceController;
use App\Http\Controllers\EcoSlipEmployeeController;
use App\Http\Controllers\EcoSlipInternalTimesheetController;
use App\Models\AppConfig;
use App\Services\HolidayService;
use App\Support\EcoSlipIntegration;
use App\Support\EcoSlipWebhook;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class SyncEcoSlipWebhook extends Command
{
    protected $signature = 'ecoslip:sync-webhook';
    protected $description = 'Detect changed HCM exports and deliver EcoSlip callbacks';

    public function handle(EcoSlipWebhook $webhook, HolidayService $holidays): int
    {
        $settings = EcoSlipIntegration::settings();
        if (!$settings['enabled'] || $settings['revision'] === '') {
            return self::SUCCESS;
        }

        $current = CarbonImmutable::now('Asia/Jakarta')->startOfMonth();
        $months = [$current->subMonth()->format('Y-m'), $current->format('Y-m')];
        $snapshots = ['employees' => [''], 'attendance' => $months, 'internal-timesheets' => $months];

        $failed = false;
        foreach ($snapshots as $dataset => $periods) {
            if (!EcoSlipIntegration::datasetEnabled($dataset, $settings)) {
                continue;
            }
            foreach ($periods as $month) {
                try {
                    $response = match ($dataset) {
                        'employees' => app(EcoSlipEmployeeController::class)->snapshot(),
                        'attendance' => app(EcoSlipActualAttendanceController::class)->monthlySnapshot($month, $holidays),
                        'internal-timesheets' => app(EcoSlipInternalTimesheetController::class)->snapshot($month),
                    };
                    if ($response->getStatusCode() !== 200) {
                        throw new RuntimeException('Snapshot response exceeded a limit.');
                    }
                    $rows = $response->getData(true)[$dataset === 'employees' ? 'employees' : 'rows'];
                    $fingerprint = hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
                    $this->enqueue($settings['revision'], $dataset, $month, $fingerprint);
                } catch (Throwable $error) {
                    $failed = true;
                    $this->error("Could not check {$dataset} {$month} (".$error::class.').');
                }
            }
        }

        $this->deliver($settings, $webhook);
        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function enqueue(string $revision, string $dataset, string $month, string $fingerprint): void
    {
        DB::transaction(static function () use ($revision, $dataset, $month, $fingerprint): void {
            $config = AppConfig::where('key', EcoSlipIntegration::KEY)->lockForUpdate()->first();
            $current = json_decode($config?->value ?? '[]', true);
            if (!($current['enabled'] ?? false) || ($current['revision'] ?? null) !== $revision) {
                return;
            }
            $table = DB::table('ecoslip_outbox');
            $last = (clone $table)->where(compact('revision', 'dataset', 'month'))->latest('id')->value('fingerprint');
            if ($last === $fingerprint) {
                return;
            }
            $time = now();
            $table->insert(compact('revision', 'dataset', 'month', 'fingerprint') + [
                'event_id' => (string) Str::uuid(), 'created_at' => $time, 'available_at' => $time,
            ]);
        });
    }

    private function deliver(array $settings, EcoSlipWebhook $webhook): void
    {
        $events = DB::table('ecoslip_outbox')->where('revision', $settings['revision'])->whereNull('finished_at')
            ->where('available_at', '<=', now())->orderBy('available_at')->orderBy('id')->limit(20)->get();
        foreach ($events as $event) {
            $current = EcoSlipIntegration::settings();
            if (!$current['enabled'] || $current['revision'] !== $settings['revision']) {
                return;
            }

            // A lease suppresses concurrent delivery and lets an interrupted command resume.
            $lease = now()->addMinute();
            $row = DB::table('ecoslip_outbox')->where('id', $event->id)->whereNull('finished_at')
                ->where('available_at', $event->available_at);
            if ($row->update(['available_at' => $lease]) !== 1) {
                continue;
            }

            $attempts = $event->attempts + 1;
            try {
                $webhook->send($current, $event->dataset, $event->month ?: null, $event->event_id);
                $changes = ['finished_at' => now(), 'error' => null];
            } catch (RuntimeException $error) {
                $changes = [
                    'error' => $error->getMessage(),
                    'finished_at' => $attempts >= 6 ? now() : null,
                    'available_at' => now()->addMinutes(2 ** ($attempts - 1)),
                ];
            } catch (Throwable) {
                $changes = [
                    'error' => 'Callback delivery failed.',
                    'finished_at' => $attempts >= 6 ? now() : null,
                    'available_at' => now()->addMinutes(2 ** ($attempts - 1)),
                ];
            }
            DB::table('ecoslip_outbox')->where('id', $event->id)->where('available_at', $lease)
                ->update($changes + ['attempts' => $attempts]);
        }
    }
}
