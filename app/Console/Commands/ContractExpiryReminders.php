<?php

namespace App\Console\Commands;

use App\Models\Notification;
use App\Services\Contracts\ContractExpiryAlert;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Rings the bell of everyone whose role can view the Contract menu (and External Contract for consultant contracts)
 * while active contracts end within the warning window (hc_contract.expiry_alert: 3 months by default).
 *
 * `--dry-run` only counts. One reminder per person and scope per `remind_every_days` days.
 */
class ContractExpiryReminders extends Command
{
    protected $signature = 'contracts:expiry-reminders {--dry-run : Count what would be sent, send nothing}';

    protected $description = 'Notify contract managers that contracts are ending within the warning window';

    public function handle(ContractExpiryAlert $alert): int
    {
        $cfg = config('hc_contract.expiry_alert');
        if (!($cfg['enabled'] ?? false)) {
            return self::SUCCESS;
        }

        $dry = (bool) $this->option('dry-run');
        $days = $alert->days();
        $every = max(1, (int) ($cfg['remind_every_days'] ?? 7));
        $sent = 0;

        foreach ($cfg['audiences'] as $scope => $a) {
            $count = $alert->countFor($scope);
            if ($count < 1) {
                continue;
            }
            $who = $scope === 'external' ? 'consultant' : 'employee';
            $text = "{$count} {$who} contract(s) will end within {$days} days. Review and renew them before they expire.";
            $link = route($a['route']);

            foreach ($this->holders($a['slug']) as $employeeId) {
                $already = Notification::where('employee_id', $employeeId)->where('type', 'contract_expiry_alert')
                    ->where('link', $link)->where('created_at', '>=', now()->subDays($every - 1)->startOfDay())->exists();
                if ($already) {
                    continue;
                }
                if (!$dry) {
                    Notification::create(['employee_id' => $employeeId, 'type' => 'contract_expiry_alert', 'preview' => $text, 'link' => $link]);
                }
                $sent++;
            }
        }

        $this->info(($dry ? '[DRY RUN] Would send ' : 'Sent ') . $sent . ' reminder(s).');

        return self::SUCCESS;
    }

    /** Active employees with any role whose View box of the menu is on. @return int[] */
    private function holders(string $slug): array
    {
        return DB::table('employee_role_assignment as ra')
            ->join('role_menu as rm', 'rm.role_id', '=', 'ra.role_id')
            ->join('menu as m', 'm.id', '=', 'rm.menu_id')
            ->join('employee as e', 'e.employee_id', '=', 'ra.employee_id')
            ->where('m.slug', $slug)->where('m.is_active', true)->where('rm.can_view', 1)->where('e.is_active', 1)
            ->distinct()->pluck('ra.employee_id')->map(fn ($id) => (int) $id)->all();
    }
}
