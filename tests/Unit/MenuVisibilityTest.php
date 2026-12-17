<?php

namespace Tests\Unit;

use App\Exceptions\MenuVisibilityException;
use App\Http\Middleware\BlockDisabledMenus;
use App\Services\MenuVisibilityService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Menu Management: tiga status per slug (tampil, hidden, disabled), cascade ke turunan, perlindungan, dan penutupan rute.
 * Membuat tabel sendiri di SQLite memori; tidak pernah dijalankan ke database sungguhan.
 */
class MenuVisibilityTest extends TestCase
{
    private MenuVisibilityService $service;

    protected function setUp(): void
    {
        parent::setUp();

        if (!extension_loaded('pdo_sqlite') || DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Runs only on the SQLite test database.');
        }

        Cache::flush();
        $this->createTables();
        foreach (['2026_08_20_000001_create_audit_logs_table', '2026_08_20_000002_add_description_to_audit_logs_table'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        $this->service = app(MenuVisibilityService::class);
        $this->service->flush();
    }

    private function createTables(bool $visibility = true): void
    {
        Schema::create('menu', function ($t) {
            $t->id();
            $t->unsignedBigInteger('parent_id')->nullable();
            $t->string('name');
            $t->string('slug')->unique();
            $t->string('type')->default('page');
            $t->string('route_name')->nullable();
            $t->string('icon')->nullable();
            $t->integer('order_seq')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        if ($visibility) {
            Schema::create('menu_visibility', function ($t) {
                $t->string('menu_slug', 100)->primary();
                $t->string('state', 10);
                $t->string('reason', 255)->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
            });
            Schema::create('menu_protected', function ($t) {
                $t->string('menu_slug', 100)->primary();
                $t->string('reason', 255)->nullable();
                $t->boolean('locked')->default(false);
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
            });
        }

        $now = now();
        $rows = [
            // slug, parent slug, type
            ['dashboard', null, 'page'],
            ['reporting', null, 'group'],
            ['reporting.a', 'reporting', 'page'],
            ['reporting.a.export', 'reporting.a', 'function'],
            ['reporting.b', 'reporting', 'page'],
            ['sales', null, 'page'],
            ['hr', null, 'group'],
            ['hr.keep', 'hr', 'page'],
            ['management', null, 'group'],
            ['management.permissions', 'management', 'page'],
        ];
        $ids = [];
        foreach ($rows as [$slug, $parent, $type]) {
            $ids[$slug] = DB::table('menu')->insertGetId([
                'parent_id' => $parent ? $ids[$parent] : null, 'name' => ucfirst($slug), 'slug' => $slug,
                'type' => $type, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        if ($visibility) {
            foreach ([['dashboard', false], ['management.permissions', true], ['hr.keep', false]] as [$slug, $locked]) {
                DB::table('menu_protected')->insert(['menu_slug' => $slug, 'locked' => $locked, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    private function routes(): void
    {
        Route::get('/dashboard', fn () => 'dash')->name('dashboard');
        Route::middleware([BlockDisabledMenus::class, 'menu:sales'])->get('/t/sales', fn () => 'ok');
        Route::middleware([BlockDisabledMenus::class, 'menu:reporting.a,reporting.b'])->get('/t/or', fn () => 'ok');
        Route::middleware([BlockDisabledMenus::class, 'menu:sales', 'menu.can:reporting.b,edit'])->get('/t/gates', fn () => 'ok');
        Route::middleware([BlockDisabledMenus::class, 'menu:dashboard'])->get('/t/dashboard-gate', fn () => 'ok');
        Route::middleware([BlockDisabledMenus::class])->get('/t/open', fn () => 'ok');
        Route::middleware([BlockDisabledMenus::class, 'menu:sales'])->get('/api/t/sales', fn () => 'ok');
        Route::middleware([BlockDisabledMenus::class, 'menu.approver:leave-permit,sales,reporting.b'])->get('/t/approver', fn () => 'ok');
    }

    public function test_default_is_visible(): void
    {
        $this->assertSame([], $this->service->states());
        $this->assertSame([], $this->service->hiddenSlugs());
        $this->assertSame([], $this->service->disabledSlugs());
    }

    public function test_hidden_only_hides_and_does_not_change_access_rules(): void
    {
        $this->routes();
        $this->service->setState('sales', 'hidden', 'Belum dipakai', 1);

        $this->assertSame(['sales'], $this->service->hiddenSlugs());
        $this->assertSame([], $this->service->disabledSlugs());

        // URL tetap jalan: lolos BlockDisabledMenus, lalu ditolak CheckMenuAccess karena belum login (bukan oleh Menu Management).
        $this->get('/t/sales')->assertRedirect(route('login'));
        // canAccessMenu tidak disentuh service ini (tidak ada kolom is_active atau role_menu yang berubah).
        $this->assertTrue((bool) DB::table('menu')->where('slug', 'sales')->value('is_active'));
    }

    public function test_state_cascades_to_children_but_not_to_protected_ones(): void
    {
        $this->service->setState('reporting', 'hidden', 'Uji', 1);
        $this->assertEqualsCanonicalizing(['reporting', 'reporting.a', 'reporting.a.export', 'reporting.b'], $this->service->hiddenSlugs());

        // 'hr' memuat hr.keep yang dilindungi: lewat service ditolak, jadi baris dimasukkan langsung (mis. perlindungan ditambah belakangan).
        $now = now();
        DB::table('menu_visibility')->insert(['menu_slug' => 'hr', 'state' => 'disabled', 'created_at' => $now, 'updated_at' => $now]);
        $this->service->flush();
        $disabled = $this->service->disabledSlugs();
        $this->assertNotContains('hr.keep', $disabled, 'menu yang dilindungi tidak ikut');
        $this->assertNotContains('hr', $disabled, 'induk dari menu terlindungi juga tidak ikut');
        $this->assertNotContains('reporting.a', $disabled);
        $this->assertNotContains('hr.keep', $this->service->hiddenSlugs());
        $this->assertNotContains('hr', $this->service->hiddenSlugs());
    }

    public function test_group_with_a_protected_descendant_cannot_be_hidden_or_disabled(): void
    {
        foreach (['hidden', 'disabled'] as $state) {
            foreach (['management', 'hr'] as $group) {
                try {
                    $this->service->setState($group, $state, 'Uji', 1);
                    $this->fail("$group seharusnya ditolak");
                } catch (MenuVisibilityException $e) {
                    $this->assertStringContainsString('dilindungi', $e->getMessage());
                    $this->assertStringContainsString($group === 'management' ? 'management.permissions' : 'hr.keep', $e->getMessage());
                }
            }
        }
        $this->assertSame([], $this->service->states());

        // Grup tanpa menu terlindungi tetap boleh; setelah perlindungan dilepas, grup 'hr' juga boleh.
        $this->service->setState('reporting', 'hidden', 'Uji', 1);
        $this->service->setProtected('hr.keep', false, null, 1);
        $this->service->setState('hr', 'hidden', 'Uji', 1);
        $this->assertContains('hr', $this->service->hiddenSlugs());

        // Menu terlindungi di tingkat dalam (cucu) ikut menahan kakeknya.
        $this->service->setState('hr', null, null, 1);
        $this->service->setProtected('reporting.a.export', true, 'Uji', 1);
        $this->service->setState('reporting', null, null, 1);
        $this->expectException(MenuVisibilityException::class);
        $this->service->setState('reporting', 'disabled', 'Uji', 1);
    }

    public function test_protecting_inside_a_hidden_group_shows_the_group_again(): void
    {
        $this->service->setState('reporting', 'hidden', 'Uji', 1);
        $this->service->setProtected('reporting.b', true, 'Uji', 1);

        $hidden = $this->service->hiddenSlugs();
        $this->assertNotContains('reporting', $hidden);
        $this->assertNotContains('reporting.b', $hidden);
        $this->assertContains('reporting.a', $hidden);
    }

    public function test_protecting_logs_the_removed_state_in_old_values(): void
    {
        $this->service->setState('sales', 'hidden', 'Uji', 1);
        $this->service->setProtected('sales', true, 'Penting', 1);

        $log = \App\Models\AuditLog::query()->where('module', 'Menu Management')->orderByDesc('id')->first();
        $this->assertSame('sales', $log->old_values['slug']);
        $this->assertFalse($log->old_values['protected']);
        $this->assertSame('hidden', $log->old_values['removed_state']);
        $this->assertSame('Uji', $log->old_values['removed_reason']);
        $this->assertArrayNotHasKey('state', $log->old_values, 'tetap terbaca sebagai entri perlindungan');
    }

    public function test_disabled_blocks_web_route_and_api_route(): void
    {
        $this->routes();
        $this->service->setState('sales', 'disabled', 'Ditutup sementara', 1);

        $this->employee()->get('/t/sales')->assertRedirect(route('dashboard'))->assertSessionHas('warning', 'Halaman ini dinonaktifkan.');
        $this->employee()->getJson('/api/t/sales')->assertStatus(403)->assertExactJson(['success' => false, 'message' => 'Halaman ini dinonaktifkan.']);
        $this->get('/t/open')->assertOk();
    }

    public function test_or_list_blocks_only_when_every_slug_is_disabled(): void
    {
        $this->routes();
        $this->service->setState('reporting.a', 'disabled', 'Uji', 1);
        $this->get('/t/or')->assertRedirect(route('login'));

        $this->service->setState('reporting.b', 'disabled', 'Uji', 1);
        $this->employee()->get('/t/or')->assertRedirect(route('dashboard'));
    }

    public function test_each_gate_middleware_is_judged_on_its_own(): void
    {
        $this->routes();
        $this->service->setState('reporting.b', 'disabled', 'Uji', 1);

        // menu.can:reporting.b dipasang di samping menu:sales (sales masih aktif): tetap tertutup.
        $this->employee()->get('/t/gates')->assertRedirect(route('dashboard'));
        // menu.approver: argumen pertama adalah modul, bukan slug; 'sales' aktif jadi tidak tertutup.
        $this->flushSession();
        $this->get('/t/approver')->assertRedirect(route('login'));

        $this->service->setState('sales', 'disabled', 'Uji', 1);
        $this->employee()->get('/t/approver')->assertRedirect(route('dashboard'));
    }

    public function test_protected_and_locked_slugs_cannot_be_hidden_or_unprotected(): void
    {
        foreach (['dashboard', 'management.permissions'] as $slug) {
            foreach (['hidden', 'disabled'] as $state) {
                try {
                    $this->service->setState($slug, $state, 'Uji', 1);
                    $this->fail("$slug seharusnya ditolak");
                } catch (MenuVisibilityException) {
                    $this->addToAssertionCount(1);
                }
            }
        }

        $this->service->setProtected('dashboard', false, null, 1); // tidak terkunci: boleh dilepas
        $this->assertFalse($this->service->isProtected('dashboard'));

        $this->expectException(MenuVisibilityException::class);
        $this->service->setProtected('management.permissions', false, null, 1);
    }

    public function test_protecting_clears_existing_state_and_unknown_slug_is_rejected(): void
    {
        $this->service->setState('sales', 'hidden', 'Uji', 1);
        $this->service->setProtected('sales', true, 'Penting', 1);

        $this->assertTrue($this->service->isProtected('sales'));
        $this->assertSame([], $this->service->hiddenSlugs());

        $this->expectException(MenuVisibilityException::class);
        $this->service->setProtected('tidak.ada', true, null, 1);
    }

    public function test_function_slug_is_rejected(): void
    {
        $this->expectException(MenuVisibilityException::class);
        $this->service->setState('reporting.a.export', 'hidden', 'Uji', 1);
    }

    public function test_reason_is_required_for_hidden_and_disabled(): void
    {
        foreach ([null, '', '   '] as $reason) {
            try {
                $this->service->setState('sales', 'hidden', $reason, 1);
                $this->fail('alasan kosong seharusnya ditolak');
            } catch (MenuVisibilityException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame([], $this->service->states());

        $this->service->setState('sales', 'hidden', 'Ada alasan', 1);
        $this->service->setState('sales', null, null, 1); // kembali tampil tanpa alasan
        $this->assertSame([], $this->service->states());
    }

    public function test_unknown_slug_is_rejected_and_orphans_are_ignored_and_prunable(): void
    {
        try {
            $this->service->setState('tidak.ada', 'hidden', 'Uji', 1);
            $this->fail('slug tidak dikenal seharusnya ditolak');
        } catch (MenuVisibilityException) {
            $this->addToAssertionCount(1);
        }

        $now = now();
        DB::table('menu_visibility')->insert(['menu_slug' => 'hantu', 'state' => 'disabled', 'created_at' => $now, 'updated_at' => $now]);
        $this->service->flush();

        $this->assertSame([], $this->service->hiddenSlugs(), 'slug yatim tidak berpengaruh');
        $this->assertSame([], $this->service->disabledSlugs());
        $this->assertSame(1, $this->service->pruneOrphans());
        $this->assertSame([], $this->service->states());
    }

    public function test_fail_open_when_tables_are_missing(): void
    {
        Schema::drop('menu_visibility');
        Schema::drop('menu_protected');
        $this->service->flush();

        $this->assertSame([], $this->service->states());
        $this->assertSame([], $this->service->hiddenSlugs());
        $this->assertSame([], $this->service->disabledSlugs());
        $this->assertSame([], $this->service->protectedSlugs());

        $this->routes();
        $this->get('/t/sales')->assertRedirect(route('login'));
    }

    public function test_cache_is_flushed_on_every_write(): void
    {
        $this->assertSame([], $this->service->hiddenSlugs()); // cache hangat kosong
        $this->service->setState('sales', 'hidden', 'Uji', 1);
        $this->assertSame(['sales'], $this->service->hiddenSlugs());
        $this->assertSame(['sales' => 'hidden'], $this->service->states());

        $this->service->setState('sales', 'disabled', 'Uji', 1);
        $this->assertSame(['sales'], $this->service->disabledSlugs());

        $this->service->setState('sales', null, null, 1);
        $this->assertSame([], $this->service->hiddenSlugs());

        $this->service->setProtected('sales', true, 'Uji', 1);
        $this->assertTrue($this->service->isProtected('sales'));
    }

    public function test_clear_all_removes_every_state(): void
    {
        $this->service->setState('sales', 'hidden', 'Uji', 1);
        $this->service->setState('reporting', 'disabled', 'Uji', 1);

        $this->artisan('menu:unhide-all')->expectsOutput('2 menu state(s) cleared.')->assertExitCode(0);
        $this->assertSame([], $this->service->hiddenSlugs());
    }

    public function test_middleware_runs_no_queries_when_cache_is_warm(): void
    {
        $this->routes();
        $this->service->setState('sales', 'disabled', 'Uji', 1);

        // Request pertama menghangatkan cache; request kedua memakai instance service baru (seperti request baru).
        $this->employee()->get('/t/sales')->assertRedirect(route('dashboard'));
        $this->app->forgetInstance(MenuVisibilityService::class);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/t/sales')->assertRedirect(route('dashboard'));
        $this->get('/t/open')->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame([], $queries, 'cache hangat tidak boleh memicu query');
    }

    public function test_route_without_menu_middleware_reads_neither_cache_nor_database(): void
    {
        $this->routes();
        $this->service->setState('sales', 'disabled', 'Uji', 1);
        $this->app->forgetInstance(MenuVisibilityService::class);
        Cache::flush(); // dingin sekali: bila middleware menyentuh service, ia akan mengisi cache lagi

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->employee()->get('/t/open')->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame([], $queries);
        $this->assertNull(Cache::get('menu_visibility:derived:v2'), 'rute tanpa middleware menu tidak boleh mengisi cache');
        $this->assertNull(Cache::get('menu_visibility:tables:v1'));
    }

    public function test_guest_is_never_blocked_and_gets_the_auth_answer_instead(): void
    {
        $this->routes();
        $this->service->setState('sales', 'disabled', 'Uji', 1);

        $this->get('/t/sales')->assertRedirect(route('login'));
        $this->getJson('/api/t/sales')->assertStatus(401);
    }

    public function test_database_cache_driver_warm_path_is_one_cache_read_for_menu_routes_and_none_otherwise(): void
    {
        Schema::create('cache', function ($t) {
            $t->string('key')->primary();
            $t->mediumText('value');
            $t->integer('expiration');
        });
        Schema::create('cache_locks', function ($t) {
            $t->string('key')->primary();
            $t->string('owner');
            $t->integer('expiration');
        });
        config(['cache.default' => 'database']);
        Cache::purge('database');
        $this->app->forgetInstance(MenuVisibilityService::class);
        $this->service = app(MenuVisibilityService::class);

        $this->routes();
        $this->service->setState('sales', 'disabled', 'Uji', 1);
        $this->service->setState('reporting', 'disabled', 'Uji', 1); // menutup reporting.a dan reporting.b
        $this->employee()->get('/t/sales')->assertRedirect(route('dashboard')); // menghangatkan
        $this->app->forgetInstance(MenuVisibilityService::class);

        $cacheReads = function (callable $request): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $request();
            $log = DB::getQueryLog();
            DB::disableQueryLog();
            $this->assertSame([], array_values(array_filter($log, fn ($q) => !str_contains($q['query'], '"cache"'))), 'tidak boleh ada query selain tabel cache');

            return count($log);
        };

        $this->assertSame(1, $cacheReads(fn () => $this->get('/t/sales')->assertRedirect(route('dashboard'))));
        $this->app->forgetInstance(MenuVisibilityService::class);
        $this->assertSame(1, $cacheReads(fn () => $this->get('/t/or')->assertRedirect(route('dashboard'))), 'rute menu lain: tetap satu pembacaan');
        $this->app->forgetInstance(MenuVisibilityService::class);
        $this->assertSame(0, $cacheReads(fn () => $this->get('/t/open')->assertOk()));
    }

    public function test_flush_discards_a_stale_value_and_writes_are_visible_across_instances(): void
    {
        $this->service->setState('sales', 'hidden', 'Uji', 1);
        $this->assertSame(['sales'], $this->service->hiddenSlugs()); // cache terisi

        // Proses lain mengubah data lalu flush: instance ini belum tahu (memo), instance baru harus melihat data baru.
        $other = new MenuVisibilityService();
        $other->setState('sales', null, null, 1);
        $other->setState('reporting.b', 'disabled', 'Uji', 1);

        $fresh = new MenuVisibilityService();
        $this->assertSame(['reporting.b'], $fresh->disabledSlugs());
        $this->assertSame([], array_diff($fresh->hiddenSlugs(), ['reporting.b']));
    }

    public function test_cache_entry_has_a_finite_ttl(): void
    {
        $this->service->setState('sales', 'hidden', 'Uji', 1);
        $this->service->hiddenSlugs();

        $this->assertNotNull(Cache::get('menu_visibility:derived:v2'));
        $this->travel(2)->hours();
        $this->assertNull(Cache::get('menu_visibility:derived:v2'), 'entri turunan kedaluwarsa sendiri');
    }

    public function test_prune_and_clear_all_write_one_audit_row_each_with_capped_list(): void
    {
        $now = now();
        for ($i = 1; $i <= 60; $i++) {
            DB::table('menu_visibility')->insert(['menu_slug' => "hantu.$i", 'state' => 'hidden', 'created_at' => $now, 'updated_at' => $now]);
        }
        $this->service->flush();

        $this->assertSame(60, $this->service->pruneOrphans());
        $log = \App\Models\AuditLog::query()->where('module', 'Menu Management')->get();
        $this->assertCount(1, $log);
        $this->assertSame(60, $log[0]->old_values['count']);
        $this->assertCount(50, $log[0]->old_values['removed']);
        $this->assertTrue($log[0]->old_values['truncated']);
        $this->assertSame(0, (int) $log[0]->auditable_id);

        $this->service->setState('sales', 'hidden', 'Uji', 1);
        $this->service->setState('reporting', 'disabled', 'Uji', 1);
        \App\Models\AuditLog::query()->delete();
        $this->assertSame(2, $this->service->clearAll());
        $log = \App\Models\AuditLog::query()->where('module', 'Menu Management')->get();
        $this->assertCount(1, $log);
        $this->assertEqualsCanonicalizing(['sales:hidden', 'reporting:disabled'], $log[0]->old_values['removed']);

        \App\Models\AuditLog::query()->delete();
        $this->assertSame(0, $this->service->clearAll());
        $this->assertSame(0, \App\Models\AuditLog::query()->count(), 'tanpa perubahan tidak ada catatan');
    }

    public function test_prune_aborts_without_deleting_when_the_menu_table_is_empty(): void
    {
        $now = now();
        DB::table('menu_visibility')->insert(['menu_slug' => 'sales', 'state' => 'hidden', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('menu')->delete();
        $this->service->flush();

        try {
            $this->service->pruneOrphans();
            $this->fail('seharusnya dibatalkan');
        } catch (MenuVisibilityException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(1, DB::table('menu_visibility')->count());
    }

    public function test_menu_registrar_flushes_the_visibility_cache_when_structure_changes(): void
    {
        $this->service->setState('reporting', 'hidden', 'Uji', 1);
        $this->assertNotContains('reporting.c', $this->service->hiddenSlugs()); // cache terisi tanpa anak baru

        $this->createRoleTables();

        \App\Support\MenuRegistrar::register('reporting', ['reporting.c' => 'Reporting C'], 50, 'page');

        // Instance baru (seperti request berikutnya) harus langsung melihat anak baru ikut tersembunyi.
        $this->assertContains('reporting.c', (new MenuVisibilityService())->hiddenSlugs());

        \App\Support\MenuRegistrar::remove(['reporting.c']);
        $this->assertNotContains('reporting.c', (new MenuVisibilityService())->hiddenSlugs());
    }

    public function test_migration_flushes_visibility_cache_on_up_and_down(): void
    {
        $this->service->hiddenSlugs(); // cache terisi (kosong)
        $this->assertNotNull(Cache::get('menu_visibility:derived:v2'));

        $this->createRoleTables();
        $migration = require base_path('database/migrations/2026_12_17_000002_create_menu_visibility_tables.php');
        $migration->up();
        $this->assertNull(Cache::get('menu_visibility:derived:v2'));

        $this->service->hiddenSlugs();
        $this->assertNotNull(Cache::get('menu_visibility:derived:v2'));
        $migration->down();
        $this->assertNull(Cache::get('menu_visibility:derived:v2'));
        $this->assertNull(Cache::get('menu_visibility:tables:v1'));
    }

    public function test_default_protected_list_comes_from_the_migration_seed(): void
    {
        Schema::drop('menu_visibility');
        Schema::drop('menu_protected');
        $this->service->flush();

        $this->createRoleTables();
        (require base_path('database/migrations/2026_12_17_000002_create_menu_visibility_tables.php'))->up();

        $rows = DB::table('menu_protected')->pluck('locked', 'menu_slug')->all();
        $this->assertArrayHasKey('management.roles', $rows);
        $this->assertEquals(0, $rows['management.roles']);
        $this->assertEquals(1, $rows['management.menu-settings']);
    }


    private function createRoleTables(): void
    {
        Schema::create('employee_role', function ($t) {
            $t->id();
            $t->string('name');
        });
        Schema::create('role_menu', function ($t) {
            $t->id();
            $t->unsignedBigInteger('role_id');
            $t->unsignedBigInteger('menu_id');
            $t->boolean('can_view')->default(false);
            $t->boolean('can_create')->default(false);
            $t->boolean('can_edit')->default(false);
            $t->boolean('can_delete')->default(false);
            $t->timestamps();
        });
        Schema::create('employee_role_assignment', function ($t) {
            $t->unsignedBigInteger('role_id');
            $t->unsignedBigInteger('employee_id');
        });
    }
    private function employee(): static
    {
        return $this->withSession(['user' => ['id' => 1, 'type' => 'employee']]);
    }

    public function test_middleware_is_registered_on_web_and_api_groups(): void
    {
        $groups = app('router')->getMiddlewareGroups();

        $this->assertContains(BlockDisabledMenus::class, $groups['web']);
        $this->assertContains(BlockDisabledMenus::class, $groups['api']);
    }

    public function test_sidebar_filters_hidden_slugs_through_the_service(): void
    {
        $this->service->setState('sales', 'hidden', 'Uji', 1);
        $hidden = array_flip($this->service->hiddenSlugs());

        $rawCan = fn (string $slug) => true;
        $can = fn (string $slug) => !isset($hidden[$slug]) && $rawCan($slug);

        $this->assertFalse($can('sales'));
        $this->assertTrue($can('reporting'));

        $partial = (string) file_get_contents(resource_path('views/partials/sidebar.blade.php'));
        $this->assertStringContainsString('MenuVisibilityService::class)->hiddenSlugs()', $partial);
        $this->assertStringContainsString('$rawCan', $partial);
    }
}
