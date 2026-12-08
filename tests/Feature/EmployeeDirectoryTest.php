<?php

namespace Tests\Feature;

use App\Exports\EmployeeExport;
use App\Http\Controllers\SettingsController;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

class EmployeeDirectoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::getDefaultConnection());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::connection()->getPdo()->sqliteCreateFunction('concat', fn (...$parts) => implode('', $parts));

        foreach ([
            'app_configs (id INTEGER PRIMARY KEY, key TEXT, value TEXT)',
            'user_menu_favorites (id INTEGER PRIMARY KEY, employee_id INTEGER, menu_path TEXT, sort_order INTEGER)',
            'employee (employee_id INTEGER PRIMARY KEY, eci TEXT, is_active INTEGER, directory_excluded INTEGER DEFAULT 0)',
            'employee_basic_data (employee_id INTEGER PRIMARY KEY, title TEXT, first_name TEXT, last_name TEXT, nick_name TEXT, search_term_1 TEXT, search_term_2 TEXT, gender TEXT, birth_date TEXT, position TEXT, basic_data_id TEXT, religion TEXT, marital_status TEXT, birth_place TEXT, personnel_area TEXT, personnel_subarea TEXT, direct_supervision TEXT, manager TEXT, authorization_group TEXT, created_by TEXT, created_on TEXT, last_changed_by TEXT, last_changed_on TEXT, education_level TEXT, current_assignment TEXT, updated_at TEXT, employee_group TEXT, employee_subgroup TEXT, division TEXT, department TEXT, home_base TEXT, since_date TEXT, employee_type TEXT, block INTEGER, deletion_flag INTEGER)',
            'employee_role (id INTEGER PRIMARY KEY, name TEXT)',
            'employee_role_assignment (employee_id INTEGER, role_id INTEGER)',
            'delivery_project_employee (delivery_projects_id INTEGER, employee_id INTEGER, role TEXT, start_date TEXT, end_date TEXT)',
            'delivery_projects (id INTEGER PRIMARY KEY, project_manager_id INTEGER)',
            'employee_qualification (employee_id INTEGER, module_id INTEGER)',
            'modules (id INTEGER PRIMARY KEY, name TEXT)',
        ] as $definition) {
            DB::statement('CREATE TABLE '.$definition);
        }

        foreach ([
            [1, 'Ada', true, 'Internal', false, 'INTERNAL'],
            [2, 'Bima', true, 'Internal', true, 'INTERNAL'],
            [3, 'Citra', false, 'Internal', false, 'INTERNSHIP'],
            [4, 'Dian', false, 'Internal', false, 'INTERNAL'],
            [5, 'Eka', true, 'Internal', false, 'INTERNAL'],
            [6, 'Fara', false, 'External', false, 'EXTERNAL'],
            [7, 'Gita', false, 'Internal', false, 'INTERNAL'],
            [8, 'Hana', false, 'Internal', false, 'INTERNAL'],
        ] as [$id, $name, $active, $type, $blocked, $group]) {
            DB::table('employee')->insert(['employee_id' => $id, 'eci' => "ECI-$id", 'is_active' => $active]);
            DB::table('employee_basic_data')->insert([
                'employee_id' => $id, 'first_name' => $name, 'department' => $id === 8 ? 'Operations' : 'Finance',
                'employee_type' => $type, 'block' => $blocked, 'deletion_flag' => false, 'employee_group' => $group,
            ]);
        }
    }

    public function test_directory_classifies_and_paginates_employees(): void
    {
        $this->addOffboardings();
        $this->signIn();

        $this->getJson('/api/employees/directory')->assertOk()
            ->assertJsonPath('data.*.id', [1, 2, 4, 5, 7])
            ->assertJsonPath('data.1.status', 'blocked')
            ->assertJsonPath('data.2.status', 'inactive');
        $this->getJson('/api/employees/directory?employment=past')->assertOk()
            ->assertJsonPath('data.*.id', [3, 8])
            ->assertJsonPath('data.*.exit_effective_date', ['2026-11-03', '2026-11-08']);
        $this->getJson('/api/employees/directory?employment=all&per_page=3&page=2')->assertOk()
            ->assertJsonPath('data.*.id', [4, 5, 7])
            ->assertJsonPath('pagination.total', 7)
            ->assertJsonPath('pagination.current_page', 2);
        $this->getJson('/api/employees?employment=past')->assertOk()
            ->assertJsonPath('pagination.total', 7)
            ->assertJsonMissingPath('data.2.exit_effective_date')
            ->assertJsonPath('data.2.status', 'active');
    }

    public function test_scoped_export_matches_list_and_legacy_export_keeps_its_columns(): void
    {
        $this->addOffboardings();
        $this->signIn();
        DB::table('employee_basic_data')->where('employee_id', 3)->update([
            'position' => 'Lead, Projects', 'department' => 'Finance, HR & General',
        ]);
        $filters = 'employment=past&employee=Citra&status=inactive&'.http_build_query([
            'position' => ['Lead, Projects'], 'department' => ['Finance, HR & General'],
        ]);

        $this->getJson('/api/employees/directory?'.$filters)->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('data.0.eci', 'ECI-3');
        $response = $this->get('/master/employee/export?'.$filters)->assertOk()->assertDownload();
        $file = $response->baseResponse->getFile()->getPathname();
        try {
            $sheet = IOFactory::load($file)->getActiveSheet();
            $this->assertSame('Effective Exit Date', $sheet->getCell('Z1')->getValue());
            $this->assertSame(['ECI-3', 'Citra'], $sheet->rangeToArray('A2:B2')[0]);
            $this->assertSame(['Inactive', 'Former', '2026-11-03'], $sheet->rangeToArray('X2:Z2')[0]);
            $this->assertSame(2, $sheet->getHighestDataRow());
        } finally {
            unlink($file);
        }

        Excel::fake();
        $filename = 'EMPLOYEE MANAGEMENT '.now()->timezone('Asia/Jakarta')->format('dmY').'.xlsx';
        $this->get('/master/employee/export')->assertOk();

        Excel::assertDownloaded($filename, function (EmployeeExport $export) {
            return count($export->headings()) === 24 && $export->collection()->count() === 7;
        });
    }

    public function test_master_employee_page_shows_summary_for_selected_employment_scope(): void
    {
        $this->addOffboardings();
        $this->signIn();
        $this->mock(\App\Services\Approval\ApprovalEngine::class)
            ->shouldReceive('isApproverAnywhere')->andReturnFalse();
        $this->mock(\App\Services\Overtime\OvertimeService::class)
            ->shouldReceive('isDesignatedApprover')->andReturnFalse();

        $this->get('/master/employee')->assertOk()
            ->assertViewHas('employment', 'current')
            ->assertViewHas('summary', ['total' => 5, 'active' => 2, 'blocked' => 1, 'internship' => 0, 'locked' => 0]);
        $this->get('/master/employee?employment=past')->assertOk()
            ->assertViewHas('employment', 'past')
            ->assertViewHas('summary', ['total' => 2, 'active' => 0, 'blocked' => 0, 'internship' => 1, 'locked' => 0])
            ->assertSee('Effective Exit Date');
    }

    public function test_directory_requires_master_employee_permission(): void
    {
        $this->getJson('/api/employees/directory')->assertUnauthorized();
        $this->signIn([]);
        $this->getJson('/api/employees/directory?employment=past')->assertForbidden();
        $this->getJson('/api/employees')->assertOk();
    }

    #[RunInSeparateProcess]
    public function test_installation_without_offboarding_can_open_directory(): void
    {
        $this->signIn();
        $this->getJson('/api/employees/directory?employment=past')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/employees/directory?employment=all')->assertOk()
            ->assertJsonPath('pagination.total', 7)
            ->assertJsonPath('data.0.exit_effective_date', null);
    }

    #[RunInSeparateProcess]
    public function test_imported_employee_data_can_be_edited_and_directory_includes_local_employees(): void
    {
        DB::statement('CREATE TABLE orangehrm_sync_state (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE orangehrm_employees (emp_number INTEGER PRIMARY KEY, employee_id INTEGER, present INTEGER, termination_id INTEGER, effective_date TEXT, reason_code TEXT)');
        DB::table('orangehrm_sync_state')->insert(['id' => 1]);
        DB::table('employee')->whereIn('employee_id', [2, 4, 5, 8])->update(['directory_excluded' => true]);
        DB::table('employee')->where('employee_id', 7)->update(['is_active' => true]);
        DB::table('orangehrm_employees')->insert([
            ['emp_number' => 101, 'employee_id' => 1, 'present' => 1, 'termination_id' => null, 'effective_date' => null, 'reason_code' => null],
            ['emp_number' => 103, 'employee_id' => 3, 'present' => 1, 'termination_id' => 9, 'effective_date' => '2026-11-03', 'reason_code' => 'Resigned'],
            ['emp_number' => 105, 'employee_id' => 5, 'present' => 0, 'termination_id' => null, 'effective_date' => null, 'reason_code' => null],
        ]);
        DB::statement('CREATE TABLE menu (id INTEGER PRIMARY KEY, slug TEXT, is_active INTEGER)');
        DB::statement('CREATE TABLE role_menu (menu_id INTEGER, role_id INTEGER, can_view INTEGER,
            can_create INTEGER, can_edit INTEGER, can_delete INTEGER)');
        DB::statement('CREATE TABLE employee_address (address_id INTEGER PRIMARY KEY, employee_id INTEGER,
            address_type TEXT, country TEXT, region TEXT, city TEXT, district TEXT, rural_urban_village TEXT,
            street TEXT, house_number TEXT, postal_code TEXT, language TEXT, cell_phone TEXT, telephone TEXT,
            telephone_extension TEXT, fax TEXT, email_personal TEXT, email_work TEXT, website TEXT,
            is_primary INTEGER, valid_from TEXT, valid_to TEXT)');
        $this->mock(\App\Services\Approval\ApprovalEngine::class)
            ->shouldReceive('isApproverAnywhere')->andReturnFalse();
        $this->mock(\App\Services\Overtime\OvertimeService::class)
            ->shouldReceive('isDesignatedApprover')->andReturnFalse();
        $this->signIn(['master.employee', 'employee.section.basic_data.view', 'employee.section.basic_data.update', 'general.offboarding.list']);
        Cache::put('perm_matrix_1', [
            'employee.section.basic_data.view' => ['view' => true],
            'general.offboarding.list' => ['view' => true],
        ]);

        $this->get('/master/employee/1')->assertOk()->assertSee(route('master.employee.orangehrm', 1));
        DB::table('employee_basic_data')->where('employee_id', 7)->update([
            'position' => 'Lead, Projects', 'department' => 'Finance, HR & General',
        ]);
        DB::table('employee_basic_data')->where('employee_id', 3)->update(['marital_status' => 'Other']);
        $this->get('/master/employee/3?employment=past')->assertOk()
            ->assertSee(route('master.employee.orangehrm', 3))
            ->assertSee('<select id="position" data-no-enhance', false)
            ->assertSee('<select id="department" data-no-enhance', false)
            ->assertSee('<option value="Lead, Projects">', false)
            ->assertSee('<option value="Finance, HR &amp; General">', false);

        $this->postJson('/api/employees/3/basic-data', [
            'first_name' => 'Citra', 'nick_name' => 'Citra', 'position' => 'Project Lead', 'department' => 'Operations',
            'marital_status' => 'Other',
        ])->assertOk();
        $this->assertDatabaseHas('employee_basic_data', ['employee_id' => 3, 'position' => 'Project Lead', 'department' => 'Operations']);

        $this->getJson('/api/employees/directory')->assertOk()->assertJsonPath('data.*.id', [1, 7]);
        $this->getJson('/api/employees/directory?employment=past')->assertOk()
            ->assertJsonPath('data.*.id', [3])->assertJsonPath('data.0.exit_effective_date', '2026-11-03')
            ->assertJsonPath('data.0.exit_reason', 'Resigned');
        $this->getJson('/api/employees?employment=all')->assertOk()->assertJsonPath('data.*.id', [1, 3, 7]);
        $this->signIn([]);
        $this->getJson('/api/employees?employment=past')->assertForbidden();
        $this->getJson('/api/employees')->assertOk()->assertJsonPath('data.*.id', [1, 7]);

        $this->artisan('hrm:sync-employees', ['--apply' => true])
            ->expectsOutput('The initial OrangeHRM import is complete. Manage employee records in HCM.')
            ->assertFailed();

        $this->addOffboardings();
        DB::table('employee')->where('employee_id', 7)->update(['is_active' => false]);
        DB::table('offboardings')->insert(['id' => 10, 'employee_id' => 7, 'employee_type' => 'Internal',
            'status' => 'completed', 'effective_date' => '2026-11-20']);
        $this->signIn(['master.employee']);
        $this->getJson('/api/employees/directory?employment=past')->assertOk()
            ->assertJsonPath('data.*.id', [3, 7])
            ->assertJsonPath('data.1.exit_effective_date', '2026-11-20');

        DB::table('orangehrm_employees')->where('employee_id', 1)->update(['termination_id' => 12]);
        DB::table('employee')->where('employee_id', 1)->update(['is_active' => false]);
        $this->getJson('/api/employees/directory')->assertUnauthorized();
    }

    public function test_orangehrm_identity_preserves_source_link_and_requires_approval_for_candidates(): void
    {
        DB::statement('CREATE TABLE auth_users (employee_id INTEGER, email TEXT)');
        DB::table('auth_users')->insert(['employee_id' => 4, 'email' => 'dian@example.test']);
        $source = [
            100 => [
                'employee_id' => 'UPDATED-ECI', 'emp_firstname' => 'Ada', 'emp_middle_name' => '',
                'emp_lastname' => '', 'emp_work_email' => '',
            ],
            200 => [
                'employee_id' => 'NEW-ECI', 'emp_firstname' => 'Dian', 'emp_middle_name' => '',
                'emp_lastname' => '', 'emp_work_email' => 'dian@example.test',
            ],
        ];
        $links = collect([100 => (object) ['employee_id' => 1]]);
        $identity = app(\App\Services\OrangeHrm\OrangeHrmIdentity::class);

        [$matches, $issues] = $identity->plan($source, $links, []);
        $this->assertSame([100 => 1, 200 => null], $matches);
        $this->assertSame([200], array_keys($issues));
        $this->assertSame(4, $issues[200]['candidates'][0]['employee_id']);

        [$matches, $issues] = $identity->plan($source, $links, [200 => 4]);
        $this->assertSame([100 => 1, 200 => 4], $matches);
        $this->assertSame([], $issues);
    }

    #[RunInSeparateProcess]
    public function test_protected_profile_photo_route_serves_orangehrm_images(): void
    {
        DB::statement('CREATE TABLE employee_hr_profile (id INTEGER PRIMARY KEY, employee_id INTEGER UNIQUE, photo_path TEXT, signature_path TEXT, locked_at TEXT, updated_by INTEGER, updated_at TEXT)');
        $storage = Storage::fake('local');
        $photo = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+X2uoAAAAASUVORK5CYII=');
        $path = 'orangehrm/files/'.hash('sha256', $photo);
        $storage->put($path, $photo);
        DB::table('employee_hr_profile')->insert(['employee_id' => 2, 'photo_path' => $path, 'signature_path' => $path]);

        $this->signIn(['master.employee']);
        $this->getJson('/api/employees/2/hr-profile/photo')->assertForbidden();
        $this->getJson('/api/employees/directory')->assertOk()->assertJsonMissingPath('data.1.photo_url');

        $this->signIn(['master.employee', 'employee.section.hr_profile.view']);
        $this->getJson('/api/employees/directory')->assertOk()
            ->assertJsonPath('data.1.id', 2)
            ->assertJsonPath('data.1.photo_url', '/api/employees/2/hr-profile/photo')
            ->assertJsonMissingPath('data.0.photo_url');
        $this->getJson('/api/employees')->assertOk()->assertJsonMissingPath('data.1.photo_url');
        $this->get('/api/employees/2/hr-profile/photo')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->getJson('/api/employees/2/hr-profile/signature')->assertNotFound();

        $storage->put($path, '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        $this->getJson('/api/employees/2/hr-profile/photo')->assertNotFound();

        DB::statement('CREATE TABLE employee_history (history_id INTEGER PRIMARY KEY, employee_id INTEGER, action TEXT,
            description TEXT, performed_by INTEGER, performed_at TEXT, created_at TEXT, updated_at TEXT)');
        $this->signIn(['master.employee', 'employee.section.hr_profile.update']);
        $this->postJson('/api/employees/2/hr-profile/photo/delete', [], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $this->assertDatabaseHas('employee_hr_profile', ['employee_id' => 2, 'photo_path' => null]);
        $storage->assertExists($path);
    }

    private function addOffboardings(): void
    {
        DB::statement('CREATE TABLE offboardings (id INTEGER PRIMARY KEY, employee_id INTEGER, employee_type TEXT, status TEXT, effective_date TEXT, offboarding_type TEXT, reason_code TEXT)');
        foreach ([
            [3, 'Internal', 'completed', '2026-10-03'],
            [3, 'Internal', 'completed', '2026-11-03'],
            [4, 'Internal', 'completed', '2026-10-04'],
            [4, 'Internal', 'in_progress', '2026-11-04'],
            [5, 'Internal', 'completed', '2026-11-05'],
            [6, 'External', 'completed', '2026-11-06'],
            [7, 'Internal', 'cancelled', '2026-11-07'],
            [8, 'Internal', 'completed', '2026-11-08'],
            [8, 'Internal', 'cancelled', '2026-11-28'],
        ] as [$id, $type, $status, $date]) {
            DB::table('offboardings')->insert([
                'employee_id' => $id, 'employee_type' => $type, 'status' => $status, 'effective_date' => $date,
            ]);
        }
    }

    private function signIn(array $permissions = ['master.employee']): void
    {
        Cache::put('perm_slugs_1', $permissions);
        Cache::put('perm_matrix_1', []);
        $this->withSession([
            'auth_token' => 'test-session',
            'user' => ['id' => 1, 'type' => 'employee', 'name' => 'Test Employee'],
            'user_preferences' => SettingsController::DEFAULT_PREFERENCES,
        ]);
    }
}
