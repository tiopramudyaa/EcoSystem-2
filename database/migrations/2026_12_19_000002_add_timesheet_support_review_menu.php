<?php

use App\Models\AppConfig;
use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Hak akses tab Support di Calendar > Timesheet Review.
 *
 *   calendar.timesheet-review.support          View / Create / Edit / Delete (kolom CRUD di Menu Access)
 *   calendar.timesheet-review.support.export   Export Excel dan PDF
 *   calendar.timesheet-review.support.sign     Generate dan hapus tanda tangan
 *   calendar.timesheet-review.support.settings Settings tab Support
 *
 * Aturan baku MenuRegistrar: slug baru hanya aktif untuk EC Administrator, dan
 * administrator di sini diberi CRUD penuh pada slug utama. Role "Timesheet Support
 * Reviewer" adalah role baru (tidak mengubah role yang sudah ada) dan diberi View,
 * Create, Edit, Delete, Export, dan Sign; Settings tidak.
 * Create, Edit, dan Delete baru dipakai saat koreksi entri Support (fase 2).
 */
return new class extends Migration
{
    private const PAGE = 'calendar.timesheet-review';
    private const MAIN = 'calendar.timesheet-review.support';
    private const ROLE = 'Timesheet Support Reviewer';
    private const DEFAULT_PM = 'antonius cahyadi';

    public function up(): void
    {
        MenuRegistrar::register(self::PAGE, [
            self::MAIN                  => 'Timesheet Review Support',
            self::MAIN . '.export'      => 'Timesheet Review Support - Export',
            self::MAIN . '.sign'        => 'Timesheet Review Support - Signature',
            self::MAIN . '.settings'    => 'Timesheet Review Support - Settings',
        ], 10, 'function');

        $now = now();
        $adminId = MenuRegistrar::adminRoleId();
        $mainId = DB::table('menu')->where('slug', self::MAIN)->value('id');
        if ($mainId) {
            DB::table('role_menu')->where(['role_id' => $adminId, 'menu_id' => $mainId])
                ->update(['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => true, 'updated_at' => $now]);
        }

        $roleId = DB::table('employee_role')->where('name', self::ROLE)->value('id');
        if (!$roleId) {
            $roleId = DB::table('employee_role')->insertGetId([
                'name' => self::ROLE,
                'description' => 'Reviews, signs and exports support timesheets (Calendar > Timesheet Review > Support).',
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        $grants = [
            'calendar' => [1, 0, 0, 0],
            self::PAGE => [1, 0, 0, 0],
            self::MAIN => [1, 1, 1, 1],
            self::MAIN . '.export' => [1, 0, 0, 0],
            self::MAIN . '.sign' => [1, 0, 0, 0],
        ];
        foreach ($grants as $slug => [$v, $c, $e, $d]) {
            $id = DB::table('menu')->where('slug', $slug)->value('id');
            if ($id) {
                DB::table('role_menu')->updateOrInsert(
                    ['role_id' => $roleId, 'menu_id' => $id],
                    ['can_view' => (bool) $v, 'can_create' => (bool) $c, 'can_edit' => (bool) $e, 'can_delete' => (bool) $d, 'created_at' => $now, 'updated_at' => $now]
                );
            }
        }

        // Approved By dan SAP PM / Coordinator awal: Antonius Cahyadi (bila tepat satu karyawan aktif yang namanya diawali itu).
        $pm = DB::table('employee as e')->join('employee_basic_data as b', 'b.employee_id', '=', 'e.employee_id')
            ->where('e.is_active', 1)
            ->whereRaw("LOWER(TRIM(CONCAT(COALESCE(b.first_name,''),' ',COALESCE(b.last_name,'')))) LIKE ?", [self::DEFAULT_PM . '%'])
            ->pluck('e.employee_id');
        foreach (['approver_employee_id', 'coordinator_employee_id'] as $key) {
            if ($pm->count() === 1 && !DB::table('app_configs')->where('key', 'timesheet_review_support.' . $key)->exists()) {
                AppConfig::set('timesheet_review_support.' . $key, (string) $pm->first(), 'Timesheet Review Support');
            }
        }
        Cache::forget('timesheet_review_support_settings');

        foreach (DB::table('employee_role_assignment')->whereIn('role_id', [$adminId, $roleId])->pluck('employee_id') as $id) {
            Cache::forget("perm_slugs_{$id}");
        }
    }

    public function down(): void
    {
        $roleId = DB::table('employee_role')->where('name', self::ROLE)->value('id');
        if ($roleId) {
            $members = DB::table('employee_role_assignment')->where('role_id', $roleId)->pluck('employee_id');
            DB::table('employee_role_assignment')->where('role_id', $roleId)->delete();
            DB::table('role_menu')->where('role_id', $roleId)->delete();
            DB::table('employee_role')->where('id', $roleId)->delete();
            foreach ($members as $id) {
                Cache::forget("perm_slugs_{$id}");
            }
        }
        MenuRegistrar::remove([self::MAIN . '.settings', self::MAIN . '.sign', self::MAIN . '.export', self::MAIN]);
        DB::table('app_configs')->where('key', 'like', 'timesheet_review_support.%')->delete();
        Cache::forget('timesheet_review_support_settings');
    }
};
