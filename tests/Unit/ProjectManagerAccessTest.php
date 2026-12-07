<?php

namespace Tests\Unit;

use App\Support\ProjectManagerAccess;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Tests\TestCase;

/**
 * Grant Project Manager pada Delivery Project (ProjectManagerAccess).
 * Test ini tidak menyentuh database: daftar project milik PM diisi langsung
 * ke memo per request.
 */
class ProjectManagerAccessTest extends TestCase
{
    private const PM = 501;

    private function request(string $uri, string $pattern, ?string $name = null, array $pmProjects = [7]): Request
    {
        $request = Request::create($uri, 'GET');
        $route = new Route('GET', $pattern, []);
        if ($name) {
            $route->name($name);
        }
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);
        $request->attributes->set('_pm_project_ids', [(string) self::PM => $pmProjects]);

        return $request;
    }

    public function test_view_only_sections_have_no_edit_or_manage_grant(): void
    {
        $granted = ProjectManagerAccess::projectSlugs();

        foreach (['general', 'delivery-data', 'delivery-info', 'team', 'plan-cost'] as $section) {
            $this->assertContains("delivery-project.{$section}.view", $granted, "{$section} must stay viewable");
            foreach (['edit', 'manage', 'delete'] as $action) {
                $this->assertNotContains("delivery-project.{$section}.{$action}", $granted, "PM must not get {$section}.{$action}");
            }
        }
    }

    public function test_other_sections_are_editable(): void
    {
        $granted = ProjectManagerAccess::projectSlugs();

        foreach (['location' => ['view', 'edit'], 'documents' => ['view', 'edit', 'manage'], 'stakeholder' => ['view', 'edit', 'manage'],
                  'issue-log' => ['view', 'edit', 'manage'], 'risk' => ['view', 'edit', 'manage'], 'wricef' => ['view', 'edit', 'manage'],
                  'planning' => ['view', 'edit', 'manage']] as $section => $actions) {
            foreach ($actions as $action) {
                $this->assertContains("delivery-project.{$section}.{$action}", $granted);
            }
        }
    }

    public function test_project_level_actions_are_not_granted(): void
    {
        $granted = ProjectManagerAccess::projectSlugs();

        foreach (['delivery-project.add-new', 'delivery-project.close-project', 'delivery-project.delete-project'] as $slug) {
            $this->assertNotContains($slug, $granted);
        }
    }

    public function test_every_granted_slug_is_registered_in_the_seeder(): void
    {
        // Stakeholder & WRICEF hanya didaftarkan lewat migrasi menu.
        $seeder = file_get_contents(base_path('database/seeders/MenuSeeder.php'));
        foreach (glob(base_path('database/migrations/*_menus.php')) as $migration) {
            $seeder .= file_get_contents($migration);
        }

        // Slug section project disusun dari base + actions di PROJECT_SECTIONS.
        $sectionSlugs = [];
        foreach (\Database\Seeders\MenuSeeder::PROJECT_SECTIONS as $section) {
            foreach ($section['actions'] as $action) {
                $sectionSlugs[] = "{$section['base']}.{$action}";
            }
        }

        foreach (ProjectManagerAccess::projectSlugs() as $slug) {
            $this->assertTrue(
                in_array($slug, $sectionSlugs, true) || str_contains($seeder, "'{$slug}'"),
                "{$slug} is missing from MenuSeeder"
            );
        }
    }

    public function test_grant_applies_only_on_the_project_where_he_is_pm(): void
    {
        $own   = $this->request('/projects/7/risks', '/projects/{project}/risks');
        $other = $this->request('/projects/8/risks', '/projects/{project}/risks');

        $this->assertTrue(ProjectManagerAccess::allows($own, self::PM, 'delivery-project.risk.manage'));
        $this->assertTrue(ProjectManagerAccess::allows($own, self::PM, 'delivery.project'));
        $this->assertFalse(ProjectManagerAccess::allows($own, self::PM, 'delivery-project.team.manage'));
        $this->assertFalse(ProjectManagerAccess::allows($own, self::PM, 'delivery-project.delivery-info.edit'));
        $this->assertFalse(ProjectManagerAccess::allows($other, self::PM, 'delivery-project.risk.manage'));
        $this->assertFalse(ProjectManagerAccess::allows($other, self::PM, 'delivery.project'));
    }

    public function test_without_a_project_only_the_list_routes_open(): void
    {
        $list    = $this->request('/projects', '/projects', 'projects.index');
        $export  = $this->request('/projects/export', '/projects/export', 'projects.export');
        $revenue = $this->request('/projects/export-revenue', '/projects/export-revenue', 'projects.exportRevenue');
        $notPm   = $this->request('/projects', '/projects', 'projects.index', []);

        $this->assertTrue(ProjectManagerAccess::allows($list, self::PM, 'delivery.project'));
        $this->assertTrue(ProjectManagerAccess::allows($export, self::PM, 'delivery.project'));
        $this->assertFalse(ProjectManagerAccess::allows($revenue, self::PM, 'delivery.project'));
        $this->assertFalse(ProjectManagerAccess::allows($revenue, self::PM, 'delivery-project.delivery-info.view'));
        $this->assertFalse(ProjectManagerAccess::allows($notPm, self::PM, 'delivery.project'));
    }

    public function test_issues_and_planning_lists_open_for_a_pm(): void
    {
        $issues   = $this->request('/issues', '/issues', 'issues.index');
        $planning = $this->request('/planning', '/planning', 'planning.index');
        $notPm    = $this->request('/issues', '/issues', 'issues.index', []);

        $this->assertTrue(ProjectManagerAccess::allows($issues, self::PM, 'delivery.project'));
        $this->assertTrue(ProjectManagerAccess::allows($planning, self::PM, 'delivery.project'));
        $this->assertFalse(ProjectManagerAccess::allows($notPm, self::PM, 'delivery.project'));
    }

    public function test_issues_and_planning_routes_are_guarded_and_filtered(): void
    {
        $routes = file_get_contents(base_path('routes/web.php'));

        $this->assertMatchesRegularExpression("/name\('issues\.index'\)->middleware\('menu:delivery\.project'\)/", $routes);
        $this->assertMatchesRegularExpression("/name\('issues\.show'\)->middleware\('menu:delivery\.project'\)/", $routes);
        $this->assertMatchesRegularExpression("/name\('planning\.index'\)->middleware\('menu:delivery\.project'\)/", $routes);
        $this->assertStringContainsString("prefix('planning/{project}')->middleware(['menu:delivery.project', 'project.editable'])", $routes);

        foreach (['DeliveryProjectIssueController', 'DeliveryProjectPlanningController'] as $c) {
            $this->assertStringContainsString('ProjectManagerAccess::listableProjectIds(', file_get_contents(base_path("app/Http/Controllers/{$c}.php")), $c);
        }
    }

    public function test_only_pm_rows_within_their_period_count(): void
    {
        $this->travelTo('2026-12-08 10:00:00');

        \Illuminate\Support\Facades\Schema::create('delivery_projects', function ($t) {
            $t->id();
            $t->unsignedBigInteger('project_manager_id')->nullable();
        });
        \Illuminate\Support\Facades\Schema::create('delivery_project_employee', function ($t) {
            $t->id();
            $t->unsignedBigInteger('delivery_projects_id');
            $t->unsignedBigInteger('employee_id')->nullable();
            $t->string('role')->nullable();
            $t->date('start_date')->nullable();
            $t->date('end_date')->nullable();
        });

        $pm = self::PM;
        \Illuminate\Support\Facades\DB::table('delivery_projects')->insert([
            ['id' => 1, 'project_manager_id' => null], ['id' => 2, 'project_manager_id' => null],
            ['id' => 3, 'project_manager_id' => null], ['id' => 4, 'project_manager_id' => null],
            ['id' => 5, 'project_manager_id' => null], ['id' => 6, 'project_manager_id' => null],
            ['id' => 7, 'project_manager_id' => $pm], // legacy, no pivot row → counts
            ['id' => 8, 'project_manager_id' => $pm], // legacy, but has an expired pivot row → not
        ]);
        \Illuminate\Support\Facades\DB::table('delivery_project_employee')->insert([
            ['delivery_projects_id' => 1, 'employee_id' => $pm, 'role' => 'Project Manager',    'start_date' => '2026-12-01', 'end_date' => null],
            ['delivery_projects_id' => 2, 'employee_id' => $pm, 'role' => 'Project Manager',    'start_date' => '2026-01-01', 'end_date' => '2026-12-08'],
            ['delivery_projects_id' => 3, 'employee_id' => $pm, 'role' => 'Project Manager',    'start_date' => '2026-01-01', 'end_date' => '2026-12-07'],
            ['delivery_projects_id' => 4, 'employee_id' => $pm, 'role' => 'Project Manager',    'start_date' => '2026-12-09', 'end_date' => null],
            ['delivery_projects_id' => 5, 'employee_id' => $pm, 'role' => 'Co Project Manager', 'start_date' => null,         'end_date' => null],
            ['delivery_projects_id' => 6, 'employee_id' => $pm, 'role' => 'Project Manager',    'start_date' => null,         'end_date' => null],
            ['delivery_projects_id' => 8, 'employee_id' => $pm, 'role' => 'Project Manager',    'start_date' => '2025-01-01', 'end_date' => '2025-12-31'],
        ]);

        $ids = ProjectManagerAccess::projectIds($pm, Request::create('/'));
        sort($ids);

        $this->assertSame([1, 2, 6, 7], $ids);
    }

    public function test_view_slugs_follow_the_open_project(): void
    {
        $own   = $this->request('/projects/7', '/projects/{project}');
        $other = $this->request('/projects/8', '/projects/{project}');
        $none  = $this->request('/projects/8', '/projects/{project}', null, []);

        $this->assertEqualsCanonicalizing(ProjectManagerAccess::projectSlugs(), ProjectManagerAccess::viewSlugs($own, self::PM));
        $this->assertEqualsCanonicalizing(ProjectManagerAccess::NAV_SLUGS, ProjectManagerAccess::viewSlugs($other, self::PM));
        $this->assertSame([], ProjectManagerAccess::viewSlugs($none, self::PM));
    }

    public function test_middlewares_and_list_use_the_pm_grant(): void
    {
        foreach (['CheckMenuAccess', 'CheckMenuOrProjectOwner', 'ShareMenuPermissions'] as $mw) {
            $this->assertStringContainsString('ProjectManagerAccess::', file_get_contents(base_path("app/Http/Middleware/{$mw}.php")), $mw);
        }
        $this->assertStringContainsString('listableProjectIds()', file_get_contents(base_path('app/Http/Controllers/DeliveryProjectController.php')));
    }
}
