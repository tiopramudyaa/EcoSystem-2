<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Timesheet Review: izin dipecah per aksi (View, Create, Edit, Delete, Export,
 * Settings) supaya bisa dicentang per role di Menu Access, dan dibuat role
 * khusus "Timesheet Reviewer".
 *
 * Aturan baku MenuRegistrar tetap berlaku untuk slug baru (hanya EC
 * Administrator). Role Timesheet Reviewer adalah role baru, jadi ia diberi
 * grant langsung di sini; role lain tidak disentuh. Settings sengaja tidak
 * diberikan ke role ini.
 */
return new class extends Migration
{
    private const PAGE = 'calendar.timesheet-review';
    private const ROLE = 'Timesheet Reviewer';

    public function up(): void
    {
        MenuRegistrar::register(self::PAGE, [
            self::PAGE . '.create' => 'Timesheet Review - Create',
            self::PAGE . '.delete' => 'Timesheet Review - Delete',
        ], 4, 'function');

        $roleId = DB::table('employee_role')->where('name', self::ROLE)->value('id');
        if (!$roleId) {
            $roleId = DB::table('employee_role')->insertGetId([
                'name'        => self::ROLE,
                'description' => 'Reviews, corrects and exports project timesheets (Calendar > Timesheet Review).',
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
        }

        $slugs = ['calendar', self::PAGE, self::PAGE . '.create', self::PAGE . '.edit', self::PAGE . '.delete', self::PAGE . '.export'];
        $now = now();
        foreach (DB::table('menu')->whereIn('slug', $slugs)->pluck('id') as $menuId) {
            DB::table('role_menu')->updateOrInsert(
                ['role_id' => $roleId, 'menu_id' => $menuId],
                ['can_view' => true, 'can_create' => false, 'can_edit' => false, 'can_delete' => false, 'created_at' => $now, 'updated_at' => $now]
            );
        }

        // Izin dihitung dari semua role karyawan lalu di-cache; role baru belum punya anggota, jadi tidak ada cache yang perlu dibuang.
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
        MenuRegistrar::remove([self::PAGE . '.create', self::PAGE . '.delete']);
    }
};
