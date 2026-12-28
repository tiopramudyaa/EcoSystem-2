<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Menu Calendar > Timesheet Review beserta slug izinnya. Sesuai aturan baku
 * MenuRegistrar, semuanya hanya aktif untuk EC Administrator; role lain
 * diberi akses lewat Control Center > Menu Access.
 *
 * Approver cadangan di form (dipakai bila project tidak punya PM, Co PM, atau
 * Lead) diisi awal dengan karyawan ECI K19002 bila ada; bisa diganti di
 * halaman Timesheet Review (Settings).
 */
return new class extends Migration
{
    private const PAGE = 'calendar.timesheet-review';

    public function up(): void
    {
        MenuRegistrar::register('calendar', [self::PAGE => 'Timesheet Review'], 4, 'page');
        MenuRegistrar::register(self::PAGE, [
            self::PAGE . '.edit'     => 'Timesheet Review - Edit',
            self::PAGE . '.export'   => 'Timesheet Review - Export',
            self::PAGE . '.settings' => 'Timesheet Review - Settings',
        ], 1, 'function');

        $key = 'timesheet_review.approver_fallback_employee_id';
        if (!DB::table('app_configs')->where('key', $key)->exists()) {
            $id = DB::table('employee')->where('eci', 'K19002')->value('employee_id');
            if ($id) {
                DB::table('app_configs')->insert([
                    'key' => $key, 'value' => (string) $id,
                    'description' => 'Timesheet Review', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        MenuRegistrar::remove([
            self::PAGE . '.edit', self::PAGE . '.export', self::PAGE . '.settings', self::PAGE,
        ]);
        DB::table('app_configs')->where('key', 'like', 'timesheet_review.%')->delete();
    }
};
