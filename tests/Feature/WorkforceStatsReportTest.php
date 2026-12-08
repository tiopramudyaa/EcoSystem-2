<?php

namespace Tests\Feature;

use App\Http\Controllers\SettingsController;
use App\Services\Approval\ApprovalEngine;
use App\Services\Overtime\OvertimeService;
use App\Services\WorkforceStatsReport;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use PDOException;

class WorkforceStatsReportTest extends TestCase
{
    public function test_stats_is_private_and_menu_access_controls_the_whole_report(): void
    {
        $this->assertSame('sqlite', DB::getDefaultConnection());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->mock(ApprovalEngine::class)->shouldReceive('isApproverAnywhere')->andReturnFalse();
        $this->mock(OvertimeService::class)->shouldReceive('isDesignatedApprover')->andReturnFalse();

        foreach ([
            'user_menu_favorites (id INTEGER PRIMARY KEY, employee_id INTEGER, menu_path TEXT, sort_order INTEGER)',
            'app_configs (id INTEGER PRIMARY KEY, key TEXT, value TEXT)',
            'employee (employee_id INTEGER PRIMARY KEY, is_active INTEGER)',
            'employee_basic_data (employee_id INTEGER, employee_group TEXT, employee_type TEXT)',
            'menu (id INTEGER PRIMARY KEY, parent_id INTEGER, name TEXT, slug TEXT UNIQUE, type TEXT, route_name TEXT, icon TEXT, order_seq INTEGER, is_active INTEGER, created_at TEXT, updated_at TEXT)',
            'employee_role (id INTEGER PRIMARY KEY, name TEXT)',
            'employee_role_assignment (employee_id INTEGER, role_id INTEGER, created_at TEXT, updated_at TEXT)',
            'delivery_project_employee (delivery_projects_id INTEGER, employee_id INTEGER, role TEXT, start_date TEXT, end_date TEXT)',
            'delivery_projects (id INTEGER PRIMARY KEY, project_manager_id INTEGER)',
            'role_menu (role_id INTEGER, menu_id INTEGER, can_view INTEGER, can_create INTEGER, can_edit INTEGER, can_delete INTEGER, created_at TEXT, updated_at TEXT)',
        ] as $table) {
            DB::statement('CREATE TABLE '.$table);
        }
        DB::statement("INSERT INTO menu (id, slug, is_active) VALUES (1, 'general', 1)");
        DB::statement("INSERT INTO employee_role VALUES (1, 'EC Administrator'), (2, 'Delivery Project Manager')");
        DB::statement('INSERT INTO employee VALUES (1, 1), (2, 1)');
        DB::statement('INSERT INTO employee_role_assignment (employee_id, role_id) VALUES (1, 1), (2, 2)');
        (require database_path('migrations/2026_11_29_100005_register_stats_menu.php'))->up();

        $report = $this->mock(WorkforceStatsReport::class);
        $report->shouldReceive('load')->once()->andReturn([
            'asOf' => new DateTimeImmutable('2026-11-29'),
            'activeCount' => 1,
            'divisions' => [['label' => 'Example', 'value' => 1, 'percent' => 100, 'color' => '#0f766e']],
            'divisionTotal' => 1,
            'largestDivision' => ['label' => 'Example', 'value' => 1, 'percent' => 100],
            'smallestDivision' => ['label' => 'Example', 'value' => 1, 'percent' => 100],
            'gradePanels' => [['label' => 'Example', 'grades' => [], 'details' => [], 'total' => 0]],
            'modules' => [['label' => '</script><script>alert(1)</script>', 'value' => 1, 'percent' => 100]],
            'locations' => [['label' => 'Jakarta', 'value' => 1, 'color' => '#0f766e']],
            'moduleTeamCount' => 1, 'moduleUnmappedCount' => 0,
            'locationEmployees' => ['Jakarta' => [['employee_code' => 'TEST-01', 'employee_name' => 'Test Employee']]],
        ]);
        $report->shouldReceive('load')->once()->andThrow(new PDOException('private source error'));

        $url = route('general.stats.index');
        $this->get($url)->assertRedirectContains(route('login'));
        $this->withSession($this->employeeSession(2))->getJson($url)->assertForbidden();
        $response = $this->withSession($this->employeeSession(1))->get($url)->assertOk()
            ->assertSee('Stats 3 Divisi')
            ->assertSee('Grade per Divisi')
            ->assertSee('Distribusi Lokasi')
            ->assertSee('TEST-01')
            ->assertDontSee('<script>alert(1)</script>', false);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame(2, substr_count($response->getContent(), '>Stats<'));
        $response = $this->get($url)->assertStatus(503)->assertSee('Data Stats HCM sedang tidak tersedia.')
            ->assertDontSee('private source error');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    private function employeeSession(int $id): array
    {
        return [
            'auth_token' => 'test-token',
            'user' => ['id' => $id, 'type' => 'employee', 'name' => 'Test Employee'],
            'user_preferences' => SettingsController::DEFAULT_PREFERENCES,
        ];
    }
}
