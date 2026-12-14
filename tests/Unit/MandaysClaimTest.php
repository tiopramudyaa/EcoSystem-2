<?php

namespace Tests\Unit;

use App\Enums\RoleId;
use App\Exceptions\MandaysClaimException;
use App\Http\Controllers\MandaysClaimController;
use App\Http\Controllers\TimesheetController;
use App\Models\MandaysClaim;
use App\Models\Timesheet;
use App\Services\MandaysClaimService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Timesheet (work log) and Claim Mandays (the MD claim) for Support.
 * Today is frozen on Friday 4 December 2026; the December 2026 period (21 Nov - 20 Dec) is open.
 */
class MandaysClaimTest extends TestCase
{
    private const EMPLOYEE = 30;
    private const OTHER    = 31;
    private const HEAD     = 40;

    private const TICKET       = 100;
    private const OTHER_TICKET = 101;

    private MandaysClaimService $claims;

    protected function setUp(): void
    {
        parent::setUp();

        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not available.');
        }
        // Drops and creates tables: never run against a real database.
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Runs only on the SQLite test database.');
        }

        Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00', 'Asia/Jakarta'));

        $this->createTables();
        $this->seedData();

        $this->claims = app(MandaysClaimService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── quota, consumed, remaining ────────────────────────────────────────────

    public function test_remaining_counts_submitted_and_approved_claims_but_not_rejected(): void
    {
        $a = $this->makeClaim(2.0);
        $b = $this->makeClaim(1.5);

        $this->assertSame(5.0, $this->claims->quota(self::TICKET, self::EMPLOYEE));
        $this->assertSame(3.5, $this->claims->consumed(self::TICKET, self::EMPLOYEE));
        $this->assertSame(1.5, $this->claims->remaining(self::TICKET, self::EMPLOYEE));

        $this->claims->approve($a, self::HEAD);
        $this->assertSame(1.5, $this->claims->remaining(self::TICKET, self::EMPLOYEE), 'approved still counts');

        $this->claims->reject($b, 'Wrong ticket');
        $this->assertSame(3.0, $this->claims->remaining(self::TICKET, self::EMPLOYEE), 'rejected gives the MD back');
    }

    public function test_quota_is_per_employee_and_ticket(): void
    {
        $this->assertNull($this->claims->quota(self::OTHER_TICKET, self::EMPLOYEE));
        $this->assertSame(3.0, $this->claims->quota(self::TICKET, self::OTHER));
        $this->assertNull($this->claims->quota(self::TICKET, self::HEAD));
    }

    // ── creating a claim ──────────────────────────────────────────────────────

    public function test_md_may_be_higher_than_the_days_of_the_selected_timesheets(): void
    {
        // 2 hours = 0.25 day, but 1.5 MD are claimed.
        $ts = $this->makeEntry('2026-12-01', '09:00', '11:00');

        $claim = $this->claims->create(self::EMPLOYEE, self::TICKET, [$ts->id], 1.5, 'Long call');

        $this->assertSame('submitted', $claim->status);
        $this->assertSame(1.5, (float) $claim->md_consumed);
        $this->assertSame(0.25, MandaysClaimService::totalDays($claim->timesheets));
        $this->assertSame('submitted', $ts->fresh()->status);
        $this->assertSame([2026, 12], [(int) $ts->fresh()->period_year, (int) $ts->fresh()->period_month]);
        $this->assertSame('2026-12-04', $claim->submit_date->toDateString());
    }

    public function test_days_are_the_duration_divided_by_eight_hours(): void
    {
        $this->assertSame(1.0, MandaysClaim::daysFor(480));
        $this->assertSame(0.5, MandaysClaim::daysFor(240));
        $this->assertSame(2.0, MandaysClaim::daysFor(960));
    }

    public function test_md_above_remaining_is_refused(): void
    {
        $ts = $this->makeEntry('2026-12-01', '09:00', '17:00');

        $this->assertRefused('exceeds the remaining quota', fn () => $this->claims->create(self::EMPLOYEE, self::TICKET, [$ts->id], 5.01, null));
        $this->assertSame(0, MandaysClaim::count());
        $this->assertSame('draft', $ts->fresh()->status);

        $this->claims->create(self::EMPLOYEE, self::TICKET, [$ts->id], 5.0, null);
        $this->assertSame(0.0, $this->claims->remaining(self::TICKET, self::EMPLOYEE));
    }

    public function test_second_claim_is_checked_against_what_is_left(): void
    {
        $first  = $this->makeEntry('2026-12-01', '09:00', '17:00');
        $second = $this->makeEntry('2026-12-02', '09:00', '17:00');

        $this->claims->create(self::EMPLOYEE, self::TICKET, [$first->id], 4.0, null);

        $this->assertRefused('Remaining is 1', fn () => $this->claims->create(self::EMPLOYEE, self::TICKET, [$second->id], 1.5, null));
    }

    public function test_a_claim_needs_a_positive_md_and_at_least_one_timesheet(): void
    {
        $ts = $this->makeEntry('2026-12-01', '09:00', '17:00');

        $this->assertRefused('at least one timesheet', fn () => $this->claims->create(self::EMPLOYEE, self::TICKET, [], 1.0, null));
        $this->assertRefused('greater than 0', fn () => $this->claims->create(self::EMPLOYEE, self::TICKET, [$ts->id], 0.0, null));
    }

    public function test_needs_an_approved_quota_on_the_ticket(): void
    {
        $ts = $this->makeEntry('2026-12-01', '09:00', '17:00', self::OTHER_TICKET);

        $this->assertRefused('No approved mandays', fn () => $this->claims->create(self::EMPLOYEE, self::OTHER_TICKET, [$ts->id], 1.0, null));
    }

    public function test_timesheets_must_be_own_support_entries_of_the_same_ticket_and_unclaimed(): void
    {
        $mine      = $this->makeEntry('2026-12-01', '09:00', '12:00');
        $theirs    = $this->makeEntry('2026-12-01', '13:00', '16:00', self::TICKET, self::OTHER);
        $elsewhere = $this->makeEntry('2026-12-02', '09:00', '12:00', self::OTHER_TICKET);
        $project   = Timesheet::create($this->entryAttributes('2026-12-03', '09:00', '12:00', self::TICKET) + [
            'delivery_projects_id' => 7, 'ticket_id' => null,
        ]);

        $this->assertRefused('own timesheets', fn () => $this->claims->create(self::EMPLOYEE, self::TICKET, [$mine->id, $theirs->id], 1.0, null));
        $this->assertRefused('Support timesheets of the chosen ticket', fn () => $this->claims->create(self::EMPLOYEE, self::TICKET, [$mine->id, $elsewhere->id], 1.0, null));
        $this->assertRefused('Support timesheets of the chosen ticket', fn () => $this->claims->create(self::EMPLOYEE, self::TICKET, [$mine->id, $project->id], 1.0, null));
        $this->assertRefused('no longer exist', fn () => $this->claims->create(self::EMPLOYEE, self::TICKET, [$mine->id, 99999], 1.0, null));

        $this->claims->create(self::EMPLOYEE, self::TICKET, [$mine->id], 1.0, null);
        $this->assertRefused('already claimed', fn () => $this->claims->create(self::EMPLOYEE, self::TICKET, [$mine->id], 1.0, null));
        $this->assertSame(1, MandaysClaim::count());
    }

    public function test_project_subarea_may_claim_at_most_one_md_per_claim(): void
    {
        DB::table('employee_basic_data')->insert(['employee_id' => self::EMPLOYEE, 'personnel_subarea' => 'Project']);
        $ts = $this->makeEntry('2026-12-01', '09:00', '17:00');

        $this->assertRefused('maximum of 1 MD per claim', fn () => $this->claims->create(self::EMPLOYEE, self::TICKET, [$ts->id], 1.5, null));
        $this->assertSame('submitted', $this->claims->create(self::EMPLOYEE, self::TICKET, [$ts->id], 1.0, null)->status);
    }

    // ── period gate on the submit date ────────────────────────────────────────

    public function test_period_gate_applies_to_the_submit_date_and_admin_roles_skip_it(): void
    {
        DB::table('reporting_periods')->where('month', 12)->update(['global_status' => 'closed', 'support_status' => 'closed']);
        $ts = $this->makeEntry('2026-12-01', '09:00', '17:00');

        $this->assertRefused('', fn () => $this->claims->create(self::EMPLOYEE, self::TICKET, [$ts->id], 1.0, null));
        $this->assertSame(0, MandaysClaim::count());

        $claim = $this->claims->create(self::EMPLOYEE, self::TICKET, [$ts->id], 1.0, null, true);
        $this->assertSame('submitted', $claim->status);
    }

    public function test_the_work_log_itself_has_no_period_gate(): void
    {
        DB::table('reporting_periods')->where('month', 12)->update(['global_status' => 'closed', 'support_status' => 'closed']);

        $response = $this->saveSupport(['activity_date' => '2026-11-02']);

        $this->assertSame(201, $response->getStatusCode(), $response->getContent());
        $entry = Timesheet::first();
        $this->assertSame('2026-11-02', $entry->date->toDateString());
        $this->assertSame('2026-11-02', $entry->activity_date->toDateString());
        $this->assertNull($entry->md_consumed);
        $this->assertSame('draft', $entry->status);
    }

    // ── approve and reject ────────────────────────────────────────────────────

    public function test_approve_marks_the_claim_and_every_timesheet_approved(): void
    {
        $claim = $this->makeClaim(2.0, 2);

        $approved = $this->claims->approve($claim, self::HEAD);

        $this->assertSame('approved', $approved->status);
        $this->assertSame(self::HEAD, (int) $approved->approved_by);
        $this->assertNotNull($approved->approved_at);
        $this->assertSame(['approved', 'approved'], $approved->timesheets->pluck('status')->all());
        $this->assertRefused('Only submitted claims', fn () => $this->claims->approve($approved, self::HEAD));
        $this->assertRefused('Only submitted claims', fn () => $this->claims->reject($approved, 'late'));
    }

    public function test_approve_checks_the_quota_again(): void
    {
        $claim = $this->makeClaim(3.0);
        DB::table('consultant_mandays_detail')->update(['approved_mandays' => 2.0]);

        $this->assertRefused('Cannot approve', fn () => $this->claims->approve($claim, self::HEAD));
        $this->assertSame('submitted', $claim->fresh()->status);
    }

    public function test_reject_releases_the_timesheets_for_a_new_claim(): void
    {
        $claim = $this->makeClaim(2.0, 2);
        $ids   = $claim->timesheets->pluck('id')->all();

        $rejected = $this->claims->reject($claim, 'Please split per module');

        $this->assertSame('rejected', $rejected->status);
        $this->assertSame('Please split per module', $rejected->rejection_reason);
        $this->assertSame(['draft', 'draft'], Timesheet::whereIn('id', $ids)->orderBy('id')->pluck('status')->all());

        $again = $this->claims->create(self::EMPLOYEE, self::TICKET, $ids, 2.0, null);
        $this->assertSame('submitted', $again->status);
        $this->assertSame(2, MandaysClaim::count(), 'the rejected claim stays as history');
    }

    public function test_list_says_why_an_entry_is_back_to_not_claimed_after_a_rejected_claim(): void
    {
        $claim = $this->makeClaim(2.0, 2);
        $ids   = $claim->timesheets->pluck('id')->all();
        $this->claims->reject($claim, 'Please split per module');

        $this->actingAsEmployee(self::EMPLOYEE);
        $rows = collect(app(TimesheetController::class)->index(Request::create('/api/timesheets', 'GET'))->getData()->data)->keyBy('id');

        foreach ($ids as $id) {
            $this->assertSame('draft', $rows[$id]->status);
            $this->assertNull($rows[$id]->claim_id);
            $this->assertSame($claim->id, $rows[$id]->returned_claim_id);
            $this->assertSame('Please split per module', $rows[$id]->returned_reason);
        }

        // Claimed again: the entries leave the "returned" state and point at the live claim.
        $again = $this->claims->create(self::EMPLOYEE, self::TICKET, $ids, 2.0, null);
        $rows  = collect(app(TimesheetController::class)->index(Request::create('/api/timesheets', 'GET'))->getData()->data)->keyBy('id');

        foreach ($ids as $id) {
            $this->assertSame($again->id, $rows[$id]->claim_id);
            $this->assertNull($rows[$id]->returned_claim_id);
        }
    }

    // ── 16 hours per activity date ────────────────────────────────────────────

    public function test_exactly_sixteen_hours_on_one_date_is_allowed_and_one_more_minute_is_not(): void
    {
        $this->assertSame(201, $this->saveSupport(['start_time' => '00:00', 'end_time' => '10:00'])->getStatusCode());
        $this->assertSame(201, $this->saveSupport(['start_time' => '10:00', 'end_time' => '16:00'])->getStatusCode(), '10h + 6h = 16h');

        $over = $this->saveSupport(['start_time' => '16:00', 'end_time' => '16:01']);
        $this->assertSame(422, $over->getStatusCode());
        $this->assertStringContainsString('cannot exceed 16 hours', $over->getData()->message);
        $this->assertStringContainsString('at most 0h 00m more', $over->getData()->message);
        $this->assertSame(2, Timesheet::count());

        $nextDay = $this->saveSupport(['activity_date' => '2026-12-02', 'start_time' => '08:00', 'end_time' => '18:00']);
        $this->assertSame(201, $nextDay->getStatusCode(), 'the cap is per activity date');
    }

    public function test_entries_of_other_types_count_towards_the_cap_but_rejected_and_deleted_do_not(): void
    {
        Timesheet::create(['date' => '2026-12-03', 'employee_id' => self::EMPLOYEE, 'delivery_projects_id' => 7,
            'start_time' => '08:00', 'end_time' => '16:00', 'status' => 'draft', 'description' => 'Project work']);
        Timesheet::create(['date' => '2026-12-03', 'employee_id' => self::EMPLOYEE, 'ticket_id' => self::TICKET,
            'activity_date' => '2026-12-03', 'start_time' => '16:00', 'end_time' => '20:00', 'status' => 'rejected', 'description' => 'Rejected']);
        Timesheet::create(['date' => '2026-12-03', 'employee_id' => self::EMPLOYEE, 'ticket_id' => self::TICKET,
            'activity_date' => '2026-12-03', 'start_time' => '20:00', 'end_time' => '23:00', 'status' => 'draft', 'description' => 'Deleted'])->delete();

        // 8h project counts; the rejected 4h and the deleted 3h do not: 8h + 8h = 16h is fine.
        $this->assertSame(201, $this->saveSupport(['activity_date' => '2026-12-03', 'start_time' => '00:00', 'end_time' => '08:00'])->getStatusCode());

        $over = $this->saveSupport(['activity_date' => '2026-12-03', 'start_time' => '09:00', 'end_time' => '09:30']);
        $this->assertSame(422, $over->getStatusCode());
    }

    public function test_editing_an_entry_does_not_count_it_twice(): void
    {
        $this->saveSupport(['start_time' => '00:00', 'end_time' => '16:00']);
        $entry = Timesheet::first();

        $response = $this->updateSupport($entry->id, ['start_time' => '00:00', 'end_time' => '16:00', 'description' => 'edited']);

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertSame('edited', $entry->fresh()->description);
    }

    public function test_activity_date_cannot_be_in_the_future(): void
    {
        $response = $this->saveSupport(['activity_date' => '2026-12-05']);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(0, Timesheet::count());
    }

    public function test_daily_hours_endpoint_reports_what_is_already_logged(): void
    {
        $this->saveSupport(['start_time' => '08:00', 'end_time' => '12:30']);
        $this->actingAsEmployee(self::EMPLOYEE);

        $data = app(TimesheetController::class)
            ->dailyHours(Request::create('/api/timesheets/daily-hours', 'GET', ['date' => '2026-12-03']))
            ->getData()->data;

        $this->assertSame(270, $data->logged_minutes);
        $this->assertSame(960, $data->max_minutes);
    }

    // ── Support entries leave the old submit / approve path ───────────────────

    public function test_support_entries_cannot_be_submitted_one_by_one(): void
    {
        $this->saveSupport([]);
        $entry = Timesheet::first();

        $this->actingAsEmployee(self::EMPLOYEE);
        $response = app(TimesheetController::class)->submit($entry->id);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertStringContainsString('Claim Mandays', $response->getData()->message);
        $this->assertSame('draft', $entry->fresh()->status);
    }

    public function test_support_entries_cannot_be_approved_or_rejected_one_by_one(): void
    {
        $claim = $this->makeClaim(1.0);
        $id    = $claim->timesheets->first()->id;

        $this->actingAsEmployee(self::HEAD);
        $controller = app(TimesheetController::class);

        $approve = $controller->approve(Request::create("/api/timesheets/{$id}/approve", 'POST'), $id);
        $reject  = $controller->reject(Request::create("/api/timesheets/{$id}/reject", 'POST', ['rejection_reason' => 'no']), $id);

        $this->assertSame(422, $approve->getStatusCode());
        $this->assertSame(422, $reject->getStatusCode());
        $this->assertSame('submitted', Timesheet::find($id)->status);
    }

    public function test_an_entry_in_a_live_claim_cannot_be_deleted_but_a_draft_can(): void
    {
        $draft = $this->makeEntry('2026-12-02', '09:00', '10:00');
        $claim = $this->makeClaim(1.0);
        $held  = $claim->timesheets->first();

        $this->actingAsEmployee(self::EMPLOYEE);
        $controller = app(TimesheetController::class);

        $this->assertSame(403, $controller->destroy($held->id)->getStatusCode());
        $this->assertNotNull(Timesheet::find($held->id));

        $this->assertSame(200, $controller->destroy($draft->id)->getStatusCode());
        $this->assertNull(Timesheet::find($draft->id));

        // After a rejection the entry is a draft again and may be deleted.
        $this->claims->reject($claim, 'no');
        $this->assertSame(200, $controller->destroy($held->id)->getStatusCode());
    }

    // ── controller: permissions ───────────────────────────────────────────────

    public function test_controller_creates_a_claim_for_the_signed_in_employee_only(): void
    {
        $ts = $this->makeEntry('2026-12-01', '09:00', '17:00');

        $this->actingAsEmployee(self::OTHER);
        $denied = app(MandaysClaimController::class)->store($this->claimRequest([$ts->id], 1.0));
        $this->assertSame(403, $denied->getStatusCode(), 'OTHER has no claim-mandays.create');

        $this->actingAsEmployee(self::EMPLOYEE);
        $ok = app(MandaysClaimController::class)->store($this->claimRequest([$ts->id], 1.0));
        $this->assertSame(201, $ok->getStatusCode(), $ok->getContent());
        $this->assertSame('submitted', $ok->getData()->data->status);
        $this->assertSame(1, DB::table('notifications')->where('type', 'mandays_claim_submitted')->where('employee_id', self::HEAD)->count());
    }

    public function test_only_an_approver_may_approve_and_reject_needs_a_reason(): void
    {
        $claim = $this->makeClaim(1.0);
        $controller = app(MandaysClaimController::class);

        $this->actingAsEmployee(self::EMPLOYEE);
        $this->assertSame(403, $controller->approve($claim->id)->getStatusCode(), 'no self approval without the approve permission');

        $this->actingAsEmployee(self::HEAD);
        try {
            $controller->reject(Request::create('/x', 'POST', ['rejection_reason' => '']), $claim->id);
            $this->fail('A reason is required');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('rejection_reason', $e->errors());
        }

        $this->assertSame(200, $controller->approve($claim->id)->getStatusCode());
        $this->assertSame(1, DB::table('notifications')->where('type', 'mandays_claim_approved')->where('employee_id', self::EMPLOYEE)->count());
    }

    public function test_list_shows_own_claims_to_employees_and_everything_to_approvers(): void
    {
        $this->makeClaim(1.0);
        $this->makeClaimFor(self::OTHER, 1.0);
        $controller = app(MandaysClaimController::class);

        $this->actingAsEmployee(self::EMPLOYEE);
        $mine = $controller->index()->getData();
        $this->assertCount(1, $mine->data);
        $this->assertFalse($mine->meta->is_approver);
        $this->assertTrue($mine->meta->can_create);

        $this->actingAsEmployee(self::HEAD);
        $all = $controller->index()->getData();
        $this->assertCount(2, $all->data);
        $this->assertTrue($all->meta->is_approver);
    }

    public function test_an_employee_cannot_open_somebody_elses_claim(): void
    {
        $theirs = $this->makeClaimFor(self::OTHER, 1.0);

        $this->actingAsEmployee(self::EMPLOYEE);
        $this->assertSame(403, app(MandaysClaimController::class)->show($theirs->id)->getStatusCode());
    }

    // ── reports: MD per timesheet ─────────────────────────────────────────────

    public function test_claim_md_is_split_over_the_timesheets_by_duration(): void
    {
        $short = $this->makeEntry('2026-12-01', '09:00', '11:00');   // 2h
        $long  = $this->makeEntry('2026-12-02', '09:00', '15:00');   // 6h
        $this->claims->create(self::EMPLOYEE, self::TICKET, [$short->id, $long->id], 2.0, null);

        $shares = $this->claims->claimShares([$short->id, $long->id]);

        $this->assertSame(0.5, $shares[$short->id]['md']);
        $this->assertSame(1.5, $shares[$long->id]['md']);
        $this->assertSame(2.0, round(array_sum(array_column($shares, 'md')), 2));

        $sql = MandaysClaimService::mdSqlExpression('timesheets');
        $this->assertSame(2.0, round((float) DB::table('timesheets')->selectRaw("SUM({$sql}) as md")->value('md'), 2));
    }

    public function test_a_rejected_claim_stops_counting_in_reports(): void
    {
        $claim = $this->makeClaim(2.0);
        $id    = $claim->timesheets->first()->id;
        $this->claims->reject($claim, 'no');

        $this->assertSame([], $this->claims->claimShares([$id]));
    }

    // ── helpers ───────────────────────────────────────────────────────────────

    private function assertRefused(string $needle, callable $action): void
    {
        try {
            $action();
            $this->fail("Expected refusal containing: {$needle}");
        } catch (MandaysClaimException $e) {
            $this->assertStringContainsString($needle, $e->getMessage());
        }
    }

    // ── Paged list: GET /api/timesheets?page=N (server-side filters, sort and counts) ──────────

    private function pagedList(array $query): object
    {
        return app(TimesheetController::class)->index(Request::create('/api/timesheets', 'GET', $query))->getData();
    }

    /** Ids of every row the paged list returns for these filters, walking all its pages. */
    private function pagedIds(array $query, int $perPage = 2): array
    {
        $ids = [];
        $page = 1;
        do {
            $r = $this->pagedList($query + ['page' => $page, 'per_page' => $perPage]);
            foreach ($r->data as $row) {
                $ids[] = $row->id;
            }
            $page++;
        } while ($page <= $r->meta->last_page);

        return $ids;
    }

    public function test_paged_list_returns_the_same_rows_as_the_full_list_one_page_at_a_time(): void
    {
        foreach (['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-03', '2026-12-04'] as $i => $date) {
            $this->makeEntry($date, sprintf('%02d:00', 8 + $i), sprintf('%02d:30', 8 + $i));
        }
        $this->actingAsEmployee(self::EMPLOYEE);

        $full = collect(app(TimesheetController::class)->index(Request::create('/api/timesheets', 'GET'))->getData()->data);
        $page1 = $this->pagedList(['page' => 1, 'per_page' => 2]);

        $this->assertSame(['page' => 1, 'per_page' => 2, 'total' => 5, 'last_page' => 3], (array) $page1->meta);
        $this->assertCount(2, $page1->data);
        // Newest date first; the two entries of one date come newest first (the full list leaves that tie unspecified).
        $this->assertSame([5, 4, 3, 2, 1], $this->pagedIds([]), 'pages joined, in order');
        $this->assertEqualsCanonicalizing($full->pluck('id')->all(), $this->pagedIds([]), 'the same rows as the full list');
        $this->assertSame(
            json_encode($full->firstWhere('id', 5)),
            json_encode($page1->data[0]),
            'a row has the same shape and values in both modes'
        );

        // Past the end clamps to the last page; per_page is capped.
        $last = $this->pagedList(['page' => 99, 'per_page' => 2]);
        $this->assertSame(3, $last->meta->page);
        $this->assertCount(1, $last->data);
        $this->assertSame(500, $this->pagedList(['page' => 1, 'per_page' => 99999])->meta->per_page);
        $this->assertSame(1, $this->pagedList(['page' => 0, 'per_page' => 0])->meta->per_page);

        // Without `page` nothing changed: the whole list comes back and no meta.
        $this->assertCount(5, $full);
        $this->assertObjectNotHasProperty('meta', app(TimesheetController::class)->index(Request::create('/api/timesheets', 'GET'))->getData());
    }

    public function test_paged_list_only_shows_what_the_user_may_see(): void
    {
        $mine = $this->makeEntry('2026-12-01', '08:00', '09:00');
        $this->makeEntry('2026-12-01', '08:00', '09:00', self::TICKET, self::OTHER);

        $this->actingAsEmployee(self::EMPLOYEE);
        $this->assertSame([$mine->id], $this->pagedIds([]));
        $this->assertSame(1, $this->pagedList(['page' => 1])->stats->all->total, 'counts are over the visible rows only');

        $this->actingAsEmployee(self::HEAD);   // may approve Support: sees every Support entry
        $this->assertCount(2, $this->pagedIds([]));
    }

    public function test_paged_list_applies_the_screen_filters_on_the_server(): void
    {
        Schema::dropIfExists('delivery_projects');
        Schema::create('delivery_projects', function ($t) {
            $t->id();
            $t->string('name');
            $t->float('location_latitude')->nullable();
            $t->float('location_longitude')->nullable();
        });
        DB::table('delivery_projects')->insert(['id' => 7, 'name' => 'Alpha Rollout']);
        DB::table('employee_basic_data')->insert([
            ['employee_id' => self::EMPLOYEE, 'first_name' => 'Rina', 'last_name' => 'Wulandari'],
            ['employee_id' => self::OTHER, 'first_name' => 'Budi', 'last_name' => 'Santoso'],
        ]);
        DB::table('ticket')->where('ticket_id', self::TICKET)->update(['ticket_number' => '#26070113']);
        DB::table('ticket')->where('ticket_id', self::OTHER_TICKET)->update(['ticket_number' => '#8000003896']);

        $a = $this->makeEntry('2026-12-01', '08:00', '09:00');
        $b = $this->makeEntry('2026-12-02', '08:00', '09:00', self::OTHER_TICKET);
        $c = $this->makeEntry('2026-12-03', '08:00', '09:00', self::TICKET, self::OTHER);
        $a->update(['description' => 'Fix 50% discount', 'status' => 'approved']);
        $b->update(['description' => 'Fix 50x discount']);
        $c->update(['description' => 'Reconcile!', 'activity_type' => 'meeting']);
        $office = Timesheet::create(['employee_id' => self::EMPLOYEE, 'date' => '2026-12-04', 'description' => 'Admin', 'status' => 'draft', 'presence' => 'remote']);
        $project = Timesheet::create(['employee_id' => self::EMPLOYEE, 'delivery_projects_id' => 7, 'date' => '2026-12-04', 'status' => 'draft', 'presence' => 'remote']);
        $np = Timesheet::create(['employee_id' => self::EMPLOYEE, 'is_non_project' => true, 'date' => '2026-12-04', 'status' => 'draft', 'presence' => 'remote']);

        $this->actingAsEmployee(self::HEAD);
        $all = fn (array $q) => $this->pagedIds($q, 50);


        // Type tabs
        $this->assertEqualsCanonicalizing([$a->id, $b->id, $c->id], $all(['f_type' => 'support']));
        // (Project, Non Project and Office entries are the employee's own: the Support head does not see them)
        $this->assertSame([], $all(['f_type' => 'project']));

        // Status: stat card and Status column both apply; together they must both hold
        $this->assertSame([$a->id], $all(['f_type' => 'support', 'f_status' => 'approved']));
        $this->assertSame([], $all(['f_type' => 'support', 'f_card_status' => 'approved', 'f_status' => 'draft']));

        // Text filters ignore case and surrounding spaces; % _ ! are plain characters, not wildcards
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $all(['f_employee' => '  rINA ']));
        $this->assertSame([$c->id], $all(['f_employee' => 'santoso']));
        $this->assertSame([$b->id], $all(['f_ticket' => '8000003896']));
        $this->assertSame([$a->id], $all(['f_activity' => '50%']));
        $this->assertSame([$c->id], $all(['f_activity' => 'MEET']));
        $this->assertSame([$c->id], $all(['f_activity' => 'e!']));
        $this->assertSame([], $all(['f_activity' => '5_%']), 'no wildcard matching');

        // Date range on the entry date
        $this->assertSame([$b->id, $c->id], $all(['f_type' => 'support', 'f_date_from' => '2026-12-02', 'f_date_to' => '2026-12-03', 'sort' => 'date', 'dir' => 'asc']));
        $this->assertSame([$c->id, $b->id], $all(['f_type' => 'support', 'f_date_from' => '2026-12-02', 'f_date_to' => '2026-12-03', 'sort' => 'date', 'dir' => 'desc']));

        // Sort by employee name (Budi before Rina), newest first inside a name
        $this->assertSame([$c->id, $b->id, $a->id], $all(['f_type' => 'support', 'sort' => 'employee', 'dir' => 'asc']));
        $this->assertSame([$b->id, $a->id, $c->id], $all(['f_type' => 'support', 'sort' => 'employee', 'dir' => 'desc']));

        $this->actingAsEmployee(self::EMPLOYEE);
        $this->assertSame([$project->id], $all(['f_type' => 'project']));
        $this->assertSame([$project->id], $all(['f_project' => 'ROLL']));
        $this->assertSame([], $all(['f_project' => 'zzz']));
        $this->assertSame([$np->id], $all(['f_type' => 'non_project']));
        $this->assertSame([$office->id], $all(['f_type' => 'office']));
        $this->actingAsEmployee(self::HEAD);

        // A page of a filtered list counts the filtered rows
        $r = $this->pagedList(['f_type' => 'support', 'page' => 1, 'per_page' => 2]);
        $this->assertSame(3, $r->meta->total);
        $this->assertSame(2, $r->meta->last_page);
    }

    public function test_paged_list_counts_and_periods_cover_the_whole_range_not_the_page_or_the_filters(): void
    {
        $claimed = $this->makeClaim(1.0, 2);   // two entries in a live (submitted) claim
        $draft   = $this->makeEntry('2026-12-02', '08:00', '09:00');
        Timesheet::whereIn('id', $claimed->timesheets->pluck('id'))->update(['period_year' => 2026, 'period_month' => 11]);
        Timesheet::whereKey($draft->id)->update(['period_year' => 2026, 'period_month' => 12]);

        $this->actingAsEmployee(self::EMPLOYEE);
        $r = $this->pagedList(['page' => 1, 'per_page' => 1, 'f_status' => 'draft']);

        $this->assertSame(1, $r->meta->total, 'the filter narrows the rows');
        $this->assertSame(3, $r->stats->all->total, 'but the cards still count the whole range');
        $this->assertSame(1, $r->stats->all->draft);
        $this->assertSame(2, $r->stats->all->submitted);
        $this->assertSame(3, $r->stats->support->total);
        // Only entries that sit in a live claim have a claim period; the draft does not.
        $this->assertSame([['year' => 2026, 'month' => 11]], json_decode(json_encode($r->periods), true));
        $this->assertCount(2, $this->pagedIds(['f_period' => '2026-11']));
        $this->assertSame([], $this->pagedIds(['f_period' => '2026-12']));
        $this->assertSame([], $this->pagedIds(['f_period' => 'nonsense']));

        // A base date range narrows the cards too (they follow the range, as before).
        $range = ['start_date' => '2026-12-02', 'end_date' => '2026-12-03'];
        $legacy = app(TimesheetController::class)->index(Request::create('/api/timesheets', 'GET', $range))->getData()->data;
        $this->assertSame(count($legacy), $this->pagedList(['page' => 1] + $range)->stats->all->total);
        $this->assertLessThan(3, count($legacy));
    }

    public function test_export_can_take_the_screen_filters_instead_of_a_list_of_ids(): void
    {
        $this->makeEntry('2026-12-01', '08:00', '09:00', self::TICKET, self::OTHER);
        $this->makeEntry('2026-12-02', '08:00', '09:00');
        $this->makeEntry('2026-12-03', '08:00', '09:00');

        $this->actingAsEmployee(self::HEAD);
        $response = app(TimesheetController::class)->exportToExcel(Request::create('/api/timesheets/export', 'POST', [
            'type_filter' => '', 'list' => ['f_type' => 'support', 'f_date_from' => '2026-12-02'],
        ]));
        $this->assertSame(200, $response->getStatusCode());

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(TimesheetController::class)->exportToExcel(Request::create('/api/timesheets/export', 'POST', [
            'type_filter' => '', 'list' => ['f_type' => 'project'],
        ]));
    }

    private function claimRequest(array $ids, float $md): Request
    {
        return Request::create('/api/mandays-claims', 'POST', [
            'ticket_id' => self::TICKET, 'timesheet_ids' => $ids, 'md_consumed' => $md,
        ]);
    }

    private function actingAsEmployee(int $id): void
    {
        $roles = DB::table('employee_role_assignment')->where('employee_id', $id)->pluck('role_id')->map(fn ($v) => (int) $v)->all();
        session(['user' => ['id' => $id, 'name' => "EMP{$id}", 'role' => ['id' => $roles[0]], 'role_ids' => $roles]]);
    }

    private function entryAttributes(string $date, string $start, string $end, int $ticket = self::TICKET, int $employee = self::EMPLOYEE): array
    {
        return [
            'employee_id' => $employee, 'ticket_id' => $ticket, 'date' => $date, 'activity_date' => $date,
            'start_time' => $start, 'end_time' => $end, 'description' => 'Support work', 'activity_type' => 'support',
            'status' => 'draft', 'presence' => 'remote',
        ];
    }

    private function makeEntry(string $date, string $start, string $end, int $ticket = self::TICKET, int $employee = self::EMPLOYEE): Timesheet
    {
        return Timesheet::create($this->entryAttributes($date, $start, $end, $ticket, $employee));
    }

    /** A submitted claim over $entries fresh 4 hour entries of the given employee. */
    private function makeClaimFor(int $employee, float $md, int $entries = 1): MandaysClaim
    {
        static $day = 0;
        $ids = [];
        for ($i = 0; $i < $entries; $i++) {
            $day++;
            $ids[] = $this->makeEntry(Carbon::parse('2026-11-01')->addDays($day)->toDateString(), '09:00', '13:00', self::TICKET, $employee)->id;
        }

        return $this->claims->create($employee, self::TICKET, $ids, $md, null);
    }

    private function makeClaim(float $md, int $entries = 1): MandaysClaim
    {
        return $this->makeClaimFor(self::EMPLOYEE, $md, $entries);
    }

    private function supportPayload(array $override = []): array
    {
        return array_merge([
            'employee_id' => self::EMPLOYEE, 'ticket_id' => self::TICKET, 'activity_date' => '2026-12-03',
            'start_time' => '08:00', 'end_time' => '09:00', 'description' => 'Fix posting error',
            'activity_type' => 'support', 'presence' => 'remote',
        ], $override);
    }

    private function saveSupport(array $override)
    {
        $this->actingAsEmployee(self::EMPLOYEE);

        return app(TimesheetController::class)->store(Request::create('/api/timesheets', 'POST', $this->supportPayload($override)));
    }

    private function updateSupport(int $id, array $override)
    {
        $this->actingAsEmployee(self::EMPLOYEE);

        return app(TimesheetController::class)->update(
            Request::create("/api/timesheets/{$id}/update", 'POST', $this->supportPayload($override)), $id
        );
    }

    private function seedData(): void
    {
        $roles = [
            self::EMPLOYEE => RoleId::DELIVERY_SUPPORT_USER->value,
            self::OTHER    => 901,
            self::HEAD     => RoleId::DELIVERY_SUPPORT_HEAD->value,
        ];
        foreach ($roles as $employee => $role) {
            DB::table('employee')->insert(['employee_id' => $employee]);
            // Domain periode kini diatur per role (employee_role.period_domain), bukan dari ID role.
            $isSupport = in_array($role, [RoleId::DELIVERY_SUPPORT_USER->value, RoleId::DELIVERY_SUPPORT_HEAD->value], true);
            DB::table('employee_role')->insertOrIgnore([
                'id'            => $role,
                'name'          => "Role {$role}",
                'period_domain' => $isSupport ? 'support' : null,
            ]);
            DB::table('employee_role_assignment')->insert(['employee_id' => $employee, 'role_id' => $role]);
        }

        $support = RoleId::DELIVERY_SUPPORT_USER->value;
        $head    = RoleId::DELIVERY_SUPPORT_HEAD->value;
        $grants = [
            'timesheet.create'          => [$support],
            'timesheet.log.support'     => [$support, 901],
            'claim-mandays.create'      => [$support],
            'timesheet.approve.support' => [$head],
        ];
        foreach ($grants as $slug => $roleIds) {
            $menu = DB::table('menu')->insertGetId(['name' => $slug, 'slug' => $slug]);
            foreach ($roleIds as $role) {
                DB::table('role_menu')->insert(['role_id' => $role, 'menu_id' => $menu, 'can_view' => true]);
            }
        }

        DB::table('ticket')->insert([['ticket_id' => self::TICKET], ['ticket_id' => self::OTHER_TICKET]]);

        // 5 MD approved for EMPLOYEE and 3 MD for OTHER on the first ticket only.
        $proposal = DB::table('consultant_mandays')->insertGetId([
            'ticket_id' => self::TICKET, 'approved_at' => '2026-11-20 09:00:00',
        ]);
        DB::table('consultant_mandays_detail')->insert([
            ['consultant_mandays_id' => $proposal, 'employee_id' => self::EMPLOYEE, 'approved_mandays' => 5.0, 'approved_additional' => 0],
            ['consultant_mandays_id' => $proposal, 'employee_id' => self::OTHER, 'approved_mandays' => 3.0, 'approved_additional' => 0],
        ]);

        DB::table('reporting_periods')->insert([
            'year' => 2026, 'month' => 12, 'start_date' => '2026-11-21', 'end_date' => '2026-12-20',
            'global_status' => 'open', 'project_status' => 'open', 'support_status' => 'open',
        ]);
        DB::table('reporting_periods')->insert([
            'year' => 2026, 'month' => 11, 'start_date' => '2026-10-21', 'end_date' => '2026-11-20',
            'global_status' => 'open', 'project_status' => 'open', 'support_status' => 'open',
        ]);
    }

    private function createTables(): void
    {
        foreach (['mandays_claim_timesheets', 'mandays_claims', 'consultant_mandays_detail', 'consultant_mandays',
                  'ticket', 'timesheets', 'reporting_periods', 'period_late_exception_requests', 'holidays',
                  'notifications', 'role_menu', 'menu', 'employee_role_assignment', 'employee_basic_data',
                  'employee_role', 'employee'] as $t) {
            Schema::dropIfExists($t);
        }

        Schema::create('employee', function ($t) {
            $t->unsignedBigInteger('employee_id')->primary();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('employee_basic_data', function ($t) {
            $t->id('basic_data_id');
            $t->unsignedBigInteger('employee_id');
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
            $t->string('personnel_subarea')->nullable();
            $t->timestamps();
        });
        Schema::create('employee_role', function ($t) {
            $t->id();
            $t->string('name');
            $t->string('period_domain', 20)->nullable();
            $t->timestamps();
        });
        Schema::create('employee_role_assignment', function ($t) {
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('role_id');
            $t->timestamps();
        });
        Schema::create('menu', function ($t) {
            $t->id();
            $t->unsignedBigInteger('parent_id')->nullable();
            $t->string('name');
            $t->string('slug');
            $t->integer('order_seq')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('role_menu', function ($t) {
            $t->id();
            $t->unsignedBigInteger('role_id');
            $t->unsignedBigInteger('menu_id');
            foreach (['can_view', 'can_create', 'can_edit', 'can_delete'] as $c) {
                $t->boolean($c)->default(false);
            }
            $t->timestamps();
        });
        Schema::create('notifications', function ($t) {
            $t->id();
            $t->unsignedBigInteger('employee_id');
            $t->string('type');
            $t->unsignedBigInteger('from_employee_id')->nullable();
            $t->string('from_name')->nullable();
            $t->text('preview')->nullable();
            $t->string('link')->nullable();
            $t->unsignedBigInteger('ticket_id')->nullable();
            $t->boolean('is_read')->default(false);
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
        Schema::create('holidays', function ($t) {
            $t->id();
            $t->date('date');
            $t->string('name');
            $t->string('type')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('reporting_periods', function ($t) {
            $t->id();
            $t->integer('year');
            $t->integer('month');
            $t->date('start_date');
            $t->date('end_date');
            $t->string('global_status')->default('not_open');
            $t->string('project_status')->default('not_open');
            $t->string('support_status')->default('not_open');
            $t->timestamps();
        });
        (require base_path('database/migrations/2026_04_24_000001_create_period_late_exception_requests_table.php'))->up();
        (require base_path('database/migrations/2026_04_24_000002_add_expires_at_to_period_late_exception_requests.php'))->up();

        Schema::create('ticket', function ($t) {
            $t->unsignedBigInteger('ticket_id')->primary();
            $t->string('ticket_number')->nullable();
            $t->text('description')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->timestamp('deleted_at')->nullable();
            $t->timestamps();
        });
        Schema::create('consultant_mandays', function ($t) {
            $t->id();
            $t->unsignedBigInteger('ticket_id');
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
        });
        Schema::create('consultant_mandays_detail', function ($t) {
            $t->id();
            $t->unsignedBigInteger('consultant_mandays_id');
            $t->unsignedBigInteger('employee_id');
            $t->float('approved_mandays')->nullable();
            $t->float('approved_additional')->nullable();
            $t->timestamps();
        });
        Schema::create('timesheets', function ($t) {
            $t->id();
            foreach (['employee_id', 'delivery_projects_id', 'activity_id', 'ticket_id', 'approved_by', 'duration_minutes', 'period_year', 'period_month', 'backdate_request_id'] as $c) {
                $t->unsignedBigInteger($c)->nullable();
            }
            foreach (['start_time', 'end_time', 'description', 'notes', 'activity_type', 'status', 'rejection_reason', 'presence', 'location', 'gps_address'] as $c) {
                $t->string($c)->nullable();
            }
            foreach (['gps_latitude', 'gps_longitude', 'gps_accuracy', 'md_consumed'] as $c) {
                $t->float($c)->nullable();
            }
            foreach (['is_billable', 'is_non_project', 'is_without_activity'] as $c) {
                $t->boolean($c)->default(false);
            }
            $t->date('date');
            $t->date('activity_date')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->timestamp('gps_captured_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        // Same columns as the migration, without foreign keys (the parent tables are not all created here).
        Schema::create('mandays_claims', function ($t) {
            $t->id();
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('ticket_id');
            $t->date('submit_date');
            $t->decimal('md_consumed', 8, 2);
            $t->text('notes')->nullable();
            $t->string('status')->default('submitted');
            $t->text('rejection_reason')->nullable();
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->unsignedSmallInteger('period_year')->nullable();
            $t->unsignedTinyInteger('period_month')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('mandays_claim_timesheets', function ($t) {
            $t->id();
            $t->unsignedBigInteger('mandays_claim_id');
            $t->unsignedBigInteger('timesheet_id');
            $t->timestamps();
            $t->unique(['mandays_claim_id', 'timesheet_id']);
        });
    }
}
