<?php

namespace Tests\Feature;

use App\Http\Controllers\SettingsController;
use App\Services\Approval\ApprovalEngine;
use App\Services\Compliance\LegacyComplianceImport;
use App\Services\Overtime\OvertimeService;
use App\Support\Compliance\ArticleMedia;
use App\Support\Compliance\HtmlSanitizer;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CompliancePortalTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::getDefaultConnection());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Storage::fake('local');
        $this->mock(ApprovalEngine::class)->shouldReceive('isApproverAnywhere')->andReturnFalse();
        $this->mock(OvertimeService::class)->shouldReceive('isDesignatedApprover')->andReturnFalse();

        foreach ([
            'employee (employee_id INTEGER PRIMARY KEY, is_active INTEGER)',
            'employee_basic_data (employee_id INTEGER, employee_group TEXT, employee_type TEXT)',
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
        DB::statement("INSERT INTO menu (id,name,slug,is_active) VALUES (1,'Legal','legal',1)");
        DB::statement("INSERT INTO employee_role VALUES (1,'EC Administrator'),(2,'Reader')");
        DB::statement('INSERT INTO employee VALUES (1,1),(2,1)');
        DB::statement('INSERT INTO employee_role_assignment VALUES (1,1),(2,2)');
        (require database_path('migrations/2026_11_02_000001_create_compliance_and_web_report.php'))->up();
        (require database_path('migrations/2026_11_29_100007_register_compliance_portal_import.php'))->up();
        DB::table('role_menu')->where('role_id', 1)
            ->where('menu_id', DB::table('menu')->where('slug', 'legal.compliance')->value('id'))
            ->update(['can_create' => true, 'can_edit' => true, 'can_delete' => true]);
        $this->seed(\Database\Seeders\ComplianceDefaultsSeeder::class);
    }

    public function test_import_merges_category_preserves_embeds_and_is_idempotent(): void
    {
        $category = DB::table('compliance_categories')->insertGetId(['slug' => 'ethics', 'name' => 'Native category']);
        $native = DB::table('compliance_articles')->insertGetId(['category_id' => $category, 'title' => 'Native article', 'content' => '<p>Native content</p>']);
        $path = $this->snapshot();
        $service = app(LegacyComplianceImport::class);

        $dry = $service->run($path, false);
        $this->assertSame(1, $dry['entities']['categories']['linked']);
        $this->assertSame(['source' => 2, 'created' => 1, 'linked' => 1, 'skipped' => 0], $dry['entities']['media']);
        $this->assertDatabaseCount('compliance_legacy_imports', 0);
        $this->assertDatabaseCount('compliance_articles', 1);

        $result = $service->run($path, true);
        $this->assertDatabaseCount('compliance_categories', 1);
        $this->assertDatabaseCount('compliance_articles', 3);
        $imported = DB::table('compliance_articles')->where('title', 'Imported article')->first();
        $this->assertSame($category, $imported->category_id);
        $this->assertSame(17, $imported->views);
        $this->assertStringContainsString('docs.google.com/presentation/d/e/example123/pubembed', $imported->content);
        $this->assertStringContainsString('sandbox=', $imported->content);
        $this->assertStringContainsString('/compliance/media/', $imported->content);
        $this->assertDatabaseHas('compliance_articles', ['title' => 'Hidden article', 'is_active' => false]);
        $this->assertDatabaseHas('compliance_alerts', ['title' => 'Imported highlight', 'sort_order' => 4]);
        $this->assertDatabaseHas('compliance_rules', ['title' => 'Imported rule', 'category_id' => $category]);
        $this->assertDatabaseHas('compliance_sessions', ['title' => 'Imported session', 'status' => 'completed']);
        $media = ArticleMedia::name(base64_decode(self::PNG), 'image/png');
        Storage::disk('local')->assertExists(ArticleMedia::DIRECTORY.$media);

        $repeat = $service->run($path, true);
        $this->assertSame(2, $repeat['entities']['articles']['skipped']);
        $this->assertDatabaseCount('compliance_articles', 3);
        $this->assertSame(8, $service->rollback($result['batch']));
        $this->assertDatabaseHas('compliance_articles', ['id' => $native, 'title' => 'Native article']);
        $this->assertDatabaseHas('compliance_categories', ['id' => $category, 'name' => 'Native category']);
        $this->assertDatabaseCount('compliance_legacy_imports', 0);
        Storage::disk('local')->assertMissing(ArticleMedia::DIRECTORY.$media);
    }

    public function test_portal_permissions_media_preview_archive_and_session_action(): void
    {
        app(LegacyComplianceImport::class)->run($this->snapshot(), true);
        $article = DB::table('compliance_articles')->where('title', 'Imported article')->value('id');
        $draft = DB::table('compliance_articles')->where('title', 'Hidden article')->value('id');
        $session = DB::table('compliance_sessions')->where('title', 'Imported session')->value('id');
        DB::table('compliance_sessions')->where('id', $session)->update(['status' => 'upcoming']);
        $media = ArticleMedia::name(base64_decode(self::PNG), 'image/png');
        $this->get('/compliance')->assertRedirectContains(route('login'));
        $this->get('/compliance/media/'.$media)->assertRedirectContains(route('login'));

        $this->signIn(2);
        $this->get('/compliance')->assertOk()->assertSee('Whistleblower Portal');
        $this->get('/compliance/article/'.$article)->assertOk()->assertSee('sandbox=', false);
        $this->get('/compliance/article/'.$draft)->assertNotFound();
        $this->get('/compliance/media/'.$media)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/compliance/search?q=Imported')->assertOk()->assertViewHas('articles', fn ($rows) => $rows->pluck('title')->all() === ['Imported article'])
            ->assertViewHas('rules', fn ($rows) => $rows->pluck('title')->all() === ['Imported rule'])
            ->assertViewHas('sessions', fn ($rows) => $rows->pluck('title')->all() === ['Imported session'])
            ->assertViewHas('alerts', fn ($rows) => $rows->pluck('title')->all() === ['Imported highlight']);
        $this->get('/compliance/search?q=Hidden')->assertOk()->assertDontSee('Hidden article');
        $this->getJson('/legal/compliance/articles/'.$draft.'/preview')->assertForbidden();
        $this->postJson('/legal/compliance/sessions/'.$session.'/complete')->assertForbidden();
        $this->postJson('/legal/compliance/articles/preview')->assertForbidden();
        $this->postJson('/legal/compliance/articles/media')->assertForbidden();

        $this->signIn(1);
        $this->get('/legal/compliance')->assertRedirect('/legal/compliance/dashboard');
        $this->get('/legal/compliance/dashboard')->assertOk()->assertSee('Compliance Portal')->assertSee('New highlight')->assertSee('Recent sessions');
        $this->get('/legal/compliance/content?section=articles&new=1')->assertOk()->assertSee('compliance-portal/editor.js');
        $this->get('/legal/compliance/articles/'.$draft.'/preview')->assertOk()->assertSee('Article preview')->assertSee('Hidden article');
        $this->postJson('/legal/compliance/articles/preview', ['content' => '<p>Allowed</p><iframe src="https://drive.google.com.example/not-approved"></iframe>'])
            ->assertOk()->assertJsonPath('html', '<p>Allowed</p>');
        $uploaded = \Illuminate\Http\UploadedFile::fake()->createWithContent('image.png', base64_decode(self::PNG));
        $this->post('/legal/compliance/articles/media', ['image' => $uploaded], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('url', ArticleMedia::url($media));
        $this->post('/legal/compliance/sessions/'.$session.'/complete')->assertRedirect();
        $this->assertDatabaseHas('compliance_sessions', ['id' => $session, 'status' => 'completed']);
        $this->post('/legal/compliance/content/articles/'.$article.'/delete')->assertRedirect();
        $this->assertDatabaseHas('compliance_articles', ['id' => $article, 'is_active' => false]);

        $this->signIn(2);
        $this->get('/compliance/article/'.$article)->assertNotFound();
        $this->get('/compliance/media/'.$media)->assertNotFound();
    }

    public function test_article_markup_discards_unapproved_html(): void
    {
        $clean = HtmlSanitizer::clean('<h2>Title</h2><script>ignore()</script><img src="https://example.test/image.jpg" onerror="ignore()" data-width="40"><iframe srcdoc="bad" src="https://drive.google.com/file/d/example/preview"></iframe><a href="javascript:ignore()">Click</a><svg><script>ignore()</script></svg>');
        $this->assertStringContainsString('<h2>Title</h2>', $clean);
        $this->assertStringContainsString('width:40%', $clean);
        $this->assertStringContainsString('https://drive.google.com/file/d/example/preview', $clean);
        $this->assertDoesNotMatchRegularExpression('/ignore|onerror|srcdoc|javascript|svg/', $clean);
        $this->assertSame($clean, HtmlSanitizer::clean($clean));
    }

    private function snapshot(): string
    {
        $path = Storage::disk('local')->path('test-snapshot.json');
        $legacy = '/uploads/compliance_articles/2026/04/test.png';
        $date = ['created_at' => '2026-04-01 09:00:00', 'updated_at' => '2026-04-02 09:00:00'];
        $draft = [
            'category_id' => 30, 'summary' => 'Summary', 'tags' => 'example', 'is_featured' => 0,
            'content' => '<h2>Imported</h2><iframe src="https://docs.google.com/presentation/d/e/example123/pubembed"></iframe><img src="'.$legacy.'">',
            'views' => 17, 'created_by' => 'legacy-author', 'updated_by' => 'legacy-editor',
        ] + $date;
        $data = [
            'version' => 1, 'source' => 'adm.eclectic.co.id',
            'tables' => [
                'categories' => [['id' => 30, 'slug' => 'ethics', 'name' => 'Legacy Category', 'icon' => null, 'color' => '#0F7B6C', 'description' => null, 'sort_order' => 1, 'is_active' => 1]],
                'articles' => [
                    ['id' => 31, 'title' => 'Imported article', 'slug' => 'imported-article', 'is_active' => 1] + $draft,
                    ['id' => 32, 'title' => 'Hidden article', 'slug' => 'hidden-article', 'is_active' => 0, 'content' => '<p>Hidden.</p>'] + $draft,
                ],
                'rules' => [['id' => 33, 'category_id' => 30, 'type' => 'do', 'title' => 'Imported rule', 'description' => null, 'severity' => 'info', 'sort_order' => 3, 'is_active' => 1] + $date],
                'sessions' => [[
                    'id' => 34, 'title' => 'Imported session', 'description' => 'Training overview', 'session_date' => '2026-04-01',
                    'start_time' => '09:00:00', 'end_time' => '09:30:00', 'duration_min' => 30, 'session_type' => 'morning',
                    'status' => 'completed', 'facilitator' => null, 'location' => null, 'notes' => null, 'recording_url' => null, 'material_url' => null,
                ] + $date],
                'compliance' => [['id' => 35, 'title' => 'Imported highlight', 'description' => 'Highlight', 'icon' => null, 'color_type' => 'info', 'sort_order' => 4, 'is_active' => 1] + $date],
            ],
            'files' => array_map(fn ($path) => [
                'path' => $path, 'sha256' => hash('sha256', base64_decode(self::PNG)), 'mime' => 'image/png', 'data' => self::PNG,
            ], [$legacy, '/uploads/compliance_articles/2026/04/duplicate.png']),
        ];
        file_put_contents($path, json_encode($data, JSON_THROW_ON_ERROR));

        return $path;
    }

    private function signIn(int $id): void
    {
        $this->withSession([
            'auth_token' => 'test-token', 'user' => ['id' => $id, 'type' => 'employee', 'name' => 'Test User'],
            'user_preferences' => SettingsController::DEFAULT_PREFERENCES,
        ]);
    }
}
