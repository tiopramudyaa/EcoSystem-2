<?php

namespace Tests\Feature;

use App\Services\OrganizationStructure\OrganizationChart;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class OrganizationStructureTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::getDefaultConnection());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->mock(\App\Services\Approval\ApprovalEngine::class)
            ->shouldReceive('isApproverAnywhere')->andReturnFalse();
        $this->mock(\App\Services\Overtime\OvertimeService::class)
            ->shouldReceive('isDesignatedApprover')->andReturnFalse();

        foreach ([
            'user_menu_favorites (id INTEGER PRIMARY KEY, employee_id INTEGER, menu_path TEXT, sort_order INTEGER)',
            'app_configs (id INTEGER PRIMARY KEY, key TEXT, value TEXT)',
            'employee (employee_id INTEGER PRIMARY KEY, eci TEXT, is_active INTEGER)',
            'employee_basic_data (employee_id INTEGER, first_name TEXT, last_name TEXT, position TEXT, department TEXT, home_base TEXT, direct_supervision TEXT, employee_group TEXT, employee_type TEXT, block INTEGER, deletion_flag INTEGER)',
            'employee_hr_profile (employee_id INTEGER, photo_path TEXT)',
            'departments (id INTEGER PRIMARY KEY, name TEXT, sort_order INTEGER, is_active INTEGER)',
            'menu (id INTEGER PRIMARY KEY, parent_id INTEGER, name TEXT, slug TEXT UNIQUE, type TEXT, route_name TEXT, icon TEXT, order_seq INTEGER, is_active INTEGER, created_at TEXT, updated_at TEXT)',
            'employee_role (id INTEGER PRIMARY KEY, name TEXT)',
            'employee_role_assignment (employee_id INTEGER, role_id INTEGER, created_at TEXT, updated_at TEXT)',
            'delivery_project_employee (delivery_projects_id INTEGER, employee_id INTEGER, role TEXT, start_date TEXT, end_date TEXT)',
            'delivery_projects (id INTEGER PRIMARY KEY, project_manager_id INTEGER)',
            'role_menu (role_id INTEGER, menu_id INTEGER, can_view INTEGER, can_create INTEGER, can_edit INTEGER, can_delete INTEGER, created_at TEXT, updated_at TEXT)',
        ] as $definition) {
            DB::statement('CREATE TABLE '.$definition);
        }

        DB::table('menu')->insert(['id' => 1, 'slug' => 'general', 'is_active' => true]);
        DB::table('employee_role')->insert([
            ['id' => 1, 'name' => 'EC Administrator'],
            ['id' => 2, 'name' => 'Viewer'],
        ]);
        DB::table('employee_role_assignment')->insert([
            ['employee_id' => 1, 'role_id' => 1],
            ['employee_id' => 2, 'role_id' => 2],
        ]);
        (require database_path('migrations/2026_11_29_000001_add_organization_structure.php'))->up();
        DB::table('role_menu')->insert([
            'role_id' => 2, 'menu_id' => 2, 'can_view' => true,
            'can_create' => false, 'can_edit' => false, 'can_delete' => false,
        ]);
        DB::table('departments')->insert(['name' => 'Empty', 'sort_order' => 1, 'is_active' => true]);

        $this->employee(1, 'Ada', null, 'Finance', ['position' => 'President Director']);
        $this->employee(2, 'Bima', 'eci-1', 'Operations', ['employee_group' => 'INTERNSHIP']);
        $this->employee(3, 'Citra', '2', 'Operations');
        $this->employee(4, 'Dian', '5', 'Operations');
        $this->employee(5, 'Eka', '4', 'Operations');
        $this->employee(6, 'Foreign', '1', 'Operations', ['employee_group' => ' EXTERNAL ']);
        $this->employee(7, 'Inactive', '1', 'Operations', [], false);
        $this->employee(8, 'Blocked', '1', 'Operations', ['block' => true]);
        $this->employee(9, 'Deleted', '1', 'Operations', ['deletion_flag' => true]);
        $this->employee(10, 'Farah', '7', 'Operations');
    }

    public function test_chart_resolves_reports_before_filtering_and_keeps_legacy_departments(): void
    {
        $chart = app(OrganizationChart::class)->load();
        $cards = $chart['cards'];

        $this->assertSame(['empty' => 'Empty', 'finance' => 'Finance', 'operations' => 'Operations'], $chart['departments']);
        $this->assertSame([1, 2, 3, 4, 5, 10], $cards->keys()->all());
        $this->assertSame(7, $cards[1]['level']);
        $this->assertSame(1, $cards[2]['manager']);
        $this->assertSame(2, $cards[2]['level']);
        $this->assertSame(2, $cards[3]['manager']);
        $this->assertNull($cards[4]['manager']);
        $this->assertSame(4, $cards[5]['manager']);
        $this->assertNull($cards[10]['manager']);
    }

    public function test_permissions_cover_the_page_photo_and_shared_layout(): void
    {
        $this->get('/general/organization-structure')->assertRedirectContains(route('login'));
        $this->postJson('/general/organization-structure/layout', $this->layout())->assertUnauthorized();

        $this->signIn(3);
        $this->getJson('/general/organization-structure')->assertForbidden();

        $this->signIn(2);
        $this->get('/general/organization-structure?department=operations')
            ->assertOk()->assertSee('BIMA')->assertDontSee('ADA')->assertDontSee('Reset Garis');
        $this->get('/general/organization-structure/photo/6')->assertNotFound();
        $this->get('/general/organization-structure/photo/2')->assertNotFound();
        Storage::fake('local')->put('hr-profile/photo/test.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a1f8AAAAASUVORK5CYII='
        ));
        DB::table('employee_hr_profile')->insert(['employee_id' => 2, 'photo_path' => 'hr-profile/photo/test.png']);
        $this->get('/general/organization-structure/photo/2')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->postJson('/general/organization-structure/layout', $this->layout())->assertForbidden();

        $this->signIn(1);
        $this->get('/general/organization-structure')->assertOk()->assertSee('Reset Garis');
        $this->get('/general/organization-structure?department=empty')->assertOk()->assertSee('Belum ada data');
    }

    public function test_layout_validates_scope_persists_resets_and_rejects_a_stale_editor(): void
    {
        $this->signIn(1);
        $url = '/general/organization-structure/layout';
        $layout = $this->layout('operations');
        $layout['state'] = [
            'offsets' => [2 => ['x' => 45.5]],
            'customRelations' => [['from' => '3', 'to' => '4']],
            'hiddenSystemKeys' => ['2:3'],
            'dashedKeys' => ['3:4'],
        ];
        $this->postJson($url, $layout)->assertOk()->assertJsonPath('version', 1);
        $this->postJson($url, $layout)->assertConflict();
        $this->get('/general/organization-structure?department=operations')
            ->assertViewHas('layout', fn ($value) => $value['state']['hiddenSystemKeys'] === ['2:3']
                && $value['state']['offsets']->{2}['x'] === 45.5);
        $this->get('/general/organization-structure')->assertViewHas('layout', fn ($value) => $value['version'] === 0);

        $invalid = $this->layout('operations', 1);
        $invalid['state']['offsets'][1] = ['x' => 7];
        $this->postJson($url, $invalid)->assertUnprocessable()->assertJsonValidationErrors('state');
        $this->postJson($url, $this->layout('unknown'))->assertUnprocessable()->assertJsonValidationErrors('department');
        $this->postJson($url, $this->layout('operations', 1))->assertOk()->assertJsonPath('version', 2);
        $this->get('/general/organization-structure?department=operations')
            ->assertViewHas('layout', fn ($value) => $value['version'] === 2 && $value['state']['customRelations'] === []);
        $this->assertSame('2', DB::table('employee_basic_data')->where('employee_id', 3)->value('direct_supervision'));
    }

    private function layout(string $department = '', int $version = 0): array
    {
        return [
            'department' => $department,
            'version' => $version,
            'state' => ['offsets' => [], 'customRelations' => [], 'hiddenSystemKeys' => [], 'dashedKeys' => []],
        ];
    }

    private function signIn(int $id): void
    {
        $this->withSession([
            'auth_token' => 'test-session',
            'user' => ['id' => $id, 'type' => 'employee', 'name' => 'Test Employee'],
            'user_preferences' => \App\Http\Controllers\SettingsController::DEFAULT_PREFERENCES,
        ]);
    }

    private function employee(int $id, string $name, ?string $supervisor, string $department, array $overrides = [], bool $active = true): void
    {
        DB::table('employee')->insert(['employee_id' => $id, 'eci' => 'ECI-'.$id, 'is_active' => $active]);
        DB::table('employee_basic_data')->insert($overrides + [
            'employee_id' => $id, 'first_name' => $name, 'last_name' => '', 'position' => 'Staff',
            'department' => $department, 'home_base' => 'Jakarta', 'direct_supervision' => $supervisor,
            'employee_group' => 'INTERNAL', 'employee_type' => 'Internal', 'block' => false, 'deletion_flag' => false,
        ]);
    }
}
