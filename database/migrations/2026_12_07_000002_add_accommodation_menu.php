<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Menu Accommodation: menu level atas di sidebar (bukan di dalam grup Management), dengan dua
 * fungsi: membuat permintaan dan memutuskan (approve atau reject) permintaan.
 *
 * Mengikuti aturan baku MenuRegistrar: menu baru hanya aktif untuk EC Administrator.
 * Siapa yang boleh membuat dan menyetujui diatur di Control Center > Menu Access.
 */
return new class extends Migration
{
    private const PAGE    = 'accommodation';
    private const CREATE  = 'accommodation.create';
    private const APPROVE = 'accommodation.approve';

    public function up(): void
    {
        if (!DB::table('menu')->where('slug', self::PAGE)->exists()) {
            $now = now();
            DB::table('menu')->insert([
                'parent_id'  => null,
                'name'       => 'Accommodation',
                'slug'       => self::PAGE,
                'type'       => 'page',
                'route_name' => 'accommodation.index',
                'icon'       => 'fa-hotel',
                'order_seq'  => 17,
                'is_active'  => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Halaman itu sendiri juga hanya untuk EC Administrator (register() hanya membuka fungsinya).
        MenuRegistrar::grantToAdminOnly([self::PAGE]);

        MenuRegistrar::register(self::PAGE, [
            self::CREATE  => 'Create Accommodation Request',
            self::APPROVE => 'Approve or Reject Accommodation Request',
        ], 1);
    }

    public function down(): void
    {
        MenuRegistrar::remove([self::CREATE, self::APPROVE, self::PAGE]);
    }
};
