<?php

namespace Database\Seeders;

use App\Services\TimesheetSignatureService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Menghapus semua data buatan TimesheetDemoSeeder, termasuk yang ditambahkan penguji
 * memakai akun atau project demo. Data lain tidak disentuh.
 *
 *   php artisan db:seed --class=TimesheetDemoCleanupSeeder
 */
class TimesheetDemoCleanupSeeder extends Seeder
{
    /**
     * Hanya karyawan yang ber-ECI demo DAN bertanda demo, supaya karyawan asli
     * yang kebetulan ber-ECI sama tidak pernah ikut terhapus.
     *
     * @param  string[]  $ecis
     * @return array<string,int> ECI => employee_id
     */
    public static function demoIds(array $ecis): array
    {
        return DB::table('employee as e')
            ->join('employee_basic_data as b', 'b.employee_id', '=', 'e.employee_id')
            ->whereIn('e.eci', $ecis)
            ->where('b.nick_name', 'like', TimesheetDemoSeeder::MARKER . '%')
            ->pluck('e.employee_id', 'e.eci')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function run(): void
    {
        $ids = array_values(self::demoIds(array_keys(TimesheetDemoSeeder::ACCOUNTS)));
        $customers = DB::table('customer')->where('customer_code', TimesheetDemoSeeder::CUSTOMER_CODE)->pluck('customer_id')->all();
        $projects = DB::table('delivery_projects')->whereIn('io_number', TimesheetDemoSeeder::PROJECTS)->whereIn('client_id', $customers)->pluck('id')->all();
        $files = []; // [disk, path], dihapus setelah transaksi berhasil

        DB::transaction(function () use ($ids, $customers, $projects, &$files) {
            TimesheetApprovalScenarioSeeder::purge();
            $demoBatches = DB::table('timesheet_approval_batches')->where(fn ($q) => $q->whereIn('employee_id', $ids)->orWhereIn('delivery_project_id', $projects))->pluck('id');
            DB::table('timesheet_approval_steps')->whereIn('batch_id', $demoBatches)->delete();
            DB::table('timesheet_approval_batches')->whereIn('id', $demoBatches)->delete();
            $signatures = DB::table('timesheet_signatures')->where(fn ($q) => $q
                ->whereIn('employee_id', $ids)->orWhereIn('signer_employee_id', $ids)->orWhereIn('delivery_projects_id', $projects));
            foreach ((clone $signatures)->pluck('signature_path') as $path) {
                $files[] = [TimesheetSignatureService::DISK, $path];
            }
            $signatures->delete();

            foreach (DB::table('employee_hr_profile')->whereIn('employee_id', $ids)->whereNotNull('signature_path')->pluck('signature_path') as $path) {
                $files[] = [\App\Models\EmployeeHrProfile::FILE_DISK, $path];
            }

            DB::table('timesheets')->where(fn ($q) => $q->whereIn('employee_id', $ids)->orWhereIn('delivery_projects_id', $projects))->delete();
            $activities = DB::table('delivery_project_activities')->whereIn('delivery_projects_id', $projects)->pluck('id');
            DB::table('activity_employee')->whereIn('delivery_project_activity_id', $activities)->delete();
            DB::table('delivery_project_activities')->whereIn('delivery_projects_id', $projects)->delete();
            $costs = DB::table('delivery_project_costs')->whereIn('delivery_projects_id', $projects)->pluck('id');
            DB::table('delivery_project_cost_items')->whereIn('delivery_project_cost_id', $costs)->delete();
            DB::table('delivery_project_cost_release_schedules')->whereIn('delivery_project_cost_id', $costs)->delete();
            DB::table('delivery_project_costs')->whereIn('delivery_projects_id', $projects)->delete();
            DB::table('delivery_project_phases')->whereIn('delivery_projects_id', $projects)->delete();
            DB::table('delivery_project_employee')->whereIn('delivery_projects_id', $projects)->delete();
            DB::table('delivery_projects')->whereIn('id', $projects)->delete();
            DB::table('customer_basic_data')->whereIn('customer_id', $customers)->delete();
            DB::table('customer')->whereIn('customer_id', $customers)->delete();

            $approverRole = DB::table('employee_role')->where('name', TimesheetApprovalScenarioSeeder::ROLE)->value('id');
            if ($approverRole) {
                DB::table('employee_role_assignment')->where('role_id', $approverRole)->delete();
                DB::table('role_menu')->where('role_id', $approverRole)->delete();
                DB::table('employee_role')->where('id', $approverRole)->delete();
            }
            foreach (['employee_qualification', 'employee_hr_profile', 'employee_history', 'employee_role_assignment', 'auth_users', 'employee_basic_data', 'employee'] as $table) {
                DB::table($table)->whereIn('employee_id', $ids)->delete();
            }

            $role = DB::table('employee_role')->where('name', TimesheetDemoSeeder::SETTINGS_ROLE)->value('id');
            if ($role) {
                DB::table('employee_role_assignment')->where('role_id', $role)->delete();
                DB::table('role_menu')->where('role_id', $role)->delete();
                DB::table('employee_role')->where('id', $role)->delete();
            }
        });

        foreach ($files as [$disk, $path]) {
            Storage::disk($disk)->delete($path);
        }
        foreach ($ids as $id) {
            Cache::forget("perm_slugs_{$id}");
        }

        $this->command?->info('Data demo dihapus: ' . count($ids) . ' akun, ' . count($projects) . ' project.');
    }
}
