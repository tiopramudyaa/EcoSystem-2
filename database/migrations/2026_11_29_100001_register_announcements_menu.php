<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $menus = ['control-center.announcements' => 'Announcements'];
        if (MenuRegistrar::register('control-center', $menus, 100, 'page')) {
            DB::table('menu')->where('slug', 'control-center.announcements')->update([
                'route_name' => 'admin.announcements.index',
                'icon' => 'fa-bullhorn',
            ]);
            MenuRegistrar::grantToAdminAndRoles(array_keys($menus), [], ['create', 'edit', 'delete']);
        }
    }

    public function down(): void
    {
        MenuRegistrar::remove(['control-center.announcements']);
    }
};
