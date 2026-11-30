<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EcoSlipEmployeeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::statement('CREATE TABLE app_configs (id INTEGER PRIMARY KEY, "key" TEXT UNIQUE, value TEXT)');
    }

    private const URL = '/api/external/ecoslip/v1/employees';

    public function test_service_token_and_entity_scope_are_required(): void
    {
        config(['services.ecoslip_employees.token' => 'synthetic-service-token']);
        $this->getJson(self::URL.'?entity=ECLECTIC')->assertUnauthorized();
        $this->withToken('invalid-token')->getJson(self::URL.'?entity=ECLECTIC')->assertUnauthorized();
        $this->withToken('synthetic-service-token')->getJson(self::URL.'?entity=OTHER')->assertForbidden();
    }

    public function test_snapshot_exports_scoped_employee_fields_and_marks_ambiguous_records(): void
    {
        config(['services.ecoslip_employees.token' => 'synthetic-service-token']);
        DB::unprepared(<<<'SQL'
            CREATE TABLE employee (employee_id INTEGER, eci TEXT, is_active INTEGER);
            CREATE TABLE employee_basic_data (
                employee_id INTEGER, first_name TEXT, last_name TEXT, employee_group TEXT,
                employee_subgroup TEXT, position TEXT, home_base TEXT, personnel_area TEXT,
                since_date TEXT, block INTEGER, deletion_flag INTEGER
            );
            CREATE TABLE employee_contract (
                employee_id INTEGER, contract_type TEXT, salary NUMERIC, start_date TEXT, end_date TEXT, is_active INTEGER
            );
            CREATE TABLE employee_bank (
                employee_id INTEGER, bank_name TEXT, account_number TEXT, valid_from TEXT, valid_to TEXT
            );
            CREATE TABLE employee_identification (
                employee_id INTEGER, identification_type TEXT, identification_number TEXT, valid_from TEXT, valid_to TEXT
            );
            INSERT INTO employee VALUES (1, 'E001', 1), (2, 'I002', 1), (3, 'X003', 1), (4, 'E004', 1),
                (5, 'E005', 0), (6, 'E006', 1), (7, 'E007', 1);
            INSERT INTO employee_basic_data VALUES
                (1, 'Example', 'Employee', 'INTERNAL', 'PKWT', 'Analyst', 'Jakarta', NULL, '2020-01-01', 0, 0),
                (2, 'Example', 'Intern', 'INTERNSHIP', NULL, NULL, NULL, NULL, NULL, 0, 0),
                (3, 'Example', 'External', 'EXTERNAL', NULL, NULL, NULL, NULL, NULL, 0, 0),
                (4, 'Example', 'Active', 'INTERNAL', NULL, NULL, NULL, 'Bandung', '2020-01-01', NULL, NULL),
                (5, 'Example', 'Inactive', 'INTERNAL', NULL, NULL, NULL, NULL, NULL, 0, 0),
                (6, 'Example', 'Blocked', 'INTERNAL', NULL, NULL, NULL, NULL, NULL, 1, 0),
                (7, 'Example', 'Deleted', 'INTERNAL', NULL, NULL, NULL, NULL, NULL, 0, 1);
            INSERT INTO employee_contract VALUES
                (1, 'PKWT', 6000000, '2020-01-01', NULL, 1),
                (1, 'Future', 10000000, '2099-01-01', NULL, 1);
            INSERT INTO employee_bank VALUES
                (1, 'Example bank', '000001', NULL, NULL),
                (4, 'First bank', '000002', NULL, NULL),
                (4, 'Second bank', '000003', NULL, NULL);
            INSERT INTO employee_identification VALUES
                (1, 'NPWP', '0000012345', NULL, NULL),
                (1, 'NPWP', 'EXPIRED', NULL, '2000-01-01'),
                (1, 'KTP', 'SENSITIVE', NULL, NULL);
            SQL);

        $this->withToken('synthetic-service-token')->getJson(self::URL.'?entity=ECLECTIC')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(2, 'employees')
            ->assertJsonPath('employees.0.employeeId', '1')
            ->assertJsonPath('employees.0.contractAmount', 6000000)
            ->assertJsonPath('employees.0.account', '000001')
            ->assertJsonPath('employees.0.taxId', '0000012345')
            ->assertJsonPath('employees.1.employeeId', '4')
            ->assertJsonPath('employees.1.status', 'Active')
            ->assertJsonPath('employees.1.location', 'Bandung')
            ->assertJsonPath('employees.1.account', null)
            ->assertJsonPath('employees.1.reviewFields', ['Bank'])
            ->assertDontSee('SENSITIVE')
            ->assertDontSee('X003');
    }
}
