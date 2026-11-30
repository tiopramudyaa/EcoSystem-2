<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EcoSlipProjectWorkTest extends TestCase
{
    private const URL = '/api/external/ecoslip/v1/project-work';
    private const TOKEN = 'synthetic-project-work-token';

    public function test_export_requires_its_dedicated_token_and_entity_scope(): void
    {
        config(['services.ecoslip_project_work.token' => self::TOKEN]);

        $this->getJson(self::URL.'?entity=ECLECTIC&month=2026-11')->assertUnauthorized();
        $this->withToken('other-token')->getJson(self::URL.'?entity=ECLECTIC&month=2026-11')->assertUnauthorized();
        $this->withToken(self::TOKEN)->getJson(self::URL.'?entity=OTHER&month=2026-11')->assertForbidden();
        $this->getJson(self::URL.'?entity=ECLECTIC&month[]=2026-11')->assertUnprocessable();
    }

    public function test_snapshot_is_limited_to_approved_internal_project_work_in_the_requested_month(): void
    {
        config(['services.ecoslip_project_work.token' => self::TOKEN]);
        DB::unprepared(<<<'SQL'
            CREATE TABLE employee_basic_data (employee_id INTEGER PRIMARY KEY, employee_group TEXT);
            CREATE TABLE delivery_project_employee (delivery_projects_id INTEGER, employee_id INTEGER, employee_type TEXT, role TEXT, start_date TEXT, end_date TEXT);
            CREATE TABLE timesheets (id INTEGER PRIMARY KEY, employee_id INTEGER, delivery_projects_id INTEGER,
                date TEXT, activity_date TEXT, duration_minutes INTEGER, status TEXT, approved_at TEXT, deleted_at TEXT, is_non_project INTEGER);
            INSERT INTO employee_basic_data VALUES (7, 'INTERNAL'), (9, 'EXTERNAL'), (10, 'INTERNAL');
            INSERT INTO delivery_project_employee VALUES (5, 7, 'Internal', 'Lead', '2026-11-30', NULL),
                (5, 7, 'Internal', ' LEAD ', '2026-11-01', NULL), (5, 7, 'Internal', 'Past', NULL, '2026-11-20'),
                (5, 10, 'Internal', 'Lead', NULL, NULL), (5, 10, 'Internal', 'Member', NULL, NULL);
            INSERT INTO timesheets VALUES
                (1, 7, 5, '2026-12-03', '2026-11-30', 90, 'approved', '2026-12-03', NULL, 0),
                (2, 7, 5, '2026-11-03', NULL, 15, 'submitted', NULL, NULL, 0),
                (3, 7, 5, '2026-11-07', NULL, 20, 'approved', '2026-11-08', '2026-11-09', 0),
                (4, 9, 5, '2026-11-03', NULL, 30, 'approved', '2026-11-04', NULL, 0),
                (5, 7, 5, '2026-12-01', NULL, 30, 'approved', '2026-12-02', NULL, 0),
                (6, 10, 5, '2026-11-03', NULL, 30, 'approved', '2026-11-04', NULL, 0),
                (7, 7, 5, '2026-11-03', NULL, 0, 'approved', '2026-11-04', NULL, 0),
                (8, 7, 5, '2026-11-03', NULL, 50, 'approved', '2026-11-04', NULL, 1);
            SQL);

        $this->withToken(self::TOKEN)->getJson(self::URL.'?entity=ECLECTIC&month=2026-11')
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(2, 'rows')->assertJsonPath('rows.0.id', '1')
            ->assertJsonPath('rows.0.projectId', '5')->assertJsonPath('rows.0.date', '2026-11-30')
            ->assertJsonPath('rows.0.role', 'LEAD')->assertJsonPath('rows.0.minutes', 90)
            ->assertJsonPath('rows.1.id', '6')->assertJsonPath('rows.1.role', null);

        $this->getJson(self::URL.'?entity=ECLECTIC&month=2026-10')->assertOk()->assertJsonPath('rows', []);
    }
}
