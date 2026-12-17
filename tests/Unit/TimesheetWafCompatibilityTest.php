<?php

namespace Tests\Unit;

use App\Http\Middleware\DetectAttackPatterns;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Aksi di menu Timesheet tidak boleh terblokir WAF.
 *
 * Ada dua lapis WAF: middleware DetectAttackPatterns (di aplikasi; ship dengan mode 'log'
 * tetapi bisa diganti 'block') dan WAF edge di production yang menolak method DELETE dan PUT
 * (lihat komentar di routes/api.php dan AiAssistantController). Test ini memaksa mode 'block'
 * dan menjalankan request yang dikirim halaman Timesheet, lalu memastikan route Timesheet hanya
 * memakai GET dan POST.
 */
class TimesheetWafCompatibilityTest extends TestCase
{
    private const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';

    /** @return array<string, array{0:string,1:string,2:array,3:?string}> */
    public static function timesheetRequests(): array
    {
        $gps = ['gps_latitude' => -6.2441, 'gps_longitude' => 106.7993, 'gps_accuracy' => 18];
        $common = [
            'employee_id' => 1, 'date' => '2026-11-11', 'start_time' => '08:00', 'end_time' => '12:00',
            'description' => "Workshop & review (go-live) 10/11, 'quote' - user's request; ref #123",
            'notes' => 'Catatan: lihat dokumen http://sharepoint/x',
        ];
        $body = fn (array $b) => json_encode($b);

        return [
            'open page'              => ['GET', '/calendar/timesheets', [], null],
            'list'                   => ['GET', '/api/timesheets', ['start_date' => '2026-10-21', 'end_date' => '2026-11-20'], null],
            'approval list non project' => ['GET', '/api/timesheets/submitted-for-approval', ['status' => 'submitted', 'type_filter' => 'non_project'], null],
            'statistics'             => ['GET', '/api/timesheets/statistics', ['start_date' => '2026-10-21', 'end_date' => '2026-11-20'], null],
            'form context'           => ['GET', '/api/timesheets/project-form-context', ['date' => '2026-11-11', 'exclude_id' => 12], null],
            'my projects'            => ['GET', '/api/timesheets/my-projects', ['include_project_id' => 7], null],
            'my activities'          => ['GET', '/api/timesheets/my-activities/7', ['date' => '2026-11-11'], null],
            'remaining md'           => ['GET', '/api/timesheets/remaining-md', ['ticket_id' => 55], null],
            'valid periods'          => ['GET', '/api/timesheets/valid-periods', [], null],
            'create project'         => ['POST', '/api/timesheets', [], $body($common + $gps + ['delivery_projects_id' => 7, 'activity_id' => 3, 'presence' => 'onsite', 'location' => 'Gedung Pasaraya Blok M, Jl. Iskandarsyah II No. 2, Jakarta Selatan 12160'])],
            'create non project'     => ['POST', '/api/timesheets', [], $body($common + $gps + ['is_non_project' => true, 'presence' => 'remote', 'location' => 'Home'])],
            'create support'         => ['POST', '/api/timesheets', [], $body($common + ['ticket_id' => 55, 'activity_date' => '2026-11-11', 'presence' => 'onsite', 'activity_type' => 'support'])],
            'daily hours'            => ['GET', '/api/timesheets/daily-hours', ['date' => '2026-11-11', 'exclude_id' => 12], null],
            'open claim page'        => ['GET', '/calendar/claim-mandays', ['claim' => 4], null],
            'claim list'             => ['GET', '/api/mandays-claims', [], null],
            'claimable'              => ['GET', '/api/mandays-claims/claimable', [], null],
            'create claim'           => ['POST', '/api/mandays-claims', [], $body(['ticket_id' => 55, 'timesheet_ids' => [1, 2, 3], 'md_consumed' => 1.5, 'notes' => "Workshop & review (go-live) - user's request; ref #123"])],
            'approve claim'          => ['POST', '/api/mandays-claims/4/approve', [], '{}'],
            'reject claim'           => ['POST', '/api/mandays-claims/4/reject', [], $body(['rejection_reason' => 'Jumlah MD tidak sesuai; mohon dipecah per modul (lihat catatan).'])],
            'create office'          => ['POST', '/api/timesheets', [], $body($common + ['activity_type' => 'other', 'presence' => 'remote', 'location' => 'Home'])],
            'update'                 => ['POST', '/api/timesheets/12/update', [], $body($common + $gps + ['is_non_project' => true])],
            'delete (POST)'          => ['POST', '/api/timesheets/12/delete', [], '{}'],
            'submit'                 => ['POST', '/api/timesheets/12/submit', [], '{}'],
            'approve'                => ['POST', '/api/timesheets/12/approve', [], '{}'],
            'reject'                 => ['POST', '/api/timesheets/12/reject', [], $body(['rejection_reason' => 'Jam kerja tidak sesuai jadwal; mohon diperbaiki (lihat catatan).'])],
            'export'                 => ['POST', '/api/timesheets/export', [], $body(['ids' => [1, 2, 3], 'type_filter' => 'non_project'])],
            'late access request'    => ['POST', '/api/periods/exception-requests', [], $body(['period_id' => 5, 'reason' => 'Lupa mengisi karena sedang dinas luar kota'])],
            'back date check'        => ['GET', '/api/timesheets/backdate/check', ['date' => '2026-12-02'], null],
            'back date request'      => ['POST', '/api/timesheets/backdate', [], $body(['dates' => ['2026-12-01', '2026-12-02'], 'delivery_projects_id' => 7, 'notes' => "Forgot to submit, was onsite at client's office (workshop & UAT)."])],
            'back date decision'     => ['POST', '/api/periods/backdate-requests/3/rpmo-decide', [], $body(['decision' => 'approve', 'notes' => 'ok'])],
            'create back dated'      => ['POST', '/api/timesheets', [], $body($common + $gps + ['delivery_projects_id' => 7, 'activity_id' => 3, 'presence' => 'onsite', 'location' => 'Kantor EC', 'is_backdate' => true])],
        ];
    }

    /**
     * @dataProvider timesheetRequests
     */
    public function test_timesheet_request_passes_the_waf_in_block_mode(string $method, string $uri, array $query, ?string $body): void
    {
        config(['security_center.waf.mode' => 'block']);

        $request = Request::create($uri . ($query ? '?' . http_build_query($query) : ''), $method, [], [], [], [
            'HTTP_USER_AGENT' => self::UA,
            'CONTENT_TYPE'    => 'application/json',
            'HTTP_ACCEPT'     => 'application/json',
        ], $body);

        $response = (new DetectAttackPatterns())->handle($request, fn () => response('ok'));

        $this->assertSame(200, $response->getStatusCode(), "$method $uri was blocked by the WAF");
    }

    public function test_timesheet_routes_only_use_get_and_post(): void
    {
        $offenders = [];
        foreach (Route::getRoutes() as $route) {
            if (!str_contains($route->uri(), 'timesheets') && !str_contains($route->uri(), 'mandays-claims')) {
                continue;
            }
            foreach ($route->methods() as $method) {
                if (in_array($method, ['PUT', 'PATCH', 'DELETE'], true)) {
                    $offenders[] = "$method {$route->uri()}";
                }
            }
        }

        $this->assertSame([], $offenders, 'The production edge WAF rejects PUT and DELETE: use POST variants.');
    }

    /** The late access decision (RPMO Periods page) has POST variants next to the PATCH routes. */
    public function test_late_access_decisions_have_post_routes(): void
    {
        foreach (['head-decide', 'rpmo-decide'] as $action) {
            $route = Route::getRoutes()->match(Request::create("/api/periods/exception-requests/1/{$action}", 'POST'));
            $this->assertContains('POST', $route->methods(), "POST {$action} route is missing");
        }

        $this->assertDoesNotMatchRegularExpression(
            "/fetch\(url,\s*\{\s*method:\s*'PATCH'/",
            file_get_contents(base_path('resources/views/rpmo/periods/index.blade.php')),
            'RPMO Periods sends PATCH for the late access decision'
        );
    }

    public function test_timesheet_page_scripts_do_not_send_blocked_verbs(): void
    {
        $sources = [
            base_path('public/js/calendar-timesheets.js'),
            base_path('public/js/calendar-claim-mandays.js'),
            base_path('resources/views/calendar/claim-mandays.blade.php'),
            base_path('resources/views/calendar/timesheets.blade.php'),
            base_path('resources/views/calendar/partials/timesheet-detail-panel.blade.php'),
        ];

        foreach ($sources as $file) {
            $this->assertDoesNotMatchRegularExpression(
                "/method:\s*['\"](PUT|PATCH|DELETE)['\"]/i",
                file_get_contents($file),
                basename($file) . ' sends a verb the edge WAF blocks'
            );
        }
    }

    /** Every list layout (Support, Project, approval, own) opens the Detail window from its rows. */
    public function test_a_click_on_any_timesheet_row_opens_the_detail_window(): void
    {
        $js    = file_get_contents(base_path('public/js/calendar-timesheets.js'));
        $blade = file_get_contents(base_path('resources/views/calendar/partials/timesheet-detail-panel.blade.php'));

        $this->assertSame(4, substr_count($js, 'onclick="onTimesheetRowClick(event, '));
        $this->assertStringContainsString('openTsDetailPanel(id);', $js);
        $this->assertStringContainsString('id="tsDetailPanel" role="dialog"', $blade);
        // The own list keeps a way to the form now that a row no longer opens it directly.
        $this->assertStringContainsString('onclick="tsDetailEdit()"', $blade);
    }

    /** Neither the Detail window nor the right-click menu deletes; a Draft is deleted with its checkbox. */
    public function test_only_the_list_checkbox_deletes_a_timesheet(): void
    {
        $blade = file_get_contents(base_path('resources/views/calendar/partials/timesheet-detail-panel.blade.php'));
        $page  = file_get_contents(base_path('resources/views/calendar/timesheets.blade.php'));
        $js    = file_get_contents(base_path('public/js/calendar-timesheets.js'));

        $this->assertDoesNotMatchRegularExpression('/delete/i', $blade);
        $this->assertStringContainsString('id="btnBulkDelete"', $page);
        $this->assertStringContainsString("btnDelete.classList.toggle('hidden', !hasDraft)", $js);
    }

    public function test_support_list_uses_claim_wording_and_the_period_column(): void
    {
        $js    = file_get_contents(base_path('public/js/calendar-timesheets.js'));
        $blade = file_get_contents(base_path('resources/views/calendar/timesheets.blade.php'));

        foreach (['Not claimed', 'Claim pending', 'Claimed'] as $label) {
            $this->assertStringContainsString($label, $js);
            $this->assertStringContainsString($label, $blade, 'the static Support header must match the JS one');
        }

        // Month and Year were replaced by the claim period; the old filters must not come back.
        foreach (['colFilterTsMonth', 'colFilterTsYear'] as $gone) {
            $this->assertStringNotContainsString($gone, $js);
            $this->assertStringNotContainsString($gone, $blade);
        }
        $this->assertStringContainsString('colFilterTsPeriod', $js);
        $this->assertStringContainsString('colFilterTsPeriod', $blade);

        foreach (['Ticket Description', 'Work Description'] as $header) {
            $this->assertStringContainsString($header, $js);
            $this->assertStringContainsString($header, $blade);
        }
    }
}
