<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Izin fungsi "Edit End Customer" di bawah menu Ticket: mengisi atau mengubah
 * End Customer pada tiket yang sudah jadi (halaman tiket dan Set End Customer
 * massal di halaman Tickets).
 *
 * Default diberikan ke role yang sama dengan "Edit Status/Priority/Type":
 * EC Administrator, Delivery Support Head, Helpdesk, RPMO Head. Bisa diubah
 * lewat Control Center > Menu Access.
 */
return new class extends Migration
{
    private string $slug = 'ticket.edit-end-customer';

    public function up(): void
    {
        $now = now();

        $parent = DB::table('menu')->where('slug', 'tickets.inbox')->first();
        if (!$parent) {
            return;
        }

        $menuId = DB::table('menu')->where('slug', $this->slug)->value('id');
        if (!$menuId) {
            $menuId = DB::table('menu')->insertGetId([
                'parent_id'  => $parent->id,
                'name'       => 'Edit End Customer',
                'slug'       => $this->slug,
                'type'       => 'function',
                'route_name' => null,
                'icon'       => null,
                'order_seq'  => 28,
                'is_active'  => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach ([1, 5, 6, 7] as $roleId) {
            if (!DB::table('employee_role')->where('id', $roleId)->exists()) {
                continue;
            }
            DB::table('role_menu')->updateOrInsert(
                ['role_id' => $roleId, 'menu_id' => $menuId],
                [
                    'can_view'   => true,
                    'can_create' => false,
                    'can_edit'   => false,
                    'can_delete' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }
    }

    public function down(): void
    {
        $menu = DB::table('menu')->where('slug', $this->slug)->first();
        if ($menu) {
            DB::table('role_menu')->where('menu_id', $menu->id)->delete();
            DB::table('menu')->where('id', $menu->id)->delete();
        }
    }
};
