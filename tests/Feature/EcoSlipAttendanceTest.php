<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EcoSlipAttendanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::statement('CREATE TABLE app_configs (id INTEGER PRIMARY KEY, "key" TEXT UNIQUE, value TEXT)');
    }

    private const URL = '/api/external/ecoslip/v1/attendance';
    private const TOKEN = 'synthetic-attendance-token';

    public function test_endpoint_requires_dedicated_token_entity_and_month(): void
    {
        config([
            'services.ecoslip_attendance.token' => self::TOKEN,
            'services.ecoslip_employees.token' => 'synthetic-employee-token',
        ]);

        $this->getJson(self::URL.'?entity=ECLECTIC&month=2026-11')->assertUnauthorized();
        $this->withToken('synthetic-employee-token')
            ->getJson(self::URL.'?entity=ECLECTIC&month=2026-11')->assertUnauthorized();
        $this->withToken(self::TOKEN)->getJson(self::URL.'?entity=OTHER&month=2026-11')->assertForbidden();
        $this->getJson(self::URL.'?entity=ECLECTIC&month=2026-13')->assertUnprocessable();
        $this->getJson(self::URL.'?entity=ECLECTIC&month[]=2026-11')->assertUnprocessable();
    }

    public function test_monthly_snapshot_aggregates_approved_internal_time_by_work_date(): void
    {
        config(['services.ecoslip_attendance.token' => self::TOKEN]);
        DB::unprepared(<<<'SQL'
            CREATE TABLE employee (employee_id INTEGER, is_active INTEGER);
            CREATE TABLE employee_basic_data (employee_id INTEGER, employee_group TEXT, block INTEGER, deletion_flag INTEGER);
            CREATE TABLE timesheets (id INTEGER PRIMARY KEY, employee_id INTEGER, date TEXT, activity_date TEXT,
                start_time TEXT, end_time TEXT, status TEXT, deleted_at TEXT);
            INSERT INTO employee VALUES (42, 1), (43, 1), (44, 1), (45, 0);
            INSERT INTO employee_basic_data VALUES (42, 'INTERNAL', 0, 0), (43, 'INTERNSHIP', 0, 0), (44, 'EXTERNAL', 0, 0), (45, 'INTERNAL', 0, 0);
            INSERT INTO timesheets VALUES
                (1, 42, '2026-11-01', NULL, '08:00:00', '11:00:00', 'approved', NULL),
                (2, 42, '2026-12-01', '2026-11-01', '10:00:00', '12:30:00', 'approved', NULL),
                (3, 42, '2026-11-01', NULL, '14:00:00', '15:00:00', 'approved', NULL),
                (4, 42, '2026-11-01', NULL, '16:00:00', '17:00:00', 'draft', NULL),
                (5, 42, '2026-11-01', NULL, '17:00:00', '18:00:00', 'submitted', NULL),
                (6, 42, '2026-11-01', NULL, '18:00:00', '19:00:00', 'rejected', NULL),
                (7, 42, '2026-11-01', NULL, '19:00:00', '20:00:00', 'approved', '2026-11-03'),
                (8, 43, '2026-11-01', NULL, '08:00:00', '16:00:00', 'approved', NULL),
                (9, 44, '2026-11-01', NULL, '08:00:00', '16:00:00', 'approved', NULL),
                (10, 42, '2026-11-30', '2026-10-31', '07:00:00', '08:00:00', 'approved', NULL),
                (11, 42, '2026-11-30', NULL, '22:00:00', '01:00:00', 'approved', NULL),
                (12, 42, '2026-11-30', NULL, '23:30:00', '02:00:00', 'approved', NULL),
                (13, 42, '2026-12-01', NULL, '08:00:00', '16:00:00', 'approved', NULL),
                (14, 45, '2026-11-01', NULL, '08:00:00', '16:00:00', 'approved', NULL);
            SQL);

        $this->withToken(self::TOKEN)->getJson(self::URL.'?entity=ECLECTIC&month=2026-11')
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('month', '2026-11')
            ->assertJsonPath('rows', [
                ['employeeId' => '42', 'date' => '2026-11-01', 'workedMinutes' => 330],
                ['employeeId' => '42', 'date' => '2026-11-30', 'workedMinutes' => 240],
            ]);

        $this->getJson(self::URL.'?entity=ECLECTIC&month=2026-09')->assertOk()->assertJsonPath('rows', []);
    }
}
