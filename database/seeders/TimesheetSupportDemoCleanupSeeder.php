<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Menghapus data buatan TimesheetSupportDemoSeeder (tiket berawalan TSSUP-, customer, support,
 * timesheet pada tiket itu, tanda tangan dan nomor form milik akun demo). Data lain tidak disentuh.
 *
 *   php artisan db:seed --class=TimesheetSupportDemoCleanupSeeder
 */
class TimesheetSupportDemoCleanupSeeder extends Seeder
{
    /** @return array<string,int> ECI => employee_id, hanya akun bertanda uji Support */
    public static function ownIds(array $ecis): array
    {
        return DB::table('employee as e')
            ->join('employee_basic_data as b', 'b.employee_id', '=', 'e.employee_id')
            ->whereIn('e.eci', $ecis)->where('b.nick_name', 'like', TimesheetSupportDemoSeeder::MARKER . '%')
            ->pluck('e.employee_id', 'e.eci')->map(fn ($id) => (int) $id)->all();
    }

    public function run(): void
    {
        $files = [];
        $hrFiles = [];
        DB::transaction(function () use (&$files, &$hrFiles) {
            $tickets = DB::table('ticket')->where('ticket_number', 'like', TimesheetSupportDemoSeeder::TICKET_PREFIX . '%')->pluck('ticket_id');
            $customers = DB::table('customer')->whereIn('customer_code', TimesheetSupportDemoSeeder::CUSTOMER_CODES)->pluck('customer_id');
            $ids = array_values(self::ownIds(array_keys(TimesheetSupportDemoSeeder::ACCOUNTS)));

            $files = DB::table('timesheet_support_signatures')->whereIn('employee_id', $ids)->pluck('signature_path')->all();
            DB::table('timesheet_support_signatures')->whereIn('employee_id', $ids)->delete();
            DB::table('timesheet_support_forms')->whereIn('employee_id', $ids)->delete();

            DB::table('timesheets')->whereIn('ticket_id', $tickets)->delete();
            $supports = DB::table('delivery_support_activities')->whereIn('ticket_id', $tickets)->pluck('delivery_support_id');
            DB::table('delivery_support_activities')->whereIn('ticket_id', $tickets)->delete();
            DB::table('delivery_support')->whereIn('id', $supports)->whereIn('client_id', $customers)->delete();
            DB::table('ticket')->whereIn('ticket_id', $tickets)->delete();
            DB::table('customer_basic_data')->whereIn('customer_id', $customers)->delete();
            DB::table('customer')->whereIn('customer_id', $customers)->delete();

            foreach (DB::table('employee_hr_profile')->whereIn('employee_id', $ids)->whereNotNull('signature_path')->pluck('signature_path') as $path) {
                $hrFiles[] = $path;
            }
            DB::table('timesheets')->whereIn('employee_id', $ids)->delete();
            // Settings yang menunjuk akun uji dikembalikan ke nilai awal (kepala Delivery Support).
            $default = DB::table('employee_basic_data')->where('first_name', 'Antonius')->where('last_name', 'like', 'Cahyadi%')->where('nick_name', 'not like', TimesheetSupportDemoSeeder::MARKER . '%')->value('employee_id');
            foreach (['approver_employee_id', 'coordinator_employee_id'] as $name) {
                if ($default && DB::table('app_configs')->where('key', 'timesheet_review_support.' . $name)->whereIn('value', array_map('strval', $ids))->exists()) {
                    DB::table('app_configs')->where('key', 'timesheet_review_support.' . $name)->update(['value' => (string) $default, 'updated_at' => now()]);
                }
            }
            foreach (['employee_hr_profile', 'employee_history', 'employee_role_assignment', 'auth_users', 'employee_basic_data', 'employee'] as $table) {
                DB::table($table)->whereIn('employee_id', $ids)->delete();
            }
            $role = DB::table('employee_role')->where('name', TimesheetSupportDemoSeeder::SETTINGS_ROLE)->value('id');
            if ($role) {
                DB::table('employee_role_assignment')->where('role_id', $role)->delete();
                DB::table('role_menu')->where('role_id', $role)->delete();
                DB::table('employee_role')->where('id', $role)->delete();
            }
            \App\Services\TimesheetSupportFormService::forgetSettings();
            foreach ($ids as $id) {
                Cache::forget("perm_slugs_{$id}");
            }
        });
        foreach ($files as $path) {
            Storage::disk('local')->delete($path);
        }
        foreach ($hrFiles as $path) {
            Storage::disk(\App\Models\EmployeeHrProfile::FILE_DISK)->delete($path);
        }
    }
}
