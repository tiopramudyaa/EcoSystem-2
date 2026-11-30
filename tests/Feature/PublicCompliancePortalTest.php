<?php

namespace Tests\Feature;

use App\Services\Compliance\PublicCompliancePublication;
use App\Support\Compliance\ArticleMedia;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PublicCompliancePortalTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::getDefaultConnection());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        config(['database.connections.adm_headcount' => null]);
        Storage::fake('local');
        (require database_path('migrations/2026_11_29_100008_create_compliance_public_article_views.php'))->up();
        (require database_path('migrations/2026_11_29_100009_create_compliance_public_catalogs.php'))->up();
    }

    public function test_portal_has_source_navigation_and_never_includes_unpublished_records(): void
    {
        $publication = app(PublicCompliancePublication::class);
        $this->get('/compliance-public')->assertServiceUnavailable();
        $prepared = $publication->prepare($this->snapshot());
        $this->assertCount(1, $prepared['articles']);
        $this->assertCount(1, $prepared['categories']);
        $this->assertSame(1, $prepared['embeds']);
        $publication->publish($prepared);
        $this->assertDatabaseHas('compliance_public_catalogs', ['key' => 'active']);
        Storage::disk('local')->assertMissing('compliance-public/catalog.json');

        $this->get('/compliance-public')->assertOk()
            ->assertSee('Eclectic Compliance Portal')->assertSee('Compliance Highlight')
            ->assertSee('Featured Policy')->assertDontSee('Hidden draft')
            ->assertHeaderMissing('Set-Cookie');
        $this->get('/compliance-public?page=knowledge&cat=business-ethics')->assertOk()
            ->assertSee('Featured Policy')->assertDontSee('Hidden draft');
        $this->get('/compliance-public?page=rules')->assertOk()->assertSee('Approved Rule');
        $this->get('/compliance-public?page=curriculum')->assertOk()
            ->assertSee('Quarterly Training')->assertSee('https://drive.google.com/', false);
        $this->get('/compliance-public?page=search&q=Approved')->assertOk()->assertSee('Rule');
        $this->get('/compliance-public?page=search&q=Hidden')->assertOk()->assertSee('No results found');
        $this->get('/compliance-public?page=article&id=2')->assertOk()->assertDontSee('Hidden draft');
        $this->get('/compliance')->assertRedirectContains(route('login'));
        $this->get('/legal/compliance')->assertRedirectContains(route('login'));
    }

    public function test_only_referenced_media_is_public_and_article_views_are_local(): void
    {
        $bytes = base64_decode(self::PNG);
        $public = ArticleMedia::name($bytes, 'image/png');
        $unused = ArticleMedia::name($bytes.'unused', 'image/png');
        ArticleMedia::put($public, $bytes);
        ArticleMedia::put($unused, $bytes.'unused');

        $source = $this->snapshot();
        $legacy = '/uploads/compliance_articles/2026/04/image.png';
        $source['tables']['articles'][0]['content'] .= '<img src="'.$legacy.'" alt="Example">';
        $source['files'] = [['path' => $legacy, 'sha256' => hash('sha256', $bytes), 'data' => self::PNG, 'mime' => 'image/png']];
        $publication = app(PublicCompliancePublication::class);
        $prepared = $publication->prepare($source);
        $publication->publish($prepared);

        $this->head('/compliance-public?page=article&id=1')->assertOk();
        $this->assertDatabaseCount('compliance_public_article_views', 0);
        $this->get('/compliance-public?page=article&id=1')->assertOk()
            ->assertSee('Featured Policy')->assertSee('width="500"', false)->assertSee('src="/compliance-public/media/'.$public.'"', false)
            ->assertDontSee('onerror=', false)->assertDontSee('javascript:', false);
        $this->get('/compliance-public?page=article&id=1')->assertOk()->assertSee('18 views');
        $this->assertDatabaseHas('compliance_public_article_views', ['source_article_id' => 1, 'views' => 2]);
        $this->get('/compliance-public/media/'.$public)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/compliance-public/media/'.$unused)->assertNotFound();
        $this->get('/compliance/media/'.$public)->assertRedirectContains(route('login'));
    }

    private function snapshot(): array
    {
        return [
            'version' => 1, 'source' => 'adm.eclectic.co.id', 'captured_at' => '2026-04-01T00:00:00+07:00', 'files' => [],
            'tables' => [
                'categories' => [
                    ['id' => 3, 'slug' => 'business-ethics', 'name' => 'Ethics', 'description' => 'Test category', 'icon' => '📚', 'color' => '#0F7B6C', 'sort_order' => 1, 'is_active' => 1],
                    ['id' => 4, 'slug' => 'hidden', 'name' => 'Hidden category', 'description' => '', 'icon' => '', 'color' => '#0F7B6C', 'sort_order' => 2, 'is_active' => 0],
                ],
                'articles' => [
                    ['id' => 1, 'category_id' => 3, 'title' => 'Featured Policy', 'summary' => 'Test summary', 'content' => '<h2>Policy text</h2><iframe width="500" height="300" src="https://docs.google.com/presentation/d/e/example/pubembed"></iframe><a href="javascript:example">Test</a>',
                        'tags' => 'example', 'is_featured' => 1, 'is_active' => 1, 'views' => 17, 'updated_by' => 'Editor', 'updated_at' => '2026-04-01 09:00:00'],
                    ['id' => 2, 'category_id' => 3, 'title' => 'Hidden draft', 'is_active' => 0],
                    ['id' => 3, 'category_id' => 4, 'title' => 'Hidden category article', 'is_active' => 1],
                ],
                'rules' => [['id' => 1, 'category_id' => 3, 'title' => 'Approved Rule', 'description' => 'Follow the policy', 'type' => 'do',
                    'severity' => 'info', 'sort_order' => 1, 'is_active' => 1, 'updated_at' => '2026-04-01 09:00:00']],
                'compliance' => [['id' => 1, 'title' => 'Compliance Highlight', 'description' => 'Test highlight', 'icon' => '⚠️', 'color_type' => 'danger',
                    'sort_order' => 1, 'is_active' => 1, 'updated_at' => '2026-04-01 09:00:00']],
                'sessions' => [['id' => 1, 'title' => 'Quarterly Training', 'description' => 'Approved training', 'session_date' => '2026-04-01',
                    'start_time' => '09:00:00', 'end_time' => '09:30:00', 'duration_min' => 30, 'status' => 'completed', 'session_type' => 'morning',
                    'facilitator' => '', 'location' => '', 'notes' => '', 'recording_url' => 'https://drive.google.com/file/d/example/view',
                    'updated_at' => '2026-04-01 09:00:00']],
            ],
        ];
    }
}
