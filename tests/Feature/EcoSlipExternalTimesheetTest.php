<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EcoSlipExternalTimesheetTest extends TestCase
{
    private const URL = '/api/external/ecoslip/v1/external-timesheets';
    private const TOKEN = 'synthetic-external-timesheet-token';

    public function test_export_requires_a_dedicated_token_and_valid_scope(): void
    {
        config([
            'services.ecoslip_external_timesheets.token' => self::TOKEN,
            'services.ecoslip_attendance.token' => 'synthetic-attendance-token',
        ]);

        $this->getJson(self::URL.'?entity=ECLECTIC&month=2026-11')->assertUnauthorized();
        $this->withToken('synthetic-attendance-token')
            ->getJson(self::URL.'?entity=ECLECTIC&month=2026-11')->assertUnauthorized();
        $this->withToken(self::TOKEN)->getJson(self::URL.'?entity=OTHER&month=2026-11')->assertForbidden();
        $this->getJson(self::URL.'?entity=ECLECTIC&month=2026-13')->assertUnprocessable();
        $this->getJson(self::URL.'?entity=ECLECTIC&month[]=2026-11')->assertUnprocessable();
    }

    public function test_snapshot_contains_only_approved_sheets_and_their_activity_data(): void
    {
        config(['services.ecoslip_external_timesheets.token' => self::TOKEN]);
        DB::unprepared(<<<'SQL'
            CREATE TABLE employee_contract (contract_id INTEGER PRIMARY KEY, employee_id INTEGER,
                contract_number TEXT, start_date TEXT, end_date TEXT);
            CREATE TABLE employee_basic_data (employee_id INTEGER PRIMARY KEY, first_name TEXT, last_name TEXT, nick_name TEXT);
            CREATE TABLE external_timesheets (id INTEGER PRIMARY KEY, sheet_no TEXT, employee_id INTEGER,
                contract_id INTEGER, period_year INTEGER, period_month INTEGER, status TEXT, approved_at TEXT, rate NUMERIC);
            CREATE TABLE external_timesheet_entries (id INTEGER PRIMARY KEY, timesheet_id INTEGER, work_date TEXT, activity TEXT,
                project_label TEXT, location TEXT, start_time TEXT, end_time TEXT, hours NUMERIC);
            INSERT INTO employee_contract VALUES (9, 7, '0009', '2026-10-01', NULL);
            INSERT INTO employee_basic_data VALUES (7, 'Test', 'Consultant', NULL);
            INSERT INTO external_timesheets VALUES
                (1, 'EXT-TS/2026/11/0001', 7, 9, 2026, 11, 'approved', '2026-11-05 12:00:00', 12),
                (2, 'EXT-TS/2026/11/0002', 7, 9, 2026, 11, 'submitted', NULL, 13),
                (3, 'EXT-TS/2026/12/0003', 7, 9, 2026, 12, 'approved', '2026-12-04 12:00:00', 14);
            INSERT INTO external_timesheet_entries VALUES
                (5, 1, '2026-11-03', 'Review', 'Alpha', 'REMOTE', '09:00:00', '10:30:00', 1.5),
                (6, 1, '2026-11-04', 'Testing', NULL, NULL, NULL, NULL, 2),
                (7, 2, '2026-11-04', 'Exclude this', NULL, NULL, NULL, NULL, 10);
            SQL);

        $this->withToken(self::TOKEN)->getJson(self::URL.'?entity=ECLECTIC&month=2026-11')
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(1, 'sheets')->assertJsonCount(2, 'sheets.0.entries')
            ->assertJsonPath('sheets.0.id', '1')->assertJsonPath('sheets.0.consultantId', '7')
            ->assertJsonPath('sheets.0.contractCode', '0009')->assertJsonPath('sheets.0.entries.0.hours', 1.5)
            ->assertJsonPath('sheets.0.entries.0.startTime', '09:00:00')
            ->assertJsonMissingPath('sheets.0.rate');

        $this->getJson(self::URL.'?entity=ECLECTIC&month=2026-10')->assertOk()->assertJsonPath('sheets', []);
        $this->getJson(self::URL.'?entity=ECLECTIC&month=2026-12')->assertUnprocessable();
    }
}

