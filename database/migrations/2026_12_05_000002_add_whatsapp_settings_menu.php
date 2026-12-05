<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Menu Control Center → WhatsApp Settings (integrasi Fonnte).
 *
 * Baris ditulis manual karena MenuRegistrar::register() tidak mengisi
 * route_name. Menu BARU aktif HANYA untuk EC Administrator.
 */
return new class extends Migration
{
    private const SLUG = 'control-center.whatsapp';

    public function up(): void
    {
        $parentId = DB::table('menu')->where('slug', 'control-center')->value('id');

        if (!$parentId) {
            return;
        }

        if (!DB::table('menu')->where('slug', self::SLUG)->exists()) {
            $now = now();

            DB::table('menu')->insert([
                'parent_id'  => $parentId,
                'name'       => 'WhatsApp Settings',
                'slug'       => self::SLUG,
                'type'       => 'page',
                'route_name' => 'admin.whatsapp-settings',
                'icon'       => null,
                'order_seq'  => 13,
                'is_active'  => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        MenuRegistrar::grantToAdminOnly([self::SLUG]);
    }

    public function down(): void
    {
        MenuRegistrar::remove([self::SLUG]);
    }
};
