<?php

namespace Tests\Feature\Letters;

use App\Models\Letters\Letter;
use App\Models\Letters\LetterSetting;
use App\Services\External\ExternalDocumentService;
use App\Support\External\ExternalRules;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DocumentPortalTest extends TestCase
{
    private const ASSIGNMENT = '/general/external/assignment-letters';
    private const EXTERNAL = '/general/external/reference-letters';
    private const INTERNAL = '/general/letters/reference-letter';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        LetterSetting::forgetCache();

        foreach ([
            'employee (employee_id INTEGER PRIMARY KEY, eci TEXT, is_active INTEGER)',
            'employee_basic_data (basic_data_id INTEGER PRIMARY KEY, employee_id INTEGER, employee_type TEXT, first_name TEXT, last_name TEXT, nick_name TEXT, position TEXT, department TEXT, since_date TEXT, deletion_flag INTEGER)',
            'employee_engagement (employee_id INTEGER PRIMARY KEY, engagement_scheme TEXT, vendor_partner TEXT, client_company TEXT, assignment_role TEXT, managed_by TEXT, start_date TEXT, end_date TEXT)',
            'employee_address (address_id INTEGER PRIMARY KEY, employee_id INTEGER, email_work TEXT, email_personal TEXT, cell_phone TEXT, telephone TEXT, is_primary INTEGER)',
            'auth_users (id INTEGER PRIMARY KEY, employee_id INTEGER, email TEXT)',
            'menu (id INTEGER PRIMARY KEY, parent_id INTEGER, slug TEXT UNIQUE, name TEXT, type TEXT, is_active INTEGER, order_seq INTEGER, route_name TEXT, icon TEXT, created_at TEXT, updated_at TEXT)',
            'employee_role (id INTEGER PRIMARY KEY, name TEXT)',
            'employee_role_assignment (employee_id INTEGER, role_id INTEGER)',
            'delivery_project_employee (delivery_projects_id INTEGER, employee_id INTEGER, role TEXT, start_date TEXT, end_date TEXT)',
            'delivery_projects (id INTEGER PRIMARY KEY, project_manager_id INTEGER)',
            'role_menu (role_id INTEGER, menu_id INTEGER, can_view INTEGER, can_create INTEGER, can_edit INTEGER, can_delete INTEGER, created_at TEXT, updated_at TEXT, PRIMARY KEY(role_id, menu_id))',
            'recruitment_offers (id INTEGER PRIMARY KEY, letter_number TEXT)',
            'letter_settings (id INTEGER PRIMARY KEY, company_name TEXT, signing_city TEXT)',
            'letter_type_settings (id INTEGER PRIMARY KEY, letter_type TEXT, language TEXT, letter_code_id INTEGER)',
            'letterheads (id INTEGER PRIMARY KEY, letter_types TEXT)',
            'letter_template_defs (id INTEGER PRIMARY KEY, template_key TEXT)',
            'letters (id INTEGER PRIMARY KEY, direction TEXT, source TEXT, template_key TEXT, employee_id INTEGER, letter_number TEXT, number_sequence INTEGER, number_year INTEGER, letter_code_id INTEGER, letter_date TEXT, language TEXT, signatory_employee_id INTEGER, signatory_name TEXT, signatory_title TEXT, recipient_email TEXT, notes TEXT, subject TEXT, counterparty TEXT, use_letterhead INTEGER, letterhead_id INTEGER, letter_request_id INTEGER, fields TEXT, created_by INTEGER, updated_by INTEGER, status TEXT, created_at TEXT, updated_at TEXT, deleted_at TEXT)',
        ] as $table) {
            DB::statement('CREATE TABLE '.$table);
        }

        DB::table('employee')->insert([
            ['employee_id' => 10, 'eci' => 'I010', 'is_active' => 1],
            ['employee_id' => 11, 'eci' => 'E011', 'is_active' => 1],
            ['employee_id' => 12, 'eci' => 'I012', 'is_active' => 0],
            ['employee_id' => 20, 'eci' => 'HR', 'is_active' => 1],
            ['employee_id' => 21, 'eci' => 'RPMO', 'is_active' => 1],
            ['employee_id' => 22, 'eci' => 'USER', 'is_active' => 1],
        ]);
        DB::statement("INSERT INTO employee_basic_data (employee_id, employee_type, first_name, position, deletion_flag) VALUES
            (10, 'Internal', 'Internal employee', 'Analyst', 0), (11, 'External', 'External consultant', 'Consultant', 0),
            (12, 'Internal', 'Former employee', 'Analyst', 0)");
        DB::statement("INSERT INTO employee_role VALUES (1,'EC Administrator'), (2,'HO HR Administrator'), (3,'Delivery RPMO Head'), (4,'EC User')");
        DB::statement('INSERT INTO employee_role_assignment VALUES (20,2), (21,3), (22,4)');
        DB::statement("INSERT INTO menu (id, parent_id, slug, is_active) VALUES (1,NULL,'general',1), (2,NULL,'rpmo',1),
            (3,1,'general.external',1), (4,3,'general.external.assignment-letters',1), (5,3,'general.external.reference-letters',1),
            (6,1,'general.letters',1)");
        DB::statement('INSERT INTO role_menu (role_id,menu_id,can_view,can_create,can_edit,can_delete) VALUES (3,4,1,0,1,0)');
        DB::statement("INSERT INTO letter_settings (company_name, signing_city) VALUES ('Test Company','Jakarta')");
        (require database_path('migrations/2026_12_01_000003_group_rpmo_documents_and_grant_access.php'))->up();

        $service = \Mockery::mock(ExternalDocumentService::class, [
            app(\App\Services\Letters\LetterService::class), app(\App\Services\Letters\LetterNumberService::class),
        ])->makePartial();
        $service->shouldReceive('signerOptions')->andReturn([
            'options' => collect([['id' => 20, 'name' => 'Test Signer', 'position' => 'Manager']]),
            'restricted' => false, 'default' => null,
        ]);
        $this->instance(ExternalDocumentService::class, $service);
    }

    protected function tearDown(): void
    {
        LetterSetting::forgetCache();
        parent::tearDown();
    }

    public function test_hr_and_rpmo_can_issue_assignments_for_either_audience(): void
    {
        foreach ([20, 21] as $actor) {
            $this->signIn($actor);
            $this->post(self::ASSIGNMENT, $this->letterData(10, "I-{$actor}"))->assertRedirect(self::ASSIGNMENT);
            $this->post(self::ASSIGNMENT, $this->letterData(11, "E-{$actor}"))->assertRedirect(self::ASSIGNMENT);
        }

        $internal = Letter::where('letter_number', 'I-20')->firstOrFail();
        $this->assertSame('assignment_letter', $internal->template_key);
        $this->assertSame('Analyst', $internal->fields['employee']['position']);
        $this->assertSame('assignment', $internal->fields[ExternalRules::PORTAL_FIELD]);
        $this->assertSame('ext_assignment_letter', Letter::where('letter_number', 'E-21')->value('template_key'));

        $this->assertSame(2, (int) DB::table('menu')->where('slug', 'general.external')->value('parent_id'));
        $this->assertSame(1, (int) DB::table('role_menu')->where('role_id', 3)->where('menu_id', 4)->value('can_edit'));
        $this->signIn(22);
        $this->postJson(self::ASSIGNMENT, $this->letterData(10, 'DENIED'))->assertForbidden();
    }

    public function test_reference_routes_enforce_permissions_and_recipient_audience(): void
    {
        $this->signIn(20);
        $this->postJson(self::EXTERNAL, $this->letterData(11, 'DENIED'))->assertForbidden();
        $this->postJson(self::INTERNAL, $this->letterData(11, 'WRONG'))->assertUnprocessable()->assertJsonValidationErrors('employee_id');
        $this->post(self::INTERNAL, $this->letterData(12, 'REF-HR'))->assertRedirect(self::INTERNAL);
        $internal = Letter::where('letter_number', 'REF-HR')->firstOrFail();
        $this->assertSame('employment_reference', $internal->template_key);
        $this->assertSame('2026-12-31', $internal->fields['end_date']);
        $this->get("/general/external/documents/{$internal->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->signIn(21);
        $this->postJson(self::INTERNAL, $this->letterData(10, 'DENIED'))->assertForbidden();
        $this->postJson(self::EXTERNAL, $this->letterData(10, 'WRONG'))->assertUnprocessable()->assertJsonValidationErrors('employee_id');
        $this->post(self::EXTERNAL, $this->letterData(11, 'REF-RPMO'))->assertRedirect(self::EXTERNAL);
        $external = Letter::where('letter_number', 'REF-RPMO')->firstOrFail();
        $this->assertSame('ext_reference_letter', $external->template_key);
        $this->get("/general/external/documents/{$external->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/general/external/documents/{$internal->id}/pdf")->assertForbidden();

        $this->signIn(20);
        $this->get("/general/external/documents/{$external->id}/pdf")->assertForbidden();
    }

    public function test_shared_archive_includes_existing_external_and_new_internal_assignments_only(): void
    {
        foreach ([
            ['ext_assignment_letter', []],
            ['assignment_letter', [ExternalRules::PORTAL_FIELD => 'assignment']],
            ['assignment_letter', []],
            ['employment_reference', [ExternalRules::PORTAL_FIELD => ExternalRules::INTERNAL_REFERENCE]],
        ] as $index => [$template, $fields]) {
            DB::table('letters')->insert([
                'id' => $index + 1, 'direction' => 'outgoing', 'source' => 'template', 'template_key' => $template,
                'fields' => json_encode($fields), 'status' => 'active',
            ]);
        }

        $service = app(ExternalDocumentService::class);
        $this->assertSame(['assignment' => 2, ExternalRules::INTERNAL_REFERENCE => 1], $service->counts(['assignment', ExternalRules::INTERNAL_REFERENCE]));
        $this->assertEqualsCanonicalizing([1, 2], $service->listing('assignment', [], 10)->getCollection()->pluck('id')->all());
    }

    private function signIn(int $actor): void
    {
        $this->withSession(['auth_token' => 'test-token', 'user' => ['id' => $actor, 'type' => 'employee', 'name' => 'Test User']]);
    }

    private function letterData(int $recipient, string $number): array
    {
        return [
            'employee_id' => $recipient, 'letter_number' => $number, 'letter_date' => '2026-12-01',
            'language' => 'id', 'purpose' => 'Project work', 'location' => 'Jakarta',
            'period_from' => '2026-12-01', 'period_to' => '2026-12-31',
            'signatory_employee_id' => 20, 'signatory_title' => 'Manager',
        ];
    }
}
