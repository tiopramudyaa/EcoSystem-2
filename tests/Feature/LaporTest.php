<?php

namespace Tests\Feature;

use App\Http\Controllers\SettingsController;
use App\Models\WebReport;
use App\Services\Approval\ApprovalEngine;
use App\Services\Overtime\OvertimeService;
use App\Services\WebReport\WebReportIntake;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class LaporTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::getDefaultConnection());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        // Older SQLite builds have no CONCAT_WS (MySQL does); register it so the report queries run in tests.
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT_WS', fn ($separator, ...$parts) => implode($separator, array_filter($parts, fn ($part) => $part !== null)));
        Storage::fake('local');
        $this->mock(ApprovalEngine::class)->shouldReceive('isApproverAnywhere')->andReturnFalse();
        $this->mock(OvertimeService::class)->shouldReceive('isDesignatedApprover')->andReturnFalse();

        foreach ([
            'employee (employee_id INTEGER PRIMARY KEY, eci TEXT, is_active INTEGER)',
            'employee_basic_data (employee_id INTEGER, first_name TEXT, last_name TEXT, nick_name TEXT, position TEXT, employee_group TEXT, employee_type TEXT)',
            'employee_hr_profile (employee_id INTEGER, signature_path TEXT)',
            'employee_role (id INTEGER PRIMARY KEY, name TEXT)',
            'employee_role_assignment (employee_id INTEGER, role_id INTEGER)',
            'delivery_project_employee (delivery_projects_id INTEGER, employee_id INTEGER, role TEXT, start_date TEXT, end_date TEXT)',
            'delivery_projects (id INTEGER PRIMARY KEY, project_manager_id INTEGER)',
            'menu (id INTEGER PRIMARY KEY, parent_id INTEGER, name TEXT, slug TEXT UNIQUE, type TEXT, route_name TEXT, icon TEXT, order_seq INTEGER, is_active INTEGER, created_at TEXT, updated_at TEXT)',
            'role_menu (role_id INTEGER, menu_id INTEGER, can_view INTEGER, can_create INTEGER, can_edit INTEGER, can_delete INTEGER, created_at TEXT, updated_at TEXT)',
            'app_configs (id INTEGER PRIMARY KEY, key TEXT, value TEXT)',
            'user_menu_favorites (id INTEGER PRIMARY KEY, employee_id INTEGER, menu_path TEXT, sort_order INTEGER)',
        ] as $definition) {
            DB::statement('CREATE TABLE '.$definition);
        }

        DB::statement("INSERT INTO menu (id,name,slug,is_active) VALUES (1,'Control Center','control-center',1)");
        DB::statement("INSERT INTO employee_role VALUES (1,'EC Administrator'),(2,'Report handler')");
        DB::statement("INSERT INTO employee VALUES (1,'EC001',1),(2,'EC002',1)");
        DB::statement('INSERT INTO employee_role_assignment VALUES (1,1),(2,2)');
        DB::statement("INSERT INTO employee_basic_data VALUES (1,'Example','Administrator',NULL,'System Owner',NULL,NULL)");

        (require database_path('migrations/2026_11_02_000001_create_compliance_and_web_report.php'))->up();
        (require database_path('migrations/2026_11_29_100010_add_lapor_to_web_reports.php'))->up();
        $menu = DB::table('menu')->where('slug', config('web-report.slug'))->value('id');
        DB::table('role_menu')->where('menu_id', $menu)->where('role_id', 1)->update(['can_edit' => true]);
        DB::table('role_menu')->insert(['menu_id' => $menu, 'role_id' => 2, 'can_view' => true, 'can_edit' => true, 'can_create' => true]);
    }

    public function test_public_form_accepts_anonymous_and_named_reports_and_rejects_a_reused_challenge(): void
    {
        $this->get('/lapor')->assertOk()->assertSee('lang="en"', false)->assertSee('/lapor-assets/Company_LOGO.png');
        $this->get('/lapor?lang=id')->assertOk()->assertSee('lang="id"', false);
        $challenge = $this->challenge();
        $data = ['nama_terlapor' => 'Pihak Terlapor', 'kronologi' => 'Keterangan uji', 'bukti' => UploadedFile::fake()->createWithContent('evidence.pdf', '%PDF fixture')];
        $this->post('/lapor', $challenge + $data)->assertRedirect('/lapor');
        $this->get('/lapor')->assertOk()->assertSee(config('lapor.id.msg_success'));
        $report = WebReport::sole();
        $this->assertNull($report->reporter_name);
        $this->assertSame(WebReport::LAPOR_PUBLIC, $report->lapor_origin);
        $this->assertSame('Pihak Terlapor', $report->reported_name);
        $this->assertNotSame('Pihak Terlapor', DB::table('web_reports')->where('id', $report->id)->value('reported_name'));
        Storage::disk('local')->assertExists($report->evidence_path);

        $this->post('/lapor', $challenge + $data)->assertUnprocessable()->assertSee(config('lapor.id.msg_captcha'));
        $this->assertDatabaseCount('web_reports', 1);

        $this->post('/lapor', $this->challenge() + ['nama_pelapor' => 'Test Reporter', 'kontak' => 'contact@example.test'] + $data)
            ->assertRedirect('/lapor');
        $this->assertSame('Test Reporter', WebReport::latest('id')->firstOrFail()->reporter_name);
    }

    public function test_wrong_captcha_size_and_database_failure_do_not_leave_a_report_or_attachment(): void
    {
        $this->get('/lapor')->assertOk();
        $data = ['nama_terlapor' => 'Example Subject', 'kronologi' => 'Example chronology'];
        $this->post('/lapor', ['captcha' => '0000'] + $this->challenge() + $data)
            ->assertUnprocessable()->assertSee(config('lapor.en.msg_captcha'));

        $oversize = UploadedFile::fake()->create('big.pdf', 15361);
        $this->post('/lapor', $this->challenge() + $data + ['bukti' => $oversize])
            ->assertUnprocessable()->assertSee(config('lapor.en.msg_filesize'));

        Schema::drop('web_report_events');
        $attachment = UploadedFile::fake()->createWithContent('evidence.pdf', '%PDF fixture');
        $this->post('/lapor', $this->challenge() + $data + ['bukti' => $attachment])
            ->assertServiceUnavailable()->assertSee(config('lapor.en.msg_error'));
        $this->assertDatabaseCount('web_reports', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_only_ec_administrator_can_see_lapor_and_legacy_tracking_still_works(): void
    {
        $intake = app(WebReportIntake::class);
        $normal = $intake->create(['reported_name' => 'Standard Subject', 'chronology' => 'Regular report'], null, 'en');
        $lapor = $intake->create(
            ['reporter_name' => 'Restricted Reporter', 'reporter_contact' => 'private@example.test', 'reported_name' => 'Restricted Subject', 'chronology' => 'Restricted chronology'],
            UploadedFile::fake()->createWithContent('private.pdf', '%PDF fixture'),
            'id',
            laporOrigin: WebReport::LAPOR_PUBLIC,
        );

        $this->get('/admin/web-reports/'.$lapor->id.'/evidence')->assertRedirectContains(route('login'));
        $this->post('/web-report/status', ['tracking_code' => $normal->tracking_code])->assertOk()->assertViewHas('report', fn ($report) => $report->id === $normal->id);
        $this->post('/web-report/status', ['tracking_code' => $lapor->tracking_code])->assertRedirect()->assertSessionHasErrors('tracking_code');

        $this->signIn(2);
        $this->get('/admin/web-reports')->assertOk()->assertViewHas('total', 1)->assertDontSee('Restricted Subject');
        $this->get('/admin/web-reports/'.$normal->id)->assertOk()->assertSee('Standard Subject');
        $this->get('/admin/web-reports/'.$lapor->id)->assertNotFound();
        $this->get('/admin/web-reports/'.$lapor->id.'/evidence')->assertNotFound();
        $this->get('/admin/web-reports/'.$lapor->id.'/print')->assertForbidden();
        $this->get('/admin/web-reports/print')->assertForbidden();
        $this->post('/admin/web-reports/'.$lapor->id.'/update', ['status' => 'closed'])->assertNotFound();
        $this->get('/admin/web-reports/create')->assertForbidden();

        $this->signIn(1);
        $this->get('/admin/web-reports?per_page=50')->assertOk()->assertViewHas('total', 2)
            ->assertViewHas('reports', fn ($reports) => $reports->perPage() === 50)->assertSee('Restricted Subject');
        $this->get('/admin/web-reports/'.$lapor->id)->assertOk()->assertSee('Restricted Reporter');
        $this->get('/admin/web-reports/'.$lapor->id.'/evidence')->assertOk()
            ->assertHeader('Content-Type', 'application/octet-stream')->assertDownload('private.pdf');
        $this->get('/admin/web-reports/'.$lapor->id.'/print')->assertOk()
            ->assertSee('Restricted chronology')->assertSee('Example Administrator')->assertSee('System Owner');
        $this->post('/admin/web-reports/search-people', ['people_query' => 'private@example.test', 'people_in' => 'reporter'])
            ->assertRedirect('/admin/web-reports?people=reporter');
        $this->get('/admin/web-reports?people=reporter')->assertOk()->assertViewHas('reports', fn ($reports) => $reports->total() === 1)
            ->assertSee('Restricted Subject')->assertDontSee('Standard Subject');
        $this->get('/admin/web-reports/print?people=reporter')->assertOk()->assertSee('Restricted Subject')->assertDontSee('Standard Subject');
        $this->post('/admin/web-reports/'.$lapor->id.'/update', ['status' => 'closed', 'internal_note' => 'Example closure'])->assertRedirect();
        $this->assertSame('closed', $lapor->refresh()->status);
        $this->assertSame('Example closure', $lapor->internal_note);
        $this->assertDatabaseHas('web_report_events', ['report_id' => $lapor->id, 'actor_id' => 1, 'action' => 'exported']);

        $this->get('/admin/web-reports/create')->assertOk()->assertSee('Add Report');
        $this->post('/admin/web-reports/create', ['reporter_name' => 'Manual reporter', 'reported_name' => 'Manual subject', 'chronology' => 'Manual chronology'])
            ->assertRedirect();
        $manual = WebReport::where('lapor_origin', WebReport::LAPOR_MANUAL)->sole();
        $this->assertSame('Manual subject', $manual->reported_name);
        $this->assertDatabaseHas('web_report_events', ['report_id' => $manual->id, 'actor_id' => 1, 'action' => 'submitted']);
    }

    private function challenge(): array
    {
        $challenge = session('lapor_captcha');

        return ['captcha' => $challenge['answer'], 'captcha_token' => $challenge['token']];
    }

    public function test_the_list_sorts_by_every_column_and_searches_the_name_columns(): void
    {
        $intake = app(WebReportIntake::class);
        $a = $intake->create(['reporter_name' => 'Charlie Reporter', 'reporter_contact' => 'charlie@example.test', 'reported_name' => 'Zeta Subject', 'chronology' => 'one'], null, 'en');
        $b = $intake->create(['reported_name' => 'Alpha Subject', 'chronology' => 'two'], null, 'en');
        $c = $intake->create(['reporter_name' => 'Bella Reporter', 'reported_name' => 'Mid Subject', 'chronology' => 'three'], null, 'en');
        DB::table('web_reports')->where('id', $a->id)->update(['status' => 'closed', 'created_at' => now()->subDays(3)]);
        DB::table('web_reports')->where('id', $b->id)->update(['status' => 'new', 'created_at' => now()->subDays(2)]);
        DB::table('web_reports')->where('id', $c->id)->update(['status' => 'investigating', 'created_at' => now()->subDay()]);
        $this->signIn(1);

        $codes = fn (string $query) => $this->get('/admin/web-reports?'.$query)->assertOk()->viewData('reports')->pluck('tracking_code')->all();

        // Default: open reports first, newest first, closed ones last.
        $this->assertSame([$c->tracking_code, $b->tracking_code, $a->tracking_code], $codes(''));
        // Reporter name (encrypted, sorted in memory): A to Z with the anonymous one last, and Z to A with it still last.
        $this->assertSame([$c->tracking_code, $a->tracking_code, $b->tracking_code], $codes('sort=reporter&dir=asc'));
        $this->assertSame([$a->tracking_code, $c->tracking_code, $b->tracking_code], $codes('sort=reporter&dir=desc'));
        $this->assertSame([$b->tracking_code, $c->tracking_code, $a->tracking_code], $codes('sort=reported&dir=asc'));
        $this->assertSame([$a->tracking_code, $b->tracking_code, $c->tracking_code], $codes('sort=received&dir=asc'));
        $this->assertSame([$b->tracking_code, $c->tracking_code, $a->tracking_code], $codes('sort=status&dir=asc'));
        $this->assertSame([$a->tracking_code, $c->tracking_code, $b->tracking_code], $codes('sort=status&dir=desc'));
        // Not a sortable column: ignored, the default order stays.
        $this->assertSame([$c->tracking_code, $b->tracking_code, $a->tracking_code], $codes('sort=chronology&dir=asc'));

        // Searching a name column keeps the term out of the address bar and honours the sort.
        $this->post('/admin/web-reports/search-people?sort=reported&dir=desc', ['people_query' => 'reporter', 'people_in' => 'reporter'])
            ->assertRedirect('/admin/web-reports?sort=reported&dir=desc&people=reporter');
        $this->assertSame([$a->tracking_code, $c->tracking_code], $codes('sort=reported&dir=desc&people=reporter'));
        $this->post('/admin/web-reports/search-people', ['people_query' => 'alpha', 'people_in' => 'reported']);
        $this->assertSame([$b->tracking_code], $codes('people=reported'));
        // The reporter column also finds a contact; the reported column does not.
        $this->post('/admin/web-reports/search-people', ['people_query' => 'charlie@example', 'people_in' => 'reporter']);
        $this->assertSame([$a->tracking_code], $codes('people=reporter'));
        $this->assertSame([], $codes('people=reported'));
        $this->post('/admin/web-reports/search-people', ['people_query' => '', 'people_in' => 'reporter'])->assertRedirect('/admin/web-reports');
    }

    public function test_my_reports_can_be_searched_filtered_and_sorted(): void
    {
        \Illuminate\Support\Facades\Cache::flush();
        DB::table('compliance_report_statuses')->insert([
            ['key' => 'new', 'label' => 'New', 'tone' => 'red', 'is_final' => 0, 'sort_order' => 1],
            ['key' => 'closed', 'label' => 'Closed', 'tone' => 'green', 'is_final' => 1, 'sort_order' => 2],
        ]);
        $intake = app(WebReportIntake::class);
        $make = fn (string $subject, string $status, int $daysAgo, ?int $employee = 1) => tap(
            $intake->create(['reported_name' => $subject, 'chronology' => 'story'], null, 'en', $employee, WebReport::CHANNEL_COMPLIANCE),
            fn ($r) => DB::table('web_reports')->where('id', $r->id)->update(['status' => $status, 'created_at' => now()->subDays($daysAgo)]),
        );
        $old = $make('Vendor gift', 'closed', 5);
        $mid = $make('Shared login', 'new', 3);
        $new = $make('Timesheet padding', 'new', 1);
        $other = $make('Someone else report', 'new', 1, 2);
        $this->signIn(1);

        $codes = fn (string $query) => $this->get('/compliance/report?'.$query)->assertOk()->viewData('mine')->pluck('tracking_code')->all();

        // Only my own reports, newest first.
        $this->assertSame([$new->tracking_code, $mid->tracking_code, $old->tracking_code], $codes(''));
        $this->assertSame([$old->tracking_code, $mid->tracking_code, $new->tracking_code], $codes('sort=oldest'));
        // By status in the order the administrators set: New before Closed, newest first within one status.
        $this->assertSame([$new->tracking_code, $mid->tracking_code, $old->tracking_code], $codes('sort=status'));
        $this->assertSame([$old->tracking_code], $codes('status=closed'));
        // The subject is encrypted, so it is matched in memory; the code works too; case does not matter.
        $this->assertSame([$mid->tracking_code], $codes('q=SHARED'));
        $this->assertSame([$new->tracking_code], $codes('q='.substr($new->tracking_code, 3, 6)));
        $this->assertSame([], $codes('q=someone+else'));
        // Unknown values are ignored, not an error.
        $this->assertSame([$new->tracking_code, $mid->tracking_code, $old->tracking_code], $codes('status=bogus&sort=bogus'));
        $this->get('/compliance/report?q=nothing+matches')->assertOk()->assertSee('No report matches these filters.');
    }

    private function signIn(int $id): void
    {
        $this->withSession([
            'auth_token' => 'test-token',
            'user' => ['id' => $id, 'type' => 'employee', 'name' => 'Test User'],
            'user_preferences' => SettingsController::DEFAULT_PREFERENCES,
        ]);
    }
}
