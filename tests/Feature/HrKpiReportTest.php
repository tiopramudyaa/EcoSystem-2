<?php

namespace Tests\Feature;

use App\Services\HrKpiReport;
use App\Services\WorkforceStatsReport;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use PDOException;

class HrKpiReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', DB::getDefaultConnection());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

    }

    public function test_both_reports_use_hcm_workforce_records(): void
    {
        config(['database.connections.adm_headcount' => null]);
        foreach ([
            'employee (employee_id INTEGER PRIMARY KEY, eci TEXT, is_active INTEGER)',
            'employee_basic_data (employee_id INTEGER, first_name TEXT, last_name TEXT, nick_name TEXT, position TEXT, department TEXT, division TEXT, home_base TEXT, birth_date TEXT, gender TEXT, since_date TEXT, employee_group TEXT, employee_subgroup TEXT, block INTEGER, deletion_flag INTEGER)',
            'employee_hr_profile (employee_id INTEGER, employment_status TEXT, grade_id INTEGER)',
            'grades (id INTEGER PRIMARY KEY, name TEXT)',
            'offboardings (employee_id INTEGER, effective_date TEXT, status TEXT, access_deactivated_at TEXT)',
            'leave_permit_applications (employee_id INTEGER, start_date TEXT, end_date TEXT, total_days REAL, status TEXT)',
            'modules (id INTEGER PRIMARY KEY, name TEXT)',
            'employee_qualification (employee_id INTEGER, module_id INTEGER)',
        ] as $table) {
            DB::statement('CREATE TABLE '.$table);
        }

        $this->assertSame(0, app(HrKpiReport::class)->load()['activeCount']);
        $this->assertSame([], app(WorkforceStatsReport::class)->load()['locations']);

        DB::statement("INSERT INTO employee VALUES (1, 'A', 1), (2, 'B', 1), (3, 'C', 1), (4, 'D', 1), (5, 'E', 0), (6, 'F', 1), (7, 'G', 1), (8, 'H', 1), (9, 'I', 1), (10, 'J', 1)");
        DB::statement("INSERT INTO employee_basic_data VALUES
            (1, 'Ada', 'Alpha', NULL, 'SAP Consultant', 'Finance Accounting', 'OPERATIONS', 'Jakarta', '2000-06-02', 'Female', '2024-01-01', 'INTERNAL', NULL, 0, 0),
            (2, 'Bima', NULL, NULL, 'Sales Engineer', NULL, NULL, 'Jakarta', '1990-06-02', 'Laki-laki', '2024-01-01', 'INTERNAL', NULL, 0, 0),
            (3, 'Citra', NULL, NULL, 'Analyst', 'Human Capital', NULL, 'Bandung', NULL, NULL, NULL, 'INTERNAL', NULL, 0, 0),
            (4, 'Dian', NULL, NULL, NULL, NULL, NULL, NULL, '2090-01-01', 'Male', '2024-01-01', 'EXTERNAL', NULL, 0, 0),
            (5, 'Former', NULL, NULL, 'Consultant', NULL, NULL, NULL, NULL, NULL, '2024-01-01', 'INTERNAL', NULL, 0, 0),
            (6, 'Intern', NULL, NULL, 'Consultant', NULL, NULL, NULL, NULL, NULL, '2024-01-01', 'INTERNSHIP', NULL, 0, 0),
            (7, 'Future', NULL, NULL, 'Consultant', NULL, NULL, NULL, NULL, NULL, '2026-06-03', 'INTERNAL', NULL, 0, 0),
            (8, 'System', NULL, NULL, 'Consultant', NULL, NULL, NULL, NULL, NULL, '2024-01-01', 'INTERNAL', 'System', 0, 0),
            (9, 'Blocked', NULL, NULL, 'Consultant', NULL, NULL, NULL, NULL, NULL, '2024-01-01', 'INTERNAL', NULL, 1, 0),
            (10, 'Deleted', NULL, NULL, 'Consultant', NULL, NULL, NULL, NULL, NULL, '2024-01-01', 'INTERNAL', NULL, 0, 1)");
        DB::statement("INSERT INTO grades VALUES (1, 'Senior Consultant')");
        DB::statement("INSERT INTO employee_hr_profile VALUES (1, 'permanent', 1), (2, 'contract', NULL)");
        DB::statement("INSERT INTO offboardings VALUES
            (5, '2025-12-31', 'completed', NULL),
            (5, '2026-01-01', 'completed', NULL), (5, '2026-01-02', 'completed', NULL),
            (4, '2026-06-01', 'in_progress', NULL), (3, '2026-06-01', 'cancelled', NULL),
            (2, '2026-06-03', 'completed', NULL), (6, '2026-01-01', 'completed', NULL)");
        DB::statement("INSERT INTO leave_permit_applications VALUES
            (1, '2026-05-29', '2026-06-03', 4, 'approved'),
            (2, '2026-06-02', '2026-06-02', 0.5, 'approved'),
            (3, '2026-06-02', '2026-06-02', 1, 'pending'),
            (5, '2026-06-02', '2026-06-02', 1, 'approved')");
        DB::statement("INSERT INTO modules VALUES (1, 'FI'), (2, 'MM')");
        DB::statement('INSERT INTO employee_qualification VALUES (1, 1), (1, 1), (1, 2), (2, 1)');

        $date = new DateTimeImmutable('2026-06-01T17:15:00+00:00');
        $kpi = app(HrKpiReport::class)->load($date);
        $this->assertSame('2026-06-02', $kpi['asOf']->format('Y-m-d'));
        $this->assertSame(4, $kpi['activeCount']);
        $this->assertEquals(31, $kpi['medianAge']);
        $this->assertSame([20 => 1, 30 => 1, 40 => 0, 50 => 0, 60 => 0], $kpi['ageBuckets']);
        $this->assertSame(['Pria' => 2, 'Wanita' => 1, 'Lainnya' => 1], $kpi['genderCounts']);
        $this->assertSame(['Contract (PKWT)' => 1, 'Permanent (PKWTT)' => 1, 'Belum Diisi' => 2], $kpi['statusCounts']);
        $this->assertSame(['D'], array_column($kpi['departmentEmployees']['Belum Dipetakan'], 'id'));
        $this->assertSame(1, $kpi['terminationCount']);
        $this->assertSame(20.0, $kpi['turnoverRate']);
        $this->assertSame(2.5, $kpi['leaveDays']);
        $this->assertSame(31.25, $kpi['absenceRate']);

        $stats = app(WorkforceStatsReport::class)->load($date);
        $this->assertSame(4, $stats['activeCount']);
        $this->assertSame([1, 1, 1], array_column($stats['divisions'], 'value'));
        $this->assertSame('Senior Consultant', $stats['gradePanels'][2]['grades'][0]['label']);
        $this->assertSame('SAP Consultant', $stats['gradePanels'][2]['details'][0]['label']);
        $this->assertSame('Belum Diisi', $stats['gradePanels'][1]['grades'][0]['label']);
        $this->assertSame(['FI', 'MM'], array_column($stats['modules'], 'label'));
        $this->assertSame([1, 1], array_column($stats['modules'], 'value'));
        $this->assertSame([100.0, 100.0], array_column($stats['modules'], 'percent'));
        $this->assertSame(1, $stats['moduleTeamCount']);
        $this->assertSame(0, $stats['moduleUnmappedCount']);
        $this->assertSame(['A', 'B'], array_column($stats['locationEmployees']['Jakarta'], 'employee_code'));
    }

    public function test_only_the_registered_role_can_open_hr_kpi_and_data_errors_are_private(): void
    {
        $this->mock(\App\Services\Approval\ApprovalEngine::class)->shouldReceive('isApproverAnywhere')->andReturnFalse();
        $this->mock(\App\Services\Overtime\OvertimeService::class)->shouldReceive('isDesignatedApprover')->andReturnFalse();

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
        (require database_path('migrations/2026_11_29_100004_register_hr_kpi_menu.php'))->up();

        $report = $this->mock(HrKpiReport::class);
        $report->shouldReceive('load')->once()->andReturn([
            'asOf' => new DateTimeImmutable('2026-06-02'), 'activeCount' => 0,
            'medianAge' => null, 'averageAge' => null, 'ageBuckets' => [20 => 0],
            'turnoverRate' => 0, 'terminationCount' => 0, 'absenceRate' => 0, 'leaveDays' => 0,
            'genderCounts' => ['Pria' => 0, 'Wanita' => 0, 'Lainnya' => 0], 'genderMalePie' => 0,
            'statusCounts' => [], 'departmentCounts' => ['Project & Operations' => 0], 'departmentEmployees' => [],
        ]);
        $report->shouldReceive('load')->once()->andThrow(new PDOException('private source error'));

        $url = route('general.hr-kpi.index');
        $this->get($url)->assertRedirectContains(route('login'));

        $this->withSession($this->employeeSession(2))->getJson($url)->assertForbidden();
        $response = $this->withSession($this->employeeSession(1))->get($url)
            ->assertOk()
            ->assertSee('Employee Department Breakdown')
            ->assertSee('Belum ada data departemen.');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame(2, substr_count($response->getContent(), '>HR KPI<'));

        $response = $this->get($url)->assertStatus(503)
            ->assertSee('Data HR KPI HCM sedang tidak tersedia.')
            ->assertDontSee('private source error');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    private function employeeSession(int $employeeId): array
    {
        return [
            'auth_token' => 'test-token',
            'user' => ['id' => $employeeId, 'type' => 'employee', 'name' => 'Test Employee'],
            'user_preferences' => \App\Http\Controllers\SettingsController::DEFAULT_PREFERENCES,
        ];
    }
}
