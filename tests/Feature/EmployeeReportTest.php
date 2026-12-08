<?php

namespace Tests\Feature;

use App\Http\Controllers\SettingsController;
use App\Services\Approval\ApprovalEngine;
use App\Services\EmployeeReport;
use App\Services\Overtime\OvertimeService;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;

class EmployeeReportTest extends TestCase
{
    private const REPORT = '/general/employee-report';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::getDefaultConnection());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        config(['database.connections.adm_headcount' => null]);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-06-30 12:00:00', 'Asia/Jakarta'));
        $this->mock(ApprovalEngine::class)->shouldReceive('isApproverAnywhere')->andReturnFalse();
        $this->mock(OvertimeService::class)->shouldReceive('isDesignatedApprover')->andReturnFalse();

        foreach ([
            'app_configs (id INTEGER PRIMARY KEY, key TEXT, value TEXT)',
            'user_menu_favorites (id INTEGER PRIMARY KEY, employee_id INTEGER, menu_path TEXT, sort_order INTEGER)',
            'employee (employee_id INTEGER PRIMARY KEY, eci TEXT, is_active INTEGER)',
            'employee_basic_data (employee_id INTEGER PRIMARY KEY, first_name TEXT, last_name TEXT, nick_name TEXT, gender TEXT, birth_place TEXT, birth_date TEXT, position TEXT, employee_type TEXT, employee_group TEXT, employee_subgroup TEXT, division TEXT, department TEXT, home_base TEXT, since_date TEXT)',
            'offboardings (id INTEGER PRIMARY KEY, employee_id INTEGER, employee_type TEXT, status TEXT, effective_date TEXT, reason_code TEXT, offboarding_type TEXT)',
            'employee_address (address_id INTEGER PRIMARY KEY, employee_id INTEGER, cell_phone_country TEXT, cell_phone TEXT, email_work TEXT, email_personal TEXT, street TEXT, house_number TEXT, rural_urban_village TEXT, district TEXT, city TEXT, region TEXT, postal_code TEXT, country TEXT, is_primary INTEGER, valid_from TEXT, valid_to TEXT)',
            'employee_identification (identification_id INTEGER PRIMARY KEY, employee_id INTEGER, identification_type TEXT, identification_number TEXT, valid_from TEXT, valid_to TEXT, entry_date TEXT)',
            'employee_bank (bank_id INTEGER PRIMARY KEY, employee_id INTEGER, account_number TEXT, valid_from TEXT, valid_to TEXT)',
            'employee_hr_profile (employee_id INTEGER PRIMARY KEY, employment_status TEXT, photo_path TEXT)',
            'employee_family (family_id INTEGER PRIMARY KEY, employee_id INTEGER, name TEXT, relation TEXT)',
            'employee_salary_components (id INTEGER PRIMARY KEY, employee_id INTEGER, name TEXT, amount NUMERIC)',
            'menu (id INTEGER PRIMARY KEY, parent_id INTEGER, name TEXT, slug TEXT UNIQUE, type TEXT, route_name TEXT, icon TEXT, order_seq INTEGER, is_active INTEGER, created_at TEXT, updated_at TEXT)',
            'employee_role (id INTEGER PRIMARY KEY, name TEXT)',
            'employee_role_assignment (employee_id INTEGER, role_id INTEGER)',
            'delivery_project_employee (delivery_projects_id INTEGER, employee_id INTEGER, role TEXT, start_date TEXT, end_date TEXT)',
            'delivery_projects (id INTEGER PRIMARY KEY, project_manager_id INTEGER)',
            'role_menu (role_id INTEGER, menu_id INTEGER, can_view INTEGER, can_create INTEGER, can_edit INTEGER, can_delete INTEGER, created_at TEXT, updated_at TEXT)',
        ] as $table) {
            DB::statement('CREATE TABLE '.$table);
        }

        DB::statement("INSERT INTO menu (id, slug, is_active) VALUES (1, 'general', 1)");
        DB::statement("INSERT INTO employee_role VALUES (1, 'EC Administrator'), (2, 'Limited Export'), (3, 'No Report'), (4, 'No Basic'), (5, 'View Only')");
        foreach (range(1, 5) as $role) {
            DB::table('employee')->insert(['employee_id' => 100 + $role, 'is_active' => true]);
            DB::table('employee_role_assignment')->insert(['employee_id' => 100 + $role, 'role_id' => $role]);
        }
        (require database_path('migrations/2026_11_29_100006_register_employee_report_menu.php'))->up();
        foreach ([EmployeeReport::BASIC, EmployeeReport::ADDRESS, EmployeeReport::IDENTIFICATION, EmployeeReport::BANK, EmployeeReport::PROFILE, EmployeeReport::OFFBOARDING] as $slug) {
            DB::table('menu')->insert(['slug' => $slug, 'is_active' => true]);
            $this->grant(1, $slug);
        }
        foreach ([2 => [EmployeeReport::MENU, EmployeeReport::BASIC, EmployeeReport::EXPORT], 3 => [EmployeeReport::BASIC],
            4 => [EmployeeReport::MENU, EmployeeReport::EXPORT], 5 => [EmployeeReport::MENU, EmployeeReport::BASIC]] as $role => $slugs) {
            foreach ($slugs as $slug) {
                $this->grant($role, $slug);
            }
        }

        foreach ([
            [1, 'Ada', true, 'INTERNAL', '2026-05-01', 'Finance', 'Jakarta'],
            [2, 'Bima', false, 'INTERNAL', '2024-01-01', 'Finance', 'Bandung'],
            [3, 'Citra', true, 'INTERNAL', '2026-06-20', 'Operations', 'Jakarta'],
            [4, 'Dian', false, 'INTERNAL', '2026-06-01', 'Operations', 'Jakarta'],
            [5, 'External', true, 'EXTERNAL', '2026-05-01', 'Finance', 'Jakarta'],
            [6, 'Intern', true, 'INTERNSHIP', '2026-05-01', 'Finance', 'Jakarta'],
            [7, 'System', true, 'INTERNAL', '2026-05-01', 'Finance', 'Jakarta'],
            [8, 'No Date', true, 'INTERNAL', null, null, null],
        ] as [$id, $name, $active, $group, $joined, $department, $home]) {
            DB::table('employee')->insert(['employee_id' => $id, 'eci' => sprintf('%04d', $id), 'is_active' => $active]);
            DB::table('employee_basic_data')->insert([
                'employee_id' => $id, 'first_name' => $name, 'last_name' => $id === 1 ? 'Alpha' : null,
                'employee_group' => $group, 'employee_type' => $group === 'EXTERNAL' ? 'External' : 'Internal',
                'employee_subgroup' => $id === 7 ? 'System' : null, 'since_date' => $joined,
                'department' => $department, 'division' => $department === 'Finance' ? 'Support' : $department,
                'position' => $department === 'Finance' ? 'Analyst' : 'Engineer', 'home_base' => $home,
                'birth_place' => $id === 1 ? 'Jakarta' : null, 'birth_date' => $id === 1 ? '2000-01-01' : null,
                'gender' => $id === 1 ? 'Female' : null,
            ]);
        }
        DB::statement("INSERT INTO offboardings VALUES
            (1, 2, 'Internal', 'completed', '2026-06-14', NULL, 'resignation'),
            (2, 2, 'Internal', 'completed', '2026-06-15', 'termination_efficiency', 'termination'),
            (3, 2, 'Internal', 'cancelled', '2026-06-18', NULL, 'resignation'),
            (4, 3, 'Internal', 'completed', '2025-01-01', NULL, 'resignation'),
            (5, 4, 'Internal', 'completed', '2025-03-01', NULL, 'resignation'),
            (6, 4, 'Internal', 'in_progress', '2026-07-01', NULL, 'resignation')");
        DB::statement("INSERT INTO employee_address (address_id, employee_id, street, cell_phone, email_work, email_personal, is_primary, valid_from, valid_to) VALUES
            (1,1,'Previous Address','7777',NULL,NULL,1,'2026-01-01','2026-05-31'),
            (2,1,'Primary Address','081234567','ada@example.test','=1+1',1,'2026-06-01',NULL),
            (3,1,'Nonprimary Address','8888',NULL,NULL,0,'2026-06-15',NULL),
            (4,1,'Future Address','9999',NULL,NULL,1,'2026-07-01',NULL)");
        DB::statement("INSERT INTO employee_identification VALUES
            (1,1,'KTP','0099887766554433','2026-06-01',NULL,'2026-06-01'), (2,1,'KTP','EXPIRED','2026-01-01','2026-05-31','2026-05-31'),
            (3,1,'BPJS_KETENAGAKERJAAN','00077',NULL,NULL,NULL), (4,1,'BPJS_KESEHATAN','00088',NULL,NULL,NULL)");
        DB::statement("INSERT INTO employee_bank VALUES (1,1,'EXPIRED-BANK','2026-01-01','2026-05-31'), (2,1,'001122','2026-06-01',NULL)");
        DB::statement("INSERT INTO employee_hr_profile (employee_id, employment_status) VALUES (1,'permanent')");
        DB::statement("INSERT INTO employee_family VALUES (1,1,'=1+1','Child'), (2,1,'Sibling','Sibling'), (3,2,'Outside filter','Spouse')");
        DB::statement("INSERT INTO employee_salary_components VALUES (1,1,'Basic',1234.50), (2,1,'Allowance',0), (3,2,'Outside filter',5000)");
    }

    public function test_scope_filters_employment_overlap_and_joins_use_hcm_records(): void
    {
        $this->signIn(1);
        $this->get(self::REPORT.'?search=ignored')->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('eci')->all() === ['0003', '0004', '0001', '0008'])
            ->assertViewHas('currentCount', 4)
            ->assertSee('Primary Address')->assertDontSee('Future Address')->assertDontSee('Nonprimary Address');

        $this->post(self::REPORT, ['scope' => 'past', 'period_start' => '2026-06-15', 'period_end' => '2026-06-15'])
            ->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('eci')->all() === ['0002'])
            ->assertSee('Efficiency')->assertViewHas('currentCount', 0);
        $this->post(self::REPORT, ['scope' => 'past', 'period_start' => '2026-06-16'])
            ->assertOk()->assertSee('Tidak ada data karyawan');
        $this->post(self::REPORT, [
            'scope' => 'all', 'month' => '2026-06', 'location' => 'Jakarta', 'position_filter' => 'Engineer',
            'start_date' => '2026-06-30', 'end_date' => '2026-06-01', 'subunit' => ['department:Operations', 'division:Support'],
        ])->assertOk()->assertViewHas('rows', fn ($rows) => $rows->pluck('eci')->all() === ['0003', '0004']);
        $this->post(self::REPORT, ['search' => 'Ada Alpha'])->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('eci')->all() === ['0001']);
        $this->post(self::REPORT, ['search' => '%'])->assertOk()->assertSee('Tidak ada data karyawan');
        $this->post(self::REPORT, ['month' => '2026-13'])->assertStatus(422)->assertSee('Periksa filter laporan');
    }

    public function test_permissions_apply_to_view_search_and_export_independently(): void
    {
        $this->get(self::REPORT)->assertRedirectContains(route('login'));
        foreach ([3, 4] as $role) {
            $this->signIn($role);
            $this->getJson(self::REPORT)->assertForbidden();
            $this->postJson(self::REPORT.'/export')->assertForbidden();
        }
        $this->signIn(5);
        $this->get(self::REPORT)->assertOk()->assertDontSee('Export XLSX');
        $this->postJson(self::REPORT.'/export')->assertForbidden();

        $this->signIn(2);
        $queried = [];
        DB::listen(function ($query) use (&$queried) {
            $queried[] = $query->sql;
        });
        $this->get(self::REPORT)->assertOk()->assertSee('Export XLSX')->assertDontSee('NIK / KTP')
            ->assertDontSee('No. Rekening')->assertDontSee('Primary Address')->assertDontSee('Status Kepegawaian');
        $this->post(self::REPORT, ['search' => '0099887766554433'])->assertOk()->assertSee('Tidak ada data karyawan');
        $this->post(self::REPORT, ['search' => 'ada@example.test'])->assertOk()->assertSee('Tidak ada data karyawan');
        $file = $this->post(self::REPORT.'/export', ['scope' => 'all'])->assertOk()->assertDownload()->baseResponse->getFile()->getPathname();
        try {
            $workbook = IOFactory::load($file);
            $this->assertSame(['Laporan Karyawan', 'Basic Data'], $workbook->getSheetNames());
            $headings = $workbook->getActiveSheet()->rangeToArray('A4:K4')[0];
            $this->assertSame(['No', 'Status', 'ID Karyawan', 'Nama Lengkap', 'Gender', 'Tempat, Tanggal Lahir',
                'Tanggal Bergabung', 'Tanggal Efektif Keluar', 'Divisi / Departemen', 'Posisi', 'Home Base'], $headings);
        } finally {
            unlink($file);
        }
        $this->assertDoesNotMatchRegularExpression('/employee_address|employee_identification|employee_bank|employee_family|employee_salary_components|employment_status|reason_code/', implode(' ', $queried));
    }

    public function test_xlsx_matches_filtered_table_and_identifiers_are_text(): void
    {
        $this->signIn(1);
        $filters = ['scope' => 'all', 'search' => '0099887766554433'];
        $page = $this->post(self::REPORT, $filters)->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->count() === 1);
        $download = $this->post(self::REPORT.'/export', $filters)->assertOk()->assertDownload();
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $download->headers->get('Cache-Control'));
        $file = $download->baseResponse->getFile()->getPathname();
        try {
            $sheet = IOFactory::load($file)->getActiveSheet();
            $this->assertSame(array_values($page->viewData('columns')), $sheet->rangeToArray('A4:U4')[0]);
            $this->assertSame(array_values($page->viewData('rows')->first()), $sheet->rangeToArray('A5:U5', null, false, false)[0]);
            foreach (['C5' => '0001', 'E5' => '0099887766554433', 'Q5' => '=1+1', 'R5' => '00077', 'S5' => '00088', 'T5' => '001122'] as $coordinate => $value) {
                $this->assertSame($value, $sheet->getCell($coordinate)->getValue());
                $this->assertSame(DataType::TYPE_STRING, $sheet->getCell($coordinate)->getDataType());
            }
            $this->assertSame(5, $sheet->getHighestDataRow());
        } finally {
            unlink($file);
        }
    }

    public function test_xlsx_includes_authorized_profile_records_for_the_filtered_employees(): void
    {
        foreach (['employee.section.family.view', 'employee.section.salary.view'] as $slug) {
            DB::table('menu')->insert(['slug' => $slug, 'is_active' => true]);
            $this->grant(1, $slug);
        }
        $this->signIn(1);
        $file = $this->post(self::REPORT.'/export', ['search' => 'Ada Alpha'])
            ->assertOk()->assertDownload()->baseResponse->getFile()->getPathname();

        try {
            // Read the workbook with the default binder, as when opening it in a new process.
            Cell::setValueBinder(new DefaultValueBinder());
            $workbook = IOFactory::load($file);
            $family = $workbook->getSheetByName('Family');
            $salary = $workbook->getSheetByName('Salary Components');
            $this->assertSame(3, $family->getHighestDataRow());
            $this->assertSame('0001', $family->getCell('A2')->getValue());
            $this->assertSame('=1+1', $family->getCell('C2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $family->getCell('C2')->getDataType());
            $this->assertSame('Sibling', $family->getCell('C3')->getValue());
            $this->assertSame(3, $salary->getHighestDataRow());
            $this->assertSame(1234.5, $salary->getCell('D2')->getValue());
            $this->assertEquals(0, $salary->getCell('D3')->getValue());
            $this->assertSame(DataType::TYPE_NUMERIC, $salary->getCell('D3')->getDataType());
        } finally {
            unlink($file);
        }
    }

    private function grant(int $role, string $slug): void
    {
        DB::table('role_menu')->insert([
            'role_id' => $role, 'menu_id' => DB::table('menu')->where('slug', $slug)->value('id'),
            'can_view' => true, 'can_create' => false, 'can_edit' => false, 'can_delete' => false,
        ]);
    }

    private function signIn(int $role): void
    {
        $this->withSession([
            'auth_token' => 'test-token',
            'user' => ['id' => 100 + $role, 'type' => 'employee', 'name' => 'Test Employee'],
            'user_preferences' => SettingsController::DEFAULT_PREFERENCES,
        ]);
    }
}
