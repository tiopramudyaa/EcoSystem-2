<?php

namespace Tests\Feature;

use App\Http\Controllers\SettingsController;
use App\Http\Middleware\DetectAccessPatterns;
use App\Http\Middleware\DetectAttackPatterns;
use App\Http\Middleware\EnforceSystemLock;
use App\Http\Middleware\EnforceTwoFactorForAdmins;
use App\Http\Middleware\ShareMenuPermissions;
use App\Models\AppConfig;
use App\Services\Approval\ApprovalEngine;
use App\Services\MenuVisibilityService;
use App\Services\Overtime\OvertimeService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/**
 * Menu Management (Management > Menu Management): izin View / Edit / Create / Delete dipaksakan di server,
 * aturan status dan perlindungan, riwayat, jumlah query, dan tab ESS Settings yang tetap berjalan.
 * Memakai SQLite memori; tidak pernah menyentuh database sungguhan.
 */
class MenuSettingsTest extends TestCase
{
    private const SLUG = 'management.menu-settings';
    private const BASE = '/management/menu-settings';

    /** employee id => peran (id peran 3 = EC Administrator) */
    private const ADMIN = 1;
    private const VIEWER = 2;      // View saja
    private const EDITOR = 3;      // View + Edit
    private const CREATOR = 4;     // View + Create
    private const DELETER = 5;     // View + Delete
    private const ESS_ONLY = 6;    // hanya management.ess-settings
    private const NO_ACCESS = 7;

    /** @var string[] slug yang dianggap boleh dilihat sidebar pada pengujian ini */
    private array $sidebarSlugs = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('a', 32))]);
        $this->freezeTime();
        // Sidebar: hanya grup Management yang dirender (slug lain tidak butuh tabel modul lain).
        $this->sidebarSlugs = ['management', 'management.menu-settings', 'management.holidays', 'management.permissions', 'management.ess-settings'];
        View::share('can', fn (string $slug) => in_array($slug, $this->sidebarSlugs, true));
        View::share('canDo', fn (string $slug, string $action = 'view') => in_array($slug, $this->sidebarSlugs, true));
        $this->mock(ApprovalEngine::class)->shouldReceive('isApproverAnywhere')->andReturn(false);
        $this->mock(OvertimeService::class)->shouldReceive('isDesignatedApprover')->andReturn(false);
        $this->withoutMiddleware([
            DetectAccessPatterns::class,
            DetectAttackPatterns::class,
            EnforceSystemLock::class,
            EnforceTwoFactorForAdmins::class,
            ShareMenuPermissions::class,
        ]);
        Cache::flush();

        foreach ([
            '2025_10_16_072501_create_employee_table',
            '2026_04_01_000002_create_notifications_table',
            '2026_04_24_000003_add_link_to_notifications_table',
            '2026_06_14_000001_create_menu_table',
            '2026_06_14_000002_create_role_menu_table',
            '2026_07_02_185342_create_app_configs_table',
            '2026_08_20_000001_create_audit_logs_table',
            '2026_08_20_000002_add_description_to_audit_logs_table',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        Schema::create('employee_role_assignment', function (Blueprint $table) {
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('role_id');
        });
        Schema::create('employee_basic_data', function (Blueprint $table) {
            $table->unsignedBigInteger('employee_id');
            $table->string('employee_type')->nullable();
        });
        Schema::create('auth_users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->boolean('is_active');
        });
        Schema::create('ticket', function (Blueprint $table) {
            $table->id('ticket_id');
            $table->string('ticket_number');
            $table->unsignedBigInteger('customer_id');
        });
        Schema::create('customer', function (Blueprint $table) {
            $table->id('customer_id');
            $table->string('customer_code');
        });

        DB::table('employee_role')->insert([
            ['id' => 3, 'name' => config('roles.admin_role_name')],
            ['id' => 4, 'name' => 'Viewer'],
            ['id' => 5, 'name' => 'Editor'],
            ['id' => 6, 'name' => 'Creator'],
            ['id' => 7, 'name' => 'Deleter'],
            ['id' => 8, 'name' => 'Ess only'],
            ['id' => 9, 'name' => 'Nobody'],
        ]);

        // Struktur menu contoh: management (induk), sales (grup) beserta isinya, satu slug ESS, satu slug fungsi.
        $parent = DB::table('menu')->insertGetId(['slug' => 'management', 'name' => 'Management', 'type' => 'group']);
        $sales  = DB::table('menu')->insertGetId(['slug' => 'sales', 'name' => 'Sales', 'type' => 'group']);
        DB::table('menu')->insert([
            ['slug' => 'sales.leads', 'name' => 'Leads', 'type' => 'page', 'parent_id' => $sales],
            ['slug' => 'sales.reports', 'name' => 'Sales Reports', 'type' => 'page', 'parent_id' => $sales],
            ['slug' => 'sales.export', 'name' => 'Sales Export', 'type' => 'function', 'parent_id' => $sales],
            ['slug' => 'general.my-attendance', 'name' => 'My Attendance', 'type' => 'page', 'parent_id' => null],
            ['slug' => 'dashboard', 'name' => 'Home', 'type' => 'page', 'parent_id' => null],
            ['slug' => 'management.permissions', 'name' => 'Menu Access', 'type' => 'page', 'parent_id' => $parent],
            ['slug' => 'management.ess-settings', 'name' => 'ESS Settings', 'type' => 'page', 'parent_id' => $parent],
            ['slug' => 'management.holidays', 'name' => 'Holidays', 'type' => 'page', 'parent_id' => $parent],
        ]);

        // Migrasi sungguhan: membuat tabel, menu Menu Management, perlindungan awal, dan hibah EC Administrator.
        (require database_path('migrations/2026_12_17_000002_create_menu_visibility_tables.php'))->up();
        app(MenuVisibilityService::class)->flush();

        $accounts = [
            self::ADMIN     => 3,
            self::VIEWER    => 4,
            self::EDITOR    => 5,
            self::CREATOR   => 6,
            self::DELETER   => 7,
            self::ESS_ONLY  => 8,
            self::NO_ACCESS => 9,
        ];
        foreach ($accounts as $id => $role) {
            DB::table('employee')->insert([
                'employee_id' => $id, 'role_id' => $role, 'eci' => "TEST{$id}", 'password' => '', 'is_active' => true,
            ]);
            DB::table('employee_role_assignment')->insert(['employee_id' => $id, 'role_id' => $role]);
            DB::table('auth_users')->insert(['employee_id' => $id, 'is_active' => true]);
        }

        $this->grant(4, self::SLUG);
        $this->grant(5, self::SLUG, edit: true);
        $this->grant(6, self::SLUG, create: true);
        $this->grant(7, self::SLUG, delete: true);
        $this->grant(8, 'management.ess-settings');
    }

    private function grant(int $roleId, string $slug, bool $create = false, bool $edit = false, bool $delete = false): void
    {
        DB::table('role_menu')->insert([
            'role_id' => $roleId, 'menu_id' => DB::table('menu')->where('slug', $slug)->value('id'),
            'can_view' => true, 'can_create' => $create, 'can_edit' => $edit, 'can_delete' => $delete,
        ]);
        Cache::flush();
    }

    private function signIn(int $id): void
    {
        $this->withSession([
            'auth_token' => 'test',
            'user' => ['id' => $id, 'type' => 'employee', 'name' => 'Test account'],
            'user_preferences' => array_replace(SettingsController::DEFAULT_PREFERENCES, ['language' => 'en']),
        ]);
    }

    private function service(): MenuVisibilityService
    {
        return app(MenuVisibilityService::class);
    }

    private function state(string $slug): ?string
    {
        return DB::table('menu_visibility')->where('menu_slug', $slug)->value('state');
    }

    // ── akses dan izin ──────────────────────────────────────────────────────

    public function test_migration_gives_the_administrator_all_four_flags_and_nobody_else(): void
    {
        $row = DB::table('role_menu')->join('menu', 'menu.id', '=', 'role_menu.menu_id')
            ->where('menu.slug', self::SLUG)->where('role_menu.role_id', 3)->first();

        $this->assertTrue((bool) $row->can_view);
        $this->assertTrue((bool) $row->can_create);
        $this->assertTrue((bool) $row->can_edit);
        $this->assertTrue((bool) $row->can_delete);
        $this->assertSame(1, DB::table('role_menu')->join('menu', 'menu.id', '=', 'role_menu.menu_id')
            ->where('menu.slug', self::SLUG)->where('role_menu.role_id', 3)->count());
    }

    public function test_protected_defaults_use_the_real_profile_slug(): void
    {
        $slugs = DB::table('menu_protected')->pluck('menu_slug')->all();

        $this->assertContains('dashboard', $slugs);
        $this->assertContains('my-profile', $slugs);
        $this->assertNotContains('profile.my', $slugs);
    }

    public function test_view_permission_opens_the_page_and_the_data_endpoint(): void
    {
        $this->signIn(self::VIEWER);
        $this->get(self::BASE)->assertOk()->assertSee('Menu Settings');
        $this->getJson(self::BASE . '/data')->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('can', ['create' => false, 'edit' => false, 'delete' => false]);

        $this->signIn(self::NO_ACCESS);
        $this->getJson(self::BASE . '/data')->assertForbidden();
    }

    public function test_the_payload_reports_what_the_user_may_do(): void
    {
        $this->signIn(self::EDITOR);
        $this->getJson(self::BASE . '/data')->assertJsonPath('can', ['create' => false, 'edit' => true, 'delete' => false]);

        $this->signIn(self::ADMIN);
        $this->getJson(self::BASE . '/data')->assertJsonPath('can', ['create' => true, 'edit' => true, 'delete' => true]);
    }

    public function test_view_without_edit_cannot_change_a_state_or_restore(): void
    {
        $this->signIn(self::VIEWER);
        $this->postJson(self::BASE . '/state', ['slugs' => ['sales'], 'state' => 'hidden', 'reason' => 'x'])->assertForbidden();
        $this->postJson(self::BASE . '/restore', ['log_id' => 1])->assertForbidden();
        $this->assertNull($this->state('sales'));

        // Create atau Delete saja tidak cukup untuk mengubah status.
        $this->signIn(self::CREATOR);
        $this->postJson(self::BASE . '/state', ['slugs' => ['sales'], 'state' => 'hidden', 'reason' => 'x'])->assertForbidden();
        $this->signIn(self::DELETER);
        $this->postJson(self::BASE . '/state', ['slugs' => ['sales'], 'state' => 'hidden', 'reason' => 'x'])->assertForbidden();
        $this->assertNull($this->state('sales'));
    }

    public function test_edit_can_change_state_in_bulk_and_show_again(): void
    {
        $this->signIn(self::EDITOR);
        $this->postJson(self::BASE . '/state', ['slugs' => ['sales.leads', 'sales.reports'], 'state' => 'hidden', 'reason' => 'Not used'])
            ->assertOk()->assertJsonPath('applied', 2);
        $this->assertSame('hidden', $this->state('sales.leads'));
        $this->assertSame('hidden', $this->state('sales.reports'));

        $this->postJson(self::BASE . '/state', ['slugs' => ['sales.leads'], 'state' => 'visible'])->assertOk();
        $this->assertNull($this->state('sales.leads'));
        $this->assertDatabaseHas('audit_logs', ['module' => 'Menu Management', 'actor_id' => self::EDITOR]);
    }

    public function test_reason_is_required_for_hidden_and_disabled(): void
    {
        $this->signIn(self::EDITOR);
        $this->postJson(self::BASE . '/state', ['slugs' => ['sales'], 'state' => 'hidden'])->assertStatus(422);
        $this->postJson(self::BASE . '/state', ['slugs' => ['sales'], 'state' => 'disabled', 'reason' => '   '])->assertStatus(422);
        $this->assertNull($this->state('sales'));
    }

    public function test_visible_needs_no_reason_and_writes_an_audit_row(): void
    {
        $this->signIn(self::EDITOR);
        $this->postJson(self::BASE . '/state', ['slugs' => ['sales.leads'], 'state' => 'hidden', 'reason' => 'Not used'])->assertOk();
        $before = DB::table('audit_logs')->where('module', 'Menu Management')->count();

        $this->postJson(self::BASE . '/state', ['slugs' => ['sales.leads'], 'state' => 'visible'])
            ->assertOk()->assertJsonPath('applied', 1);

        $this->assertNull($this->state('sales.leads'));
        $this->assertSame($before + 1, DB::table('audit_logs')->where('module', 'Menu Management')->count());
        $this->assertDatabaseHas('audit_logs', ['module' => 'Menu Management', 'description' => 'Showed menu Leads again']);
    }

    public function test_hidden_and_disabled_without_a_reason_are_still_refused(): void
    {
        $this->signIn(self::EDITOR);
        foreach (['hidden', 'disabled'] as $state) {
            $this->postJson(self::BASE . '/state', ['slugs' => ['sales.leads'], 'state' => $state])->assertStatus(422);
            $this->postJson(self::BASE . '/state', ['slugs' => ['sales.leads'], 'state' => $state, 'reason' => ''])->assertStatus(422);
        }
        $this->assertNull($this->state('sales.leads'));
    }

    public function test_the_page_has_the_visible_confirm_dialog(): void
    {
        $this->signIn(self::EDITOR);
        $this->get(self::BASE)->assertOk()
            ->assertSee('Show this menu again?', false)
            ->assertSee('id="msReasonBox"', false)
            ->assertSee('its pages and API become reachable again', false);
    }

    public function test_protected_function_and_ess_menus_are_refused(): void
    {
        $this->signIn(self::EDITOR);
        $this->postJson(self::BASE . '/state', ['slugs' => ['dashboard'], 'state' => 'hidden', 'reason' => 'x'])->assertStatus(422);
        $this->postJson(self::BASE . '/state', ['slugs' => ['management.permissions'], 'state' => 'disabled', 'reason' => 'x'])->assertStatus(422);
        $this->postJson(self::BASE . '/state', ['slugs' => ['sales.export'], 'state' => 'hidden', 'reason' => 'x'])->assertStatus(422);
        $failed = $this->postJson(self::BASE . '/state', ['slugs' => ['general.my-attendance'], 'state' => 'hidden', 'reason' => 'x'])
            ->assertStatus(422)->json('failed');
        $this->assertSame('Item ESS diatur di tab ESS Settings.', $failed['general.my-attendance']);
        $this->assertSame(0, DB::table('menu_visibility')->count());
    }

    // ── perlindungan: Create dan Delete terpisah ────────────────────────────

    public function test_restore_refuses_an_ess_managed_slug_but_allows_showing_it_again(): void
    {
        $this->signIn(self::ADMIN);
        foreach (['hidden', null] as $state) {
            \App\Models\AuditLog::recordAction('Menu Management', 'MenuVisibility', 1, 'updated', 'My Attendance', 'forged', ['slug' => 'general.my-attendance', 'state' => $state, 'reason' => 'x'], ['state' => 'disabled']);
            $logId = DB::table('audit_logs')->orderByDesc('id')->value('id');
            $response = $this->postJson(self::BASE . '/restore', ['log_id' => $logId]);
            if ($state === null) {
                $response->assertOk();
            } else {
                $response->assertStatus(422)->assertJsonPath('message', 'Item ESS diatur di tab ESS Settings.');
                $this->assertNull($this->state('general.my-attendance'));
            }
        }
    }

    public function test_create_adds_protection_but_cannot_remove_it(): void
    {
        $this->signIn(self::CREATOR);
        $this->postJson(self::BASE . '/protection', ['slug' => 'sales.leads', 'reason' => 'Keep'])->assertOk();
        $this->assertTrue($this->service()->isProtected('sales.leads'));

        $this->postJson(self::BASE . '/protection/remove', ['slug' => 'sales.leads'])->assertForbidden();
        $this->assertTrue($this->service()->isProtected('sales.leads'));
    }

    public function test_delete_removes_protection_but_cannot_add_it(): void
    {
        DB::table('menu_protected')->insert(['menu_slug' => 'sales.reports', 'locked' => false, 'created_at' => now(), 'updated_at' => now()]);
        $this->service()->flush();

        $this->signIn(self::DELETER);
        $this->postJson(self::BASE . '/protection', ['slug' => 'sales.leads'])->assertForbidden();
        $this->assertFalse($this->service()->isProtected('sales.leads'));

        $this->postJson(self::BASE . '/protection/remove', ['slug' => 'sales.reports'])->assertOk();
        $this->assertFalse($this->service()->isProtected('sales.reports'));
    }

    public function test_a_locked_protection_cannot_be_removed_even_by_the_administrator(): void
    {
        $this->signIn(self::ADMIN);
        $this->postJson(self::BASE . '/protection/remove', ['slug' => 'management.menu-settings'])->assertStatus(422);
        $this->postJson(self::BASE . '/protection/remove', ['slug' => 'management.permissions'])->assertStatus(422);
        $this->assertTrue($this->service()->isProtected('management.menu-settings'));
        $this->assertTrue($this->service()->isProtected('management.permissions'));
    }

    public function test_restoring_a_protection_entry_also_needs_create_or_delete(): void
    {
        $this->signIn(self::ADMIN);
        $this->postJson(self::BASE . '/protection', ['slug' => 'sales.leads'])->assertOk();
        $this->postJson(self::BASE . '/protection/remove', ['slug' => 'sales.leads'])->assertOk();
        $removedLog = DB::table('audit_logs')->where('description', 'like', 'removed protection%')->value('id');
        $this->assertNotNull($removedLog);

        // Memulihkan "lepas perlindungan" berarti menambah perlindungan lagi: butuh Create, Edit saja tidak cukup.
        $this->signIn(self::EDITOR);
        $this->postJson(self::BASE . '/restore', ['log_id' => $removedLog])->assertForbidden();
        $this->assertFalse($this->service()->isProtected('sales.leads'));

        $this->signIn(self::ADMIN);
        $this->postJson(self::BASE . '/restore', ['log_id' => $removedLog])->assertOk();
        $this->assertTrue($this->service()->isProtected('sales.leads'));
    }

    // ── slug yatim ──────────────────────────────────────────────────────────

    public function test_orphan_prune_needs_delete(): void
    {
        DB::table('menu_visibility')->insert(['menu_slug' => 'gone.menu', 'state' => 'hidden', 'reason' => 'old', 'created_at' => now(), 'updated_at' => now()]);
        $this->service()->flush();

        $this->signIn(self::EDITOR);
        $this->postJson(self::BASE . '/prune')->assertForbidden();
        $this->assertSame('hidden', $this->state('gone.menu'));

        $this->signIn(self::DELETER);
        $this->postJson(self::BASE . '/prune')->assertOk();
        $this->assertNull($this->state('gone.menu'));
    }

    // ── riwayat dan penutupan rute ──────────────────────────────────────────

    public function test_history_lists_entries_and_restore_puts_the_state_back(): void
    {
        $this->signIn(self::EDITOR);
        $this->postJson(self::BASE . '/state', ['slugs' => ['sales.leads'], 'state' => 'hidden', 'reason' => 'First'])->assertOk();
        $this->postJson(self::BASE . '/state', ['slugs' => ['sales.leads'], 'state' => 'disabled', 'reason' => 'Second'])->assertOk();

        $history = $this->getJson(self::BASE . '/data')->json('history');
        $this->assertCount(2, $history);
        $this->assertSame('sales.leads', $history[0]['slug']);
        $this->assertTrue($history[0]['restorable']);

        // Entri terbaru: kembali ke keadaan sebelumnya (hidden).
        $this->postJson(self::BASE . '/restore', ['log_id' => $history[0]['id']])->assertOk();
        $this->assertSame('hidden', $this->state('sales.leads'));
    }

    public function test_history_restore_button_is_off_for_a_viewer(): void
    {
        $this->signIn(self::ADMIN);
        $this->postJson(self::BASE . '/state', ['slugs' => ['sales.leads'], 'state' => 'hidden', 'reason' => 'x'])->assertOk();

        $this->signIn(self::VIEWER);
        $history = $this->getJson(self::BASE . '/data')->json('history');
        $this->assertCount(1, $history);
        $this->assertFalse($history[0]['restorable']);
    }

    public function test_a_disabled_menu_closes_its_route_after_a_state_change_through_the_controller(): void
    {
        Route::middleware(['web', 'menu:sales.leads'])->get('/t/leads', fn () => 'ok');
        $this->grant(4, 'sales.leads');

        $this->signIn(self::EDITOR);
        $this->grant(5, 'sales.leads');
        $this->get('/t/leads')->assertOk();

        $this->postJson(self::BASE . '/state', ['slugs' => ['sales'], 'state' => 'disabled', 'reason' => 'Maintenance'])->assertOk();

        $this->getJson('/t/leads')->assertForbidden()->assertJsonPath('success', false);
        $this->get('/t/leads')->assertRedirect(route('dashboard'));

        $this->postJson(self::BASE . '/state', ['slugs' => ['sales'], 'state' => 'visible'])->assertOk();
        $this->get('/t/leads')->assertOk();
    }

    public function test_the_sidebar_hides_a_hidden_menu_while_its_url_keeps_working(): void
    {
        $this->signIn(self::ADMIN);
        $link = route('management.holidays.index');
        $this->get(self::BASE)->assertOk()->assertSee($link, false);

        $this->postJson(self::BASE . '/state', ['slugs' => ['management.holidays'], 'state' => 'hidden', 'reason' => 'Not needed'])->assertOk();

        $this->get(self::BASE)->assertOk()->assertDontSee($link, false);
    }

    // ── jumlah query ────────────────────────────────────────────────────────

    public function test_data_endpoint_query_count_does_not_grow_with_the_number_of_menus(): void
    {
        $this->signIn(self::EDITOR);

        $measure = function (): int {
            Cache::flush();
            $this->service()->flush();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::BASE . '/data')->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        // Satu status tersimpan sejak awal supaya cabang penurunan status ke turunan ikut terhitung di kedua pengukuran.
        DB::table('menu_visibility')->insert(['menu_slug' => 'sales.leads', 'state' => 'hidden', 'reason' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        $measure(); // pemanasan: controller dan peta izin dimuat sekali per proses
        $before = $measure();

        $sales = DB::table('menu')->where('slug', 'sales')->value('id');
        for ($i = 0; $i < 40; $i++) {
            DB::table('menu')->insert(['slug' => "sales.extra{$i}", 'name' => "Extra {$i}", 'type' => 'page', 'parent_id' => $sales]);
        }

        $after = $measure();

        $this->assertLessThanOrEqual(40, $before, 'jumlah query data endpoint harus kecil');
        $this->assertSame($before, $after, 'menambah menu tidak boleh menambah query (N+1)');
    }

    // ── ESS Settings tetap bekerja ──────────────────────────────────────────

    public function test_ess_settings_tab_still_opens_and_saves_the_same_app_config_keys(): void
    {
        $this->signIn(self::ESS_ONLY);

        $this->get('/management/ess-settings')->assertOk()->assertSee('ESS Settings');
        $this->getJson(self::BASE . '/data')->assertForbidden();

        $this->post('/management/ess-settings', ['enabled_items' => ['home', 'my_profile']])->assertRedirect();

        $settings = AppConfig::getJson('ess_menu_settings', []);
        $this->assertTrue($settings['home']);
        $this->assertTrue($settings['my_profile']);
        $this->assertFalse($settings['my_attendance']);
        $this->assertSame(['groups' => [], 'assignments' => []], AppConfig::getJson('ess_menu_groups', []) + ['groups' => [], 'assignments' => []]);
        $this->assertSame(2, DB::table('app_configs')->whereIn('key', ['ess_menu_settings', 'ess_menu_groups'])->count());
    }

    public function test_the_ess_tab_is_reachable_from_the_menu_settings_url_for_ess_only_users(): void
    {
        $this->signIn(self::ESS_ONLY);
        $this->get(self::BASE)->assertOk()->assertSee('ESS Settings');
    }

    // ── satu entri sidebar untuk halaman gabungan ───────────────────────────

    private const SIDEBAR_ENTRY = '<span class="nav-text text-sm">Menu Management</span>';
    private const SIDEBAR_ESS   = '<span class="nav-text text-sm">ESS Settings</span>';

    public function test_sidebar_has_one_menu_management_entry_for_an_ess_only_user(): void
    {
        $this->sidebarSlugs = ['management', 'management.ess-settings'];
        $this->signIn(self::ESS_ONLY);

        $html = $this->get('/management/ess-settings')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, self::SIDEBAR_ENTRY));
        $this->assertStringNotContainsString(self::SIDEBAR_ESS, $html);
    }

    public function test_sidebar_has_one_menu_management_entry_for_a_menu_settings_only_user(): void
    {
        $this->sidebarSlugs = ['management', 'management.menu-settings'];
        $this->signIn(self::VIEWER);

        $html = $this->get(self::BASE)->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, self::SIDEBAR_ENTRY));
        $this->assertStringNotContainsString(self::SIDEBAR_ESS, $html);
    }

    public function test_sidebar_has_one_menu_management_entry_when_both_are_allowed(): void
    {
        $this->sidebarSlugs = ['management', 'management.menu-settings', 'management.ess-settings'];
        $this->signIn(self::ADMIN);

        $html = $this->get(self::BASE)->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, self::SIDEBAR_ENTRY));
        $this->assertStringNotContainsString(self::SIDEBAR_ESS, $html);
    }

    public function test_sidebar_has_no_menu_management_entry_without_either_slug(): void
    {
        $this->sidebarSlugs = ['management', 'management.holidays'];
        $this->signIn(self::ADMIN);

        $html = $this->get(self::BASE)->assertOk()->getContent();

        $this->assertStringNotContainsString(self::SIDEBAR_ENTRY, $html);
    }

    public function test_an_ess_only_user_sees_only_the_ess_tab_and_the_menu_tab_is_closed(): void
    {
        $this->signIn(self::ESS_ONLY);

        foreach (['/management/ess-settings', self::BASE, self::BASE . '?tab=menu'] as $url) {
            $this->get($url)->assertOk()->assertSee('id="tab-ess"', false)->assertDontSee('id="tab-menu"', false)->assertDontSee('menuSettingsRoot', false);
        }
        $this->getJson(self::BASE . '/data')->assertForbidden();
        $this->postJson(self::BASE . '/state', ['slugs' => ['sales'], 'state' => 'hidden', 'reason' => 'x'])->assertForbidden();
    }

    public function test_a_menu_only_user_sees_only_the_menu_tab_and_the_old_ess_url_is_closed(): void
    {
        $this->signIn(self::VIEWER);

        $this->get(self::BASE)->assertOk()->assertSee('menuSettingsRoot', false)->assertDontSee('id="tab-ess"', false);
        $this->get('/management/ess-settings')->assertRedirect(route('dashboard'));
        $this->getJson('/management/ess-settings')->assertForbidden();
    }

    public function test_the_old_ess_url_lands_on_the_ess_tab_for_a_user_with_both(): void
    {
        $this->grant(4, 'management.ess-settings');
        $this->signIn(self::VIEWER);

        $this->get('/management/ess-settings')->assertOk()
            ->assertSee('id="tab-ess"', false)
            ->assertSee('id="tab-menu" class="hidden"', false);
    }

    // ── data grup per baris ─────────────────────────────────────────────────

    public function test_the_payload_carries_the_top_level_group_and_child_counts(): void
    {
        $this->signIn(self::VIEWER);
        $rows = collect($this->getJson(self::BASE . '/data')->assertOk()->json('rows'))->keyBy('slug');

        $this->assertSame('sales', $rows['sales']['group']);
        $this->assertSame('Sales', $rows['sales']['groupName']);
        $this->assertSame(2, $rows['sales']['children']);
        $this->assertSame('sales', $rows['sales.leads']['group']);
        $this->assertSame('Sales', $rows['sales.leads']['groupName']);
        $this->assertSame(0, $rows['sales.leads']['children']);
        $this->assertSame('dashboard', $rows['dashboard']['group']);
        $this->assertSame(0, $rows['dashboard']['children']);
        $this->assertSame('management', $rows['management.holidays']['group']);
        // kunci lama tetap ada
        foreach (['slug', 'name', 'type', 'parent', 'depth', 'active', 'state', 'effective', 'reason', 'protected', 'locked', 'ess'] as $key) {
            $this->assertArrayHasKey($key, $rows['sales.leads']);
        }
    }

    public function test_group_info_adds_no_queries_when_nested_menus_are_added(): void
    {
        $this->signIn(self::EDITOR);

        $measure = function (): int {
            Cache::flush();
            $this->service()->flush();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::BASE . '/data')->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        $measure();
        $before = $measure();

        for ($g = 0; $g < 5; $g++) {
            $top = DB::table('menu')->insertGetId(['slug' => "extra.g{$g}", 'name' => "Extra group {$g}", 'type' => 'group']);
            $mid = DB::table('menu')->insertGetId(['slug' => "extra.g{$g}.m", 'name' => "Mid {$g}", 'type' => 'group', 'parent_id' => $top]);
            for ($i = 0; $i < 6; $i++) {
                DB::table('menu')->insert(['slug' => "extra.g{$g}.m.p{$i}", 'name' => "Page {$g}-{$i}", 'type' => 'page', 'parent_id' => $mid]);
            }
        }

        $this->assertSame($before, $measure());
        $rows = collect($this->getJson(self::BASE . '/data')->json('rows'))->keyBy('slug');
        $this->assertSame('extra.g2', $rows['extra.g2.m.p3']['group']);
        $this->assertSame(6, $rows['extra.g2.m']['children']);
    }
}
