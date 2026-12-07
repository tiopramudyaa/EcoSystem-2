<?php

namespace Tests\Unit;

use App\Http\Controllers\ListColumnController;
use App\Models\ListColumnPreference;
use App\Models\ListColumnTemplate;
use App\Support\ListColumns;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/**
 * Pengaturan kolom yang tampil di list (Columns). Berjalan di SQLite in-memory
 * (lihat phpunit.xml): tidak menyentuh database kerja.
 */
class ListColumnsTest extends TestCase
{
    private const ALICE = 2; // punya izin SLA Report
    private const BOB   = 3; // tanpa izin tambahan

    private ListColumnController $c;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('employee', function ($t) {
            $t->id('employee_id');
            $t->string('eci')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('employee_role', fn ($t) => $t->unsignedBigInteger('id')->primary());
        Schema::create('employee_role_assignment', function ($t) {
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('role_id');
            $t->timestamps();
        });
        Schema::create('menu', function ($t) {
            $t->id();
            $t->string('slug');
            $t->boolean('is_active')->default(true);
        });
        Schema::create('role_menu', function ($t) {
            $t->unsignedBigInteger('menu_id');
            $t->unsignedBigInteger('role_id');
            foreach (['can_view', 'can_create', 'can_edit', 'can_delete'] as $c) {
                $t->boolean($c)->default(false);
            }
        });

        foreach (['2026_12_03_000001_create_list_column_preferences_table', '2026_12_03_000002_create_list_column_templates_table'] as $file) {
            (require database_path("migrations/{$file}.php"))->up();
        }

        DB::table('employee')->insert([['employee_id' => self::ALICE], ['employee_id' => self::BOB]]);
        DB::table('employee_role')->insert(['id' => 10]);
        DB::table('employee_role_assignment')->insert(['employee_id' => self::ALICE, 'role_id' => 10]);
        DB::table('menu')->insert(['id' => 1, 'slug' => 'sla.report', 'is_active' => true]);
        DB::table('role_menu')->insert(['menu_id' => 1, 'role_id' => 10, 'can_view' => true]);

        $this->c = new ListColumnController();
    }

    private function as(?int $id): void
    {
        session()->flush();
        if ($id) {
            session(['user' => ['id' => $id]]);
        }
    }

    private function show(?int $id, string $list = 'ticket'): array
    {
        $this->as($id);

        return json_decode($this->c->show($list)->getContent(), true);
    }

    private function save(array $hidden, string $list = 'ticket'): \Illuminate\Http\JsonResponse
    {
        return $this->c->update(Request::create('/x', 'POST', ['hidden' => $hidden]), $list);
    }

    private function saveTemplate(string $name, array $hidden, string $list = 'ticket'): \Illuminate\Http\JsonResponse
    {
        return $this->c->storeTemplate(Request::create('/x', 'POST', ['name' => $name, 'hidden' => $hidden]), $list);
    }

    public function test_catalog_keys_match_the_data_col_attributes_in_the_ticket_table_header(): void
    {
        $blade = file_get_contents(resource_path('views/ticket/index.blade.php'));
        $start = strpos($blade, '<thead class="sticky top-0 z-10');
        $head  = substr($blade, $start, strpos($blade, '</thead>', $start) - $start);

        preg_match_all('/<th data-col="([a-z_]+)"/', $head, $m);
        $this->assertSame(substr_count($head, '<th '), count($m[1]), 'every header cell needs a data-col');

        $catalog = array_column(ListColumns::LISTS['ticket']['columns'], 'key');
        $this->assertSame($catalog, $m[1], 'ListColumns catalog and ticket/index.blade.php headers must list the same keys in the same order');
    }

    public function test_sanitize_keeps_only_known_unlocked_keys_without_duplicates_in_catalog_order(): void
    {
        $out = ListColumns::sanitizeHidden('ticket', ['status', 'nope', 'last_update', 'ticket_number', 'customer', 'status', 12, ['x']]);

        $this->assertSame(['customer', 'status'], $out);
        $this->assertSame([], ListColumns::sanitizeHidden('ticket', 'customer'));
        $this->assertSame([], ListColumns::sanitizeHidden('ticket', null));
    }

    public function test_permission_gated_columns_are_offered_only_to_people_who_have_them(): void
    {
        $alice = array_column($this->show(self::ALICE)['columns'], 'key');
        $bob   = array_column($this->show(self::BOB)['columns'], 'key');

        $this->assertContains('sla_report', $alice);
        $this->assertNotContains('actions', $alice, 'Actions needs ticket.hide, which Alice lacks');
        $this->assertNotContains('sla_report', $bob);
        $this->assertContains('description', $bob);
    }

    public function test_first_two_columns_are_locked_in_the_catalog(): void
    {
        $locked = array_column(array_filter($this->show(self::BOB)['columns'], fn ($c) => $c['locked']), 'key');

        $this->assertSame(['last_update', 'ticket_number'], array_values($locked));
    }

    public function test_saved_hidden_columns_are_returned_and_scoped_to_the_person(): void
    {
        $this->as(self::ALICE);
        $this->assertSame(200, $this->save(['customer', 'status'])->getStatusCode());

        $this->assertSame(['customer', 'status'], $this->show(self::ALICE)['hidden']);
        $this->assertSame([], $this->show(self::BOB)['hidden'], 'another person keeps the standard view');
        $this->assertSame(['customer', 'status'], ListColumns::hiddenFor('ticket', self::ALICE));
        $this->assertSame([], ListColumns::hiddenFor('ticket', self::BOB));
        $this->assertSame([], ListColumns::hiddenFor('ticket', null));
    }

    public function test_locked_and_unknown_keys_cannot_be_hidden_through_the_endpoint(): void
    {
        $this->as(self::ALICE);
        $out = json_decode($this->save(['last_update', 'ticket_number', 'bogus', 'scale'])->getContent(), true);

        $this->assertSame(['scale'], $out['hidden']);
        $this->assertSame(['scale'], ListColumnPreference::first()->hidden);
    }

    public function test_saving_again_replaces_and_an_empty_list_returns_to_the_standard_view(): void
    {
        $this->as(self::ALICE);
        $this->save(['scale']);
        $this->save(['module', 'priority']);
        $this->assertSame(1, ListColumnPreference::count(), 'one row per person per list');
        $this->assertSame(['priority', 'module'], ListColumns::hiddenFor('ticket', self::ALICE));

        $this->save([]);
        $this->assertSame(0, ListColumnPreference::count(), 'standard view stores nothing');
        $this->assertSame([], ListColumns::hiddenFor('ticket', self::ALICE));
    }

    public function test_a_missing_hidden_field_is_a_validation_error_not_a_silent_reset(): void
    {
        $this->as(self::ALICE);
        $this->save(['scale']);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->c->update(Request::create('/x', 'POST', []), 'ticket');
    }

    public function test_signed_out_is_refused_and_unknown_list_is_not_found(): void
    {
        $this->as(null);
        $this->assertSame(401, $this->c->show('ticket')->getStatusCode());
        $this->assertSame(401, $this->save(['scale'])->getStatusCode());

        $this->as(self::ALICE);
        $this->expectException(NotFoundHttpException::class);
        $this->c->show('nope');
    }

    public function test_a_template_is_saved_and_listed_for_its_owner_only(): void
    {
        $this->as(self::ALICE);
        $out = json_decode($this->saveTemplate('Support view', ['scale', 'description'])->getContent(), true);

        $this->assertTrue($out['success']);
        $this->assertSame(['description', 'scale'], $out['template']['hidden'], 'stored in catalog order');

        $mine = $this->show(self::ALICE)['templates'];
        $this->assertSame(['Support view'], array_column($mine, 'name'));
        $this->assertSame([], $this->show(self::BOB)['templates'], 'templates are personal: nobody else sees them');
    }

    public function test_there_is_no_global_option_so_a_scope_field_changes_nothing(): void
    {
        $this->as(self::ALICE);
        $this->c->storeTemplate(Request::create('/x', 'POST', ['name' => 'Try', 'hidden' => ['scale'], 'scope' => 'global']), 'ticket');

        $this->assertSame([], $this->show(self::BOB)['templates']);
        $this->assertFalse(Schema::hasColumn('list_column_templates', 'is_global'));
    }

    public function test_a_template_must_hide_at_least_one_real_column(): void
    {
        $this->as(self::ALICE);

        $this->assertSame(422, $this->saveTemplate('Empty', [])->getStatusCode());
        $this->assertSame(422, $this->saveTemplate('Locked only', ['last_update', 'ticket_number', 'bogus'])->getStatusCode());
        $this->assertSame(0, ListColumnTemplate::count());
    }

    public function test_saving_a_template_with_the_same_name_replaces_it(): void
    {
        $this->as(self::ALICE);
        $this->saveTemplate('View', ['scale']);
        $this->saveTemplate('View', ['module', 'priority']);

        $this->assertSame(1, ListColumnTemplate::count());
        $this->assertSame(['priority', 'module'], $this->show(self::ALICE)['templates'][0]['hidden']);

        // Another person may use the same name for their own template.
        $this->as(self::BOB);
        $this->assertSame(200, $this->saveTemplate('View', ['status'])->getStatusCode());
        $this->assertSame(2, ListColumnTemplate::count());
    }

    public function test_templates_are_per_list_and_never_change_the_active_view(): void
    {
        $this->as(self::ALICE);
        $this->saveTemplate('View', ['scale']);

        $this->assertSame([], ListColumns::hiddenFor('ticket', self::ALICE), 'saving a template does not apply it');
        $this->assertSame(0, ListColumnPreference::count());
    }

    public function test_columns_removed_from_the_catalog_later_drop_out_of_saved_templates(): void
    {
        ListColumnTemplate::create([
            'employee_id' => self::ALICE, 'list_key' => 'ticket', 'name' => 'Old',
            'hidden' => ['scale', 'a_column_that_was_removed', 'last_update'],
        ]);

        $this->assertSame(['scale'], $this->show(self::ALICE)['templates'][0]['hidden']);
    }

    public function test_only_the_owner_can_delete_a_template(): void
    {
        $this->as(self::ALICE);
        $id = json_decode($this->saveTemplate('View', ['scale'])->getContent(), true)['template']['id'];

        $this->as(self::BOB);
        $this->assertSame(404, $this->c->destroyTemplate($id)->getStatusCode());
        $this->assertSame(1, ListColumnTemplate::count());

        $this->as(self::ALICE);
        $this->assertSame(200, $this->c->destroyTemplate($id)->getStatusCode());
        $this->assertSame(0, ListColumnTemplate::count());
    }

    public function test_template_endpoints_refuse_signed_out_requests_and_unknown_lists(): void
    {
        $this->as(null);
        $this->assertSame(401, $this->saveTemplate('X', ['scale'])->getStatusCode());
        $this->assertSame(401, $this->c->destroyTemplate(1)->getStatusCode());

        $this->as(self::ALICE);
        $this->expectException(NotFoundHttpException::class);
        $this->saveTemplate('X', ['scale'], 'nope');
    }
}
