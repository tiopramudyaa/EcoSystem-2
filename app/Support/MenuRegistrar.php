<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Pendaftaran menu / slug izin baru dari migrasi.
 *
 * ATURAN BAKU (jangan diubah tanpa keputusan eksplisit):
 *
 *   Menu atau slug izin BARU selalu lahir dalam keadaan
 *   AKTIF (tercentang) HANYA untuk role EC Administrator,
 *   dan MATI untuk SELURUH role lain.
 *
 * Alasannya: pemilik sistem yang memutuskan siapa boleh apa, lewat Control
 * Center → Menu Access. Kalau migrasi ikut membagikan grant (mis. mewarisi
 * dari menu induk), izin menyebar diam-diam ke role yang tidak pernah
 * disetujui siapa pun, dan admin tidak punya cara tahu itu terjadi.
 *
 * Pemakaian di migrasi:
 *
 *     use App\Support\MenuRegistrar;
 *
 *     public function up(): void
 *     {
 *         MenuRegistrar::register('delivery.project', [
 *             'delivery-project.wricef.view' => 'WRICEF Log - View',
 *         ], 61);
 *     }
 *
 *     public function down(): void
 *     {
 *         MenuRegistrar::remove(['delivery-project.wricef.view']);
 *     }
 *
 * Kedua method sudah membuang cache `perm_slugs_*` yang terdampak, jadi
 * perubahannya langsung terasa tanpa `php artisan cache:clear` manual.
 * Lihat App\Http\Middleware\ShareMenuPermissions.
 */
class MenuRegistrar
{
    /**
     * Buat menu di bawah $parentSlug lalu beri grant HANYA ke EC Administrator.
     *
     * @param  array<string,string>  $menus  [slug => nama tampilan]
     * @param  int   $startSeq  order_seq baris pertama; berikutnya menaik.
     * @param  string $type     'function' untuk slug izin, 'menu' untuk item sidebar.
     * @return bool  false bila menu induknya belum ada (migrasi dilewati).
     */
    public static function register(string $parentSlug, array $menus, int $startSeq = 100, string $type = 'function'): bool
    {
        $parent = DB::table('menu')->where('slug', $parentSlug)->first();
        if (!$parent) {
            return false;
        }

        $seq = $startSeq;
        foreach ($menus as $slug => $name) {
            self::ensureMenu($parent->id, $slug, $name, $seq++, $type);
        }

        self::grantToAdminOnly(array_keys($menus));
        self::flushVisibilityCache();

        return true;
    }

    /**
     * Hapus menu beserta seluruh grant-nya (dipakai di down()).
     *
     * @param  string[]  $slugs
     */
    public static function remove(array $slugs): void
    {
        foreach ($slugs as $slug) {
            $menu = DB::table('menu')->where('slug', $slug)->first();
            if (!$menu) {
                continue;
            }

            $roleIds = DB::table('role_menu')->where('menu_id', $menu->id)->pluck('role_id');

            DB::table('role_menu')->where('menu_id', $menu->id)->delete();
            DB::table('menu')->where('id', $menu->id)->delete();

            self::flushPermCache($roleIds);
        }
        self::flushVisibilityCache();
    }

    /**
     * Struktur tabel menu berubah, jadi cache turunan Menu Management (cascade ke anak, induk dari menu terlindungi) harus dibuang.
     * Tidak pernah melempar galat: service atau tabelnya boleh belum ada saat migrasi lama dijalankan.
     */
    private static function flushVisibilityCache(): void
    {
        try {
            if (class_exists(\App\Services\MenuVisibilityService::class) && \Illuminate\Support\Facades\Schema::hasTable('menu_visibility')) {
                app(\App\Services\MenuVisibilityService::class)->flush();
            }
        } catch (\Throwable) {
            // diabaikan: cache hanya kedaluwarsa lewat TTL bila gagal dibuang
        }
    }

    /**
     * Beri grant slug ke EC Administrator saja, dan cabut dari role lain.
     *
     * Pencabutan disengaja: method ini adalah satu-satunya sumber kebenaran
     * untuk keadaan awal sebuah slug, jadi menjalankannya ulang selalu
     * mengembalikan slug ke kondisi baku.
     *
     * @param  string[]  $slugs
     */
    public static function grantToAdminOnly(array $slugs): void
    {
        $menuIds = DB::table('menu')->whereIn('slug', $slugs)->pluck('id');
        if ($menuIds->isEmpty()) {
            return;
        }

        $adminRoleId = self::adminRoleId();

        // Role yang cache izinnya perlu dibuang: yang kehilangan grant + admin.
        $affected = DB::table('role_menu')
            ->whereIn('menu_id', $menuIds)
            ->pluck('role_id')
            ->push($adminRoleId)
            ->unique();

        DB::table('role_menu')->whereIn('menu_id', $menuIds)->delete();

        $now  = now();
        $rows = $menuIds->map(fn ($menuId) => [
            'role_id'    => $adminRoleId,
            'menu_id'    => $menuId,
            'can_view'   => true,
            'can_create' => false,
            'can_edit'   => false,
            'can_delete' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        DB::table('role_menu')->insert($rows);

        self::flushPermCache($affected);
    }

    /**
     * Set grant sebuah slug menjadi TEPAT: EC Administrator + role yang disebut.
     *
     * Berbeda dari grantToAdminOnly(), method ini dipakai saat pemilik sistem
     * SUDAH memutuskan role mana yang boleh - jadi keputusan itu ikut tercatat
     * di migrasi, bukan cuma diklik manual di Control Center. Sama seperti
     * grantToAdminOnly(), sifatnya menimpa: role di luar daftar dicabut, dan
     * menjalankannya ulang selalu mengembalikan slug ke keadaan ini.
     *
     * Role diresolve lewat NAMA (bukan ID) karena `migrate:fresh` bisa
     * menghasilkan ID role yang berbeda dari DB produksi.
     *
     * $capabilities menentukan kotak C/E/D (Management → Roles) yang ikut
     * dicentang untuk SEMUA role penerima, selain View yang selalu aktif.
     * Kosong = hanya View, perilaku lama.
     *
     * @param  string[]  $slugs
     * @param  string[]  $roleNames     nama di employee_role.name
     * @param  string[]  $capabilities  subset dari ['create', 'edit', 'delete']
     */
    public static function grantToAdminAndRoles(array $slugs, array $roleNames, array $capabilities = []): void
    {
        $menuIds = DB::table('menu')->whereIn('slug', $slugs)->pluck('id');
        if ($menuIds->isEmpty()) {
            return;
        }

        $roleIds = DB::table('employee_role')
            ->whereIn('name', $roleNames)
            ->pluck('id')
            ->push(self::adminRoleId())
            ->unique()
            ->values();

        // Role yang cache izinnya perlu dibuang: yang kehilangan grant + yang menerima.
        $affected = DB::table('role_menu')
            ->whereIn('menu_id', $menuIds)
            ->pluck('role_id')
            ->concat($roleIds)
            ->unique();

        DB::table('role_menu')->whereIn('menu_id', $menuIds)->delete();

        $now  = now();
        $rows = [];
        foreach ($menuIds as $menuId) {
            foreach ($roleIds as $roleId) {
                $rows[] = [
                    'role_id'    => $roleId,
                    'menu_id'    => $menuId,
                    'can_view'   => true,
                    'can_create' => in_array('create', $capabilities, true),
                    'can_edit'   => in_array('edit', $capabilities, true),
                    'can_delete' => in_array('delete', $capabilities, true),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::table('role_menu')->insert($rows);

        self::flushPermCache($affected);
    }

    /**
     * ID role EC Administrator.
     *
     * Diresolve lewat NAMA (config/roles.php → admin_role_name), karena `migrate:fresh`
     * bisa menghasilkan ID role yang berbeda dari DB produksi. ID 1 hanya cadangan
     * terakhir untuk database yang rolenya belum ada.
     */
    public static function adminRoleId(): int
    {
        return (int) (DB::table('employee_role')->where('name', config('roles.admin_role_name', 'EC Administrator'))->value('id') ?? 1);
    }

    // ── internal ────────────────────────────────────────────────────────────

    private static function ensureMenu(int $parentId, string $slug, string $name, int $seq, string $type): void
    {
        if (DB::table('menu')->where('slug', $slug)->exists()) {
            return;
        }

        $now = now();

        DB::table('menu')->insert([
            'parent_id'  => $parentId,
            'name'       => $name,
            'slug'       => $slug,
            'type'       => $type,
            'route_name' => null,
            'icon'       => null,
            'order_seq'  => $seq,
            'is_active'  => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * Buang cache izin milik employee dari role yang grant-nya berubah.
     *
     * ShareMenuPermissions menyimpan daftar slug per user selama 60 menit
     * (`perm_slugs_{employee_id}`), dan invalidasinya hanya dipanggil dari
     * Role/Menu/EmployeeController. Migrasi menulis `role_menu` langsung lewat
     * DB facade, jadi tanpa ini menu baru tidak muncul sampai cache kedaluwarsa.
     */
    public static function flushPermCache($roleIds): void
    {
        if ($roleIds->isEmpty()) {
            return;
        }

        DB::table('employee_role_assignment')
            ->whereIn('role_id', $roleIds)
            ->pluck('employee_id')
            ->unique()
            ->each(function ($empId) {
                Cache::forget("perm_slugs_{$empId}");
                Cache::forget("perm_matrix_{$empId}");
            });
    }
}
