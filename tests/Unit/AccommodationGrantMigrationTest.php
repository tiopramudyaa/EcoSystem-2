<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Migration that opens Accommodation to Delivery Support User and Delivery Project User:
 * it must ADD grants (never take away what other roles hold on the same slugs), give those two
 * roles only the page and the create function (no Management group), and be safe to run twice.
 */
class AccommodationGrantMigrationTest extends TestCase
{
    private const SUPPORT_USER = 2;
    private const PROJECT_USER = 9;
    private const HELPDESK     = 6;
    private const ADMIN        = 1;

    private object $migration;

    protected function setUp(): void
    {
        parent::setUp();

        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not available.');
        }
        // Drops and creates tables: never run against a real database.
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Runs only on the SQLite test database.');
        }

        foreach (['role_menu', 'menu', 'employee_role_assignment', 'employee_role'] as $t) {
            Schema::dropIfExists($t);
        }

        Schema::create('employee_role', function ($t) {
            $t->id();
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('employee_role_assignment', function ($t) {
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('role_id');
            $t->timestamps();
        });
        Schema::create('menu', function ($t) {
            $t->id();
            $t->string('slug');
            $t->timestamps();
        });
        Schema::create('role_menu', function ($t) {
            $t->id();
            $t->unsignedBigInteger('role_id');
            $t->unsignedBigInteger('menu_id');
            foreach (['can_view', 'can_create', 'can_edit', 'can_delete'] as $c) {
                $t->boolean($c)->default(false);
            }
            $t->timestamps();
        });

        $now = now();
        DB::table('employee_role')->insert([
            ['id' => self::ADMIN, 'name' => 'EC Administrator', 'created_at' => $now, 'updated_at' => $now],
            ['id' => self::SUPPORT_USER, 'name' => 'Delivery Support User', 'created_at' => $now, 'updated_at' => $now],
            ['id' => self::HELPDESK, 'name' => 'Delivery Support Service Helpdesk', 'created_at' => $now, 'updated_at' => $now],
            ['id' => self::PROJECT_USER, 'name' => 'Delivery Project User', 'created_at' => $now, 'updated_at' => $now],
        ]);
        foreach (['management', 'accommodation', 'accommodation.create', 'accommodation.approve'] as $i => $slug) {
            DB::table('menu')->insert(['id' => $i + 1, 'slug' => $slug, 'created_at' => $now, 'updated_at' => $now]);
        }

        // Before: the Management group is held by Helpdesk and the Administrator, and the Administrator
        // holds the three Accommodation slugs (what the earlier migration left behind).
        foreach ([[self::ADMIN, 1], [self::HELPDESK, 1], [self::ADMIN, 2], [self::ADMIN, 3], [self::ADMIN, 4]] as [$role, $menu]) {
            DB::table('role_menu')->insert(['role_id' => $role, 'menu_id' => $menu, 'can_view' => true, 'created_at' => $now, 'updated_at' => $now]);
        }

        $this->migration = require base_path('database/migrations/2026_12_07_000003_grant_accommodation_to_delivery_users.php');
    }

    /** @return string[] */
    private function slugsOf(int $roleId): array
    {
        return DB::table('role_menu')
            ->join('menu', 'menu.id', '=', 'role_menu.menu_id')
            ->where('role_menu.role_id', $roleId)
            ->where('role_menu.can_view', true)
            ->orderBy('menu.slug')
            ->pluck('menu.slug')
            ->all();
    }

    public function test_the_two_roles_get_the_page_and_create_but_not_approve_or_management(): void
    {
        $this->migration->up();

        $expected = ['accommodation', 'accommodation.create'];
        $this->assertSame($expected, $this->slugsOf(self::SUPPORT_USER));
        $this->assertSame($expected, $this->slugsOf(self::PROJECT_USER));
    }

    public function test_it_adds_without_taking_away_grants_other_roles_hold(): void
    {
        $this->migration->up();

        $this->assertSame(['management'], $this->slugsOf(self::HELPDESK), 'Helpdesk is not touched');
        $this->assertSame(
            ['accommodation', 'accommodation.approve', 'accommodation.create', 'management'],
            $this->slugsOf(self::ADMIN),
            'the Administrator keeps everything it had'
        );
    }

    public function test_running_it_twice_does_not_duplicate_grants(): void
    {
        $this->migration->up();
        $this->migration->up();

        $this->assertSame(2, DB::table('role_menu')->where('role_id', self::SUPPORT_USER)->count());
    }

    public function test_an_existing_grant_is_kept_and_made_viewable(): void
    {
        DB::table('role_menu')->insert([
            'role_id' => self::SUPPORT_USER, 'menu_id' => 2, 'can_view' => false, 'can_edit' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->migration->up();

        $row = DB::table('role_menu')->where('role_id', self::SUPPORT_USER)->where('menu_id', 2)->first();
        $this->assertSame(1, (int) $row->can_view);
        $this->assertSame(1, (int) $row->can_edit, 'other permissions on the row are left alone');
        $this->assertSame(1, DB::table('role_menu')->where('role_id', self::SUPPORT_USER)->where('menu_id', 2)->count());
    }

    public function test_nothing_happens_when_the_menus_or_roles_do_not_exist_yet(): void
    {
        DB::table('menu')->where('slug', 'accommodation.create')->delete();

        $this->migration->up();

        $this->assertSame([], $this->slugsOf(self::SUPPORT_USER));
    }

    public function test_down_removes_the_page_and_function_for_those_roles_only(): void
    {
        $this->migration->up();
        $this->migration->down();

        $this->assertSame([], $this->slugsOf(self::SUPPORT_USER));
        $this->assertSame([], $this->slugsOf(self::PROJECT_USER));
        $this->assertContains('accommodation', $this->slugsOf(self::ADMIN), 'the Administrator is not touched');
    }
}
