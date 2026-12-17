<?php

use App\Services\MenuVisibilityService;
use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menu Management: status tampil per slug menu (global, bukan per role) dan daftar menu yang dilindungi.
 *
 * Tanpa baris = tampil normal. 'hidden' = hilang dari sidebar saja, 'disabled' = hilang dari sidebar dan URL/API ditutup.
 * Menu yang dilindungi tidak bisa disembunyikan atau dinonaktifkan; yang `locked` juga tidak bisa dilepas dari daftar ini.
 * Menu baru mengikuti aturan baku MenuRegistrar: hanya EC Administrator.
 */
return new class extends Migration
{
    private const PAGE = 'management.menu-settings';

    public function up(): void
    {
        if (!Schema::hasTable('menu_visibility')) {
            Schema::create('menu_visibility', function (Blueprint $table) {
                $table->string('menu_slug', 100)->primary();
                $table->string('state', 10);
                $table->string('reason', 255)->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('menu_protected')) {
            Schema::create('menu_protected', function (Blueprint $table) {
                $table->string('menu_slug', 100)->primary();
                $table->string('reason', 255)->nullable();
                $table->boolean('locked')->default(false);
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        $now = now();
        $defaults = [
            ['dashboard',               'Halaman awal setelah login',                  false],
            ['my-profile',              'Profil sendiri',                              false],
            ['management.permissions',  'Menu Access: tanpa ini izin tidak bisa dipulihkan', true],
            ['management.menu-settings', 'Menu Management: tanpa ini menu tidak bisa dipulihkan', true],
            ['management.ess-settings', 'ESS Settings: pengatur menu karyawan',        true],
            ['management.roles',        'Role: pengatur akses',                        false],
        ];
        foreach ($defaults as [$slug, $reason, $locked]) {
            DB::table('menu_protected')->insertOrIgnore([
                'menu_slug'  => $slug,
                'reason'     => $reason,
                'locked'     => $locked,
                'updated_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Halaman Menu Management: hanya EC Administrator (aturan baku MenuRegistrar).
        $parent = DB::table('menu')->where('slug', 'management')->first();
        if ($parent && !DB::table('menu')->where('slug', self::PAGE)->exists()) {
            DB::table('menu')->insert([
                'parent_id'  => $parent->id,
                'name'       => 'Menu Management',
                'slug'       => self::PAGE,
                'type'       => 'page',
                'route_name' => 'management.menu-settings.index',
                'icon'       => null,
                'order_seq'  => 20,
                'is_active'  => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        MenuRegistrar::grantToAdminOnly([self::PAGE]);
        // Admin memegang keempat kotak (View, Create, Edit, Delete) supaya bisa membagikannya ke role lain lewat Menu Access.
        $pageId = DB::table('menu')->where('slug', self::PAGE)->value('id');
        if ($pageId) {
            DB::table('role_menu')
                ->where('menu_id', $pageId)
                ->where('role_id', MenuRegistrar::adminRoleId())
                ->update(['can_create' => true, 'can_edit' => true, 'can_delete' => true]);
            MenuRegistrar::flushPermCache(collect([MenuRegistrar::adminRoleId()]));
        }

        $this->flushVisibility();
    }

    public function down(): void
    {
        MenuRegistrar::remove([self::PAGE]);
        Schema::dropIfExists('menu_protected');
        Schema::dropIfExists('menu_visibility');

        $this->flushVisibility();
    }

    /** Buang cache Menu Management (jawaban "tabel belum ada", daftar turunan) setelah struktur berubah. */
    private function flushVisibility(): void
    {
        try {
            app(MenuVisibilityService::class)->flush();
        } catch (\Throwable) {
            // cache hanya kedaluwarsa lewat TTL bila gagal dibuang
        }
    }
};
