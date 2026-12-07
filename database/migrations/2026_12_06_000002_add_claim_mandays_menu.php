<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Menu Calendar > Claim Mandays, dan fungsi "Create Claim Mandays".
 *
 * Claim Mandays mengambil alih bagian kuota dari timesheet Support, jadi aksesnya meniru
 * yang sudah berjalan supaya tidak ada yang kehilangan kemampuan saat deploy (preseden:
 * 2026_11_25_000001_add_timesheet_log_type_permissions):
 *   - halaman : role pemegang timesheet.log.support (membuat klaim) atau
 *               timesheet.approve.support (memutuskan klaim)
 *   - Create  : role pemegang timesheet.log.support
 * EC Administrator selalu ikut. Approve dan reject klaim memakai timesheet.approve.support
 * yang sudah ada, jadi tidak ada slug approve baru.
 * Grant dibaca dari database (bukan ditulis di kode) karena Menu Access bisa sudah diubah.
 */
return new class extends Migration
{
    private const PAGE   = 'calendar.claim-mandays';
    private const CREATE = 'claim-mandays.create';

    public function up(): void
    {
        $parentId = DB::table('menu')->where('slug', 'calendar')->value('id');
        if (!$parentId) {
            return;
        }

        if (!DB::table('menu')->where('slug', self::PAGE)->exists()) {
            $now = now();
            DB::table('menu')->insert([
                'parent_id'  => $parentId,
                'name'       => 'Claim Mandays',
                'slug'       => self::PAGE,
                'type'       => 'page',
                'route_name' => 'calendar.claim-mandays',
                'icon'       => null,
                'order_seq'  => 3,
                'is_active'  => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        MenuRegistrar::register(self::PAGE, [self::CREATE => 'Create Claim Mandays'], 1);

        $loggers   = $this->roleNamesHolding('timesheet.log.support');
        $approvers = $this->roleNamesHolding('timesheet.approve.support');

        MenuRegistrar::grantToAdminAndRoles([self::PAGE], array_values(array_unique(array_merge($loggers, $approvers))));
        MenuRegistrar::grantToAdminAndRoles([self::CREATE], $loggers);
    }

    public function down(): void
    {
        MenuRegistrar::remove([self::CREATE, self::PAGE]);
    }

    /** @return string[] nama role yang punya can_view pada slug itu */
    private function roleNamesHolding(string $slug): array
    {
        return DB::table('role_menu')
            ->join('menu', 'menu.id', '=', 'role_menu.menu_id')
            ->join('employee_role', 'employee_role.id', '=', 'role_menu.role_id')
            ->where('menu.slug', $slug)
            ->where('role_menu.can_view', true)
            ->pluck('employee_role.name')
            ->all();
    }
};
