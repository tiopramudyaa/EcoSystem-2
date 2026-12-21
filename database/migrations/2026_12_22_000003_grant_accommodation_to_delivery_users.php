<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Buka menu Accommodation untuk Delivery Support User dan Delivery Project User.
 *
 * Keputusan pemilik sistem: kedua role ini boleh membuat permintaan Accommodation (fungsi
 * "Create Accommodation Request"), tetapi tidak boleh menyetujuinya. Approve tetap dipegang
 * role yang diatur di Control Center > Menu Access.
 *
 * Dua slug yang diberikan: halaman `accommodation` dan fungsi `accommodation.create`. Menu ini
 * berdiri sendiri di sidebar, jadi tidak ada menu induk yang ikut dibuka.
 *
 * Sifatnya MENAMBAH, tidak menimpa grant role lain pada slug yang sama. Role diresolve lewat
 * NAMA karena ID role bisa berbeda antar database.
 */
return new class extends Migration
{
    private const ROLES = ['Delivery Support User', 'Delivery Project User'];

    private const SLUGS = ['accommodation', 'accommodation.create'];

    public function up(): void
    {
        $roleIds = DB::table('employee_role')->whereIn('name', self::ROLES)->pluck('id');
        $menus   = DB::table('menu')->whereIn('slug', self::SLUGS)->pluck('id', 'slug');

        if ($roleIds->isEmpty() || $menus->count() < count(self::SLUGS)) {
            return;
        }

        $now = now();
        foreach ($menus as $menuId) {
            foreach ($roleIds as $roleId) {
                $existing = DB::table('role_menu')->where('role_id', $roleId)->where('menu_id', $menuId);

                if ($existing->exists()) {
                    // Sudah ada (mungkin dengan izin lain): hanya pastikan boleh dilihat.
                    $existing->update(['can_view' => true, 'updated_at' => $now]);
                    continue;
                }

                DB::table('role_menu')->insert([
                    'role_id'    => $roleId,
                    'menu_id'    => $menuId,
                    'can_view'   => true,
                    'can_create' => false,
                    'can_edit'   => false,
                    'can_delete' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $this->flushCache($roleIds);
    }

    public function down(): void
    {
        $roleIds = DB::table('employee_role')->whereIn('name', self::ROLES)->pluck('id');
        $menuIds = DB::table('menu')->whereIn('slug', self::SLUGS)->pluck('id');

        if ($roleIds->isEmpty() || $menuIds->isEmpty()) {
            return;
        }

        DB::table('role_menu')->whereIn('role_id', $roleIds)->whereIn('menu_id', $menuIds)->delete();

        $this->flushCache($roleIds);
    }

    /** Izin tiap karyawan di-cache; buang supaya perubahan langsung terasa. */
    private function flushCache($roleIds): void
    {
        DB::table('employee_role_assignment')
            ->whereIn('role_id', $roleIds)
            ->pluck('employee_id')
            ->unique()
            ->each(fn ($employeeId) => Cache::forget("perm_slugs_{$employeeId}"));
    }
};
