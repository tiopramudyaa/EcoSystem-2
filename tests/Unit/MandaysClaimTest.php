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

    // ── the same hours cannot be logged twice ─────────────────────────────────

    public function test_support_entries_of_one_employee_cannot_overlap_in_time_on_the_same_date(): void
    {
        $this->assertSame(201, $this->saveSupport(['start_time' => '09:00', 'end_time' => '12:00'])->getStatusCode());

        foreach ([['08:00', '10:00'], ['11:00', '13:00'], ['09:30', '10:30'], ['08:00', '13:00']] as [$start, $end]) {
            $response = $this->saveSupport(['start_time' => $start, 'end_time' => $end]);
            $this->assertSame(422, $response->getStatusCode(), "{$start}-{$end} overlaps 09:00-12:00");
            $this->assertStringContainsString('overlaps your other timesheet', $response->getData()->message);
            $this->assertStringContainsString('09:00-12:00', $response->getData()->message);
        }
        $this->assertSame(1, Timesheet::count());

        // Ranges that only touch are fine, so are another date, another ticket's slot and another employee.
        $this->assertSame(201, $this->saveSupport(['start_time' => '12:00', 'end_time' => '13:00'])->getStatusCode());
        $this->assertSame(201, $this->saveSupport(['start_time' => '08:00', 'end_time' => '09:00'])->getStatusCode());
        $this->assertSame(201, $this->saveSupport(['activity_date' => '2026-12-02', 'start_time' => '09:00', 'end_time' => '12:00'])->getStatusCode());
        $this->makeEntry('2026-12-03', '14:00', '15:00', self::TICKET, self::OTHER);
        $this->assertSame(201, $this->saveSupport(['start_time' => '14:00', 'end_time' => '15:00'])->getStatusCode());
    }

    public function test_the_overlap_rule_covers_entries_on_another_ticket_but_not_rejected_or_deleted_ones(): void
    {
        $other = $this->makeEntry('2026-12-03', '09:00', '11:00', self::OTHER_TICKET);
        $this->assertSame(422, $this->saveSupport(['ticket_id' => self::TICKET, 'start_time' => '10:00', 'end_time' => '12:00'])->getStatusCode(),
            'the slot belongs to the employee, whatever the ticket');

        // A rejected entry frees its slot, and so does a deleted one.
        $other->update(['status' => 'rejected']);
        $this->assertSame(201, $this->saveSupport(['start_time' => '10:00', 'end_time' => '12:00'])->getStatusCode());
        Timesheet::where('description', 'Fix posting error')->first()->delete();
        $this->assertSame(201, $this->saveSupport(['start_time' => '10:30', 'end_time' => '11:30'])->getStatusCode());

    }

    public function test_a_project_or_non_project_entry_blocks_a_support_entry_at_the_same_time(): void
    {
        // Project 08:00-10:00, then Support 08:00-12:00 on the same day: refused.
        $project = Timesheet::create(['date' => '2026-12-03', 'employee_id' => self::EMPLOYEE, 'delivery_projects_id' => 7,
            'start_time' => '08:00', 'end_time' => '10:00', 'status' => 'submitted', 'description' => 'Project work']);

        $refused = $this->saveSupport(['start_time' => '08:00', 'end_time' => '12:00']);
        $this->assertSame(422, $refused->getStatusCode());
        $this->assertStringContainsString('overlaps your other timesheet', $refused->getData()->message);
        $this->assertStringContainsString('08:00-10:00', $refused->getData()->message);
        $this->assertSame(1, Timesheet::count());

        // After the project slot it is fine, and a rejected project entry frees its slot again.
        $this->assertSame(201, $this->saveSupport(['start_time' => '10:00', 'end_time' => '12:00'])->getStatusCode());
        $project->update(['status' => 'rejected']);
        $this->assertSame(201, $this->saveSupport(['start_time' => '08:00', 'end_time' => '09:00'])->getStatusCode());

        // Non Project works the same way.
        Timesheet::create(['date' => '2026-12-03', 'employee_id' => self::EMPLOYEE, 'is_non_project' => true,
            'start_time' => '14:00', 'end_time' => '16:00', 'status' => 'draft', 'description' => 'Non project']);
        $nonProject = $this->saveSupport(['start_time' => '15:00', 'end_time' => '17:00']);
        $this->assertSame(422, $nonProject->getStatusCode());
        $this->assertStringContainsString('Non Project', $nonProject->getData()->message);

        // Another employee's project time is nobody else's business, and Office entries are not part of the rule.
        Timesheet::create(['date' => '2026-12-03', 'employee_id' => self::OTHER, 'delivery_projects_id' => 7,
            'start_time' => '17:00', 'end_time' => '18:00', 'status' => 'draft', 'description' => 'Colleague']);
        Timesheet::create(['date' => '2026-12-03', 'employee_id' => self::EMPLOYEE,
            'start_time' => '18:00', 'end_time' => '19:00', 'status' => 'draft', 'description' => 'Office']);
        $this->assertSame(201, $this->saveSupport(['start_time' => '17:00', 'end_time' => '19:00'])->getStatusCode());
    }

    public function test_a_support_entry_blocks_a_project_entry_at_the_same_time(): void
    {
        $this->makeEntry('2026-12-03', '09:00', '12:00');
        $this->actingAsEmployee(self::EMPLOYEE);

        // The Project form lists the Support slot as used...
        $context = app(TimesheetController::class)
            ->projectFormContext(Request::create('/api/timesheets/project-form-context', 'GET', ['date' => '2026-12-03']))
            ->getData()->data;
        $this->assertSame(['09:00-12:00'], collect($context->booked)->map(fn ($b) => "{$b->start}-{$b->end}")->all());
        $this->assertStringContainsString('Support ticket', $context->booked[0]->project_name);

        // ...and the check Project saves go through refuses an overlapping range, but not a free one.
        $check = new \ReflectionMethod(TimesheetController::class, 'checkTimeOverlap');
        $check->setAccessible(true);
        $controller = app(TimesheetController::class);
        $this->assertNotNull($check->invoke($controller, self::EMPLOYEE, '2026-12-03', '08:00', '10:00'));
        $this->assertNull($check->invoke($controller, self::EMPLOYEE, '2026-12-03', '12:00', '14:00'));
        $this->assertNull($check->invoke($controller, self::EMPLOYEE, '2026-12-04', '09:00', '12:00'), 'another date');
    }

    public function test_editing_a_support_entry_may_keep_its_own_slot_but_not_take_another_ones(): void
    {
        $first  = $this->makeEntry('2026-12-03', '09:00', '11:00');
        $second = $this->makeEntry('2026-12-03', '13:00', '14:00');

        $keep = $this->updateSupport($first->id, ['start_time' => '09:00', 'end_time' => '11:30', 'description' => 'longer']);
        $this->assertSame(200, $keep->getStatusCode(), $keep->getContent());

        $clash = $this->updateSupport($first->id, ['start_time' => '10:00', 'end_time' => '13:30']);
        $this->assertSame(422, $clash->getStatusCode());
        $this->assertSame('11:30', substr((string) $first->fresh()->end_time, 0, 5), 'the refused edit changed nothing');

        // Moving an entry to another date checks that date's slots.
        $moved = $this->updateSupport($second->id, ['activity_date' => '2026-12-02', 'start_time' => '09:00', 'end_time' => '10:00']);
        $this->assertSame(200, $moved->getStatusCode());
    }

    public function test_daily_hours_lists_the_slots_the_other_entries_of_that_day_use(): void
    {
        $this->makeEntry('2026-12-03', '09:00', '11:00', self::OTHER_TICKET);
        $mine = $this->makeEntry('2026-12-03', '13:00', '14:00');
        $this->makeEntry('2026-12-02', '09:00', '10:00');
        $this->makeEntry('2026-12-03', '15:00', '16:00', self::TICKET, self::OTHER);
        $this->actingAsEmployee(self::EMPLOYEE);

        $get = fn (array $q) => app(TimesheetController::class)->dailyHours(Request::create('/api/timesheets/daily-hours', 'GET', $q))->getData()->data;

        $all = $get(['date' => '2026-12-03']);
        $this->assertSame(['09:00-11:00', '13:00-14:00'], collect($all->booked)->map(fn ($b) => "{$b->start}-{$b->end}")->all());
        $this->assertStringContainsString('Support ticket', $all->booked[0]->label);

        $editing = $get(['date' => '2026-12-03', 'exclude_id' => $mine->id]);
        $this->assertSame(['09:00-11:00'], collect($editing->booked)->map(fn ($b) => "{$b->start}-{$b->end}")->all());
    }

    // ── Location on a Support entry ───────────────────────────────────────────

    public function test_a_support_entry_keeps_the_location_it_was_saved_with(): void
    {
        $created = $this->saveSupport(['presence' => 'onsite', 'location' => 'PT Maju Jaya, Bekasi']);
        $this->assertSame(201, $created->getStatusCode(), $created->getContent());
        $entry = Timesheet::first();
        $this->assertSame('PT Maju Jaya, Bekasi', $entry->location);
        $this->assertSame('onsite', $entry->presence);

        $edited = $this->updateSupport($entry->id, ['presence' => 'onsite', 'location' => 'Head office']);
        $this->assertSame(200, $edited->getStatusCode(), $edited->getContent());
        $this->assertSame('Head office', $entry->fresh()->location);

        $cleared = $this->updateSupport($entry->id, ['presence' => 'remote', 'location' => null]);
        $this->assertSame(422, $cleared->getStatusCode(), 'Location is required');
        $this->assertSame('Head office', $entry->fresh()->location);

        $this->actingAsEmployee(self::EMPLOYEE);
        $list = app(TimesheetController::class)->index(Request::create('/api/timesheets', 'GET'))->getData()->data;
        $this->assertArrayHasKey('location', (array) $list[0]);
    }

    // ── Device GPS on a Support entry ─────────────────────────────────────────

    public function test_a_support_entry_needs_presence_location_and_device_gps(): void
    {
        foreach ([['presence' => null], ['presence' => 'hybrid'], ['location' => null], ['location' => ''],
                  ['gps_latitude' => null], ['gps_longitude' => null], ['gps_latitude' => 123]] as $broken) {
            $response = $this->saveSupport($broken);
            $this->assertSame(422, $response->getStatusCode(), json_encode($broken) . ' ' . $response->getContent());
        }
        $this->assertSame(0, Timesheet::count());

        $response = $this->saveSupport([]);
        $this->assertSame(201, $response->getStatusCode(), $response->getContent());
        $entry = Timesheet::first();
        $this->assertEqualsWithDelta(-6.2146, $entry->gps_latitude, 0.0001);
        $this->assertEqualsWithDelta(106.8451, $entry->gps_longitude, 0.0001);
        $this->assertNotNull($entry->gps_captured_at);
        $this->assertSame('2026-12-03', $entry->activity_date->toDateString(), 'the work day stays the Activity Date');
    }

    public function test_editing_a_support_entry_keeps_the_gps_it_was_captured_with(): void
    {
        $this->saveSupport([]);
        $entry = Timesheet::first();

        // No GPS is needed to edit, and a different one sent along is ignored.
        $response = $this->updateSupport($entry->id, ['description' => 'Changed', 'gps_latitude' => null, 'gps_longitude' => null]);
        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertEqualsWithDelta(-6.2146, $entry->fresh()->gps_latitude, 0.0001);

        $this->updateSupport($entry->id, ['gps_latitude' => 1.5, 'gps_longitude' => 2.5]);
        $this->assertEqualsWithDelta(-6.2146, $entry->fresh()->gps_latitude, 0.0001, 'the original fix is not replaced');
    }

    public function test_a_support_entry_without_a_gps_fix_gets_one_when_it_is_edited(): void
    {
        $entry = Timesheet::create([
            'employee_id' => self::EMPLOYEE, 'ticket_id' => self::TICKET, 'date' => '2026-12-03', 'activity_date' => '2026-12-03',
            'start_time' => '08:00', 'end_time' => '09:00', 'duration_minutes' => 60, 'description' => 'Older entry',
            'activity_type' => 'support', 'status' => 'draft', 'presence' => 'remote',
        ]);

        $without = $this->updateSupport($entry->id, ['gps_latitude' => null, 'gps_longitude' => null]);
        $this->assertSame(422, $without->getStatusCode());
        $this->assertArrayHasKey('gps_latitude', (array) $without->getData()->errors);

        $with = $this->updateSupport($entry->id, []);
        $this->assertSame(200, $with->getStatusCode(), $with->getContent());
        $this->assertEqualsWithDelta(-6.2146, $entry->fresh()->gps_latitude, 0.0001);
        $this->assertNotNull($entry->fresh()->gps_captured_at);
    }

    public function test_the_support_form_asks_for_the_device_location(): void
    {
        $js = file_get_contents(base_path('public/js/calendar-timesheets.js'));

        $this->assertStringContainsString("_tsNeedsGps('support')", $js);
        $this->assertStringContainsString('_tsInitSupportGps();', $js);
        $this->assertStringContainsString("fail('Please enter the location.')", $js);
        $this->assertSame(2, substr_count($js, 'id="projectGpsStatus"'), 'Project / Non Project form and Support form both show the GPS status');
    }

    public function test_a_support_location_is_limited_to_255_characters(): void
    {
        $response = $this->saveSupport(['location' => str_repeat('a', 256)]);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertArrayHasKey('location', (array) $response->getData()->errors);
        $this->assertSame(0, Timesheet::count());
    }

    public function test_the_support_export_has_a_location_column(): void
    {
        $this->assertContains('Location', \App\Support\ExportColumns::catalog('timesheet_support'));
        $this->assertContains('Claim Mandays', \App\Support\ExportColumns::TYPES);
    }

    // ── Claim Mandays list: export ────────────────────────────────────────────

    public function test_claim_export_gives_an_employee_only_their_own_claims_and_an_approver_all(): void
    {
        $mine   = $this->makeClaim(1.0);
        $theirs = $this->makeClaimFor(self::OTHER, 1.0);
        $controller = app(MandaysClaimController::class);
        $export = fn (array $ids) => $controller->export(Request::create('/api/mandays-claims/export', 'POST', ['ids' => $ids]));

        $this->actingAsEmployee(self::EMPLOYEE);
        $this->assertSame(200, $export([$mine->id, $theirs->id])->getStatusCode());
        $nothing = $export([$theirs->id]);
        $this->assertSame(422, $nothing->getStatusCode(), 'somebody else\'s claim is not exported');

        $this->actingAsEmployee(self::HEAD);
        $this->assertSame(200, $export([$mine->id, $theirs->id])->getStatusCode());

        try {
            $export([]);
            $this->fail('At least one claim is needed');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('ids', $e->errors());
        }
    }

    public function test_claim_export_writes_one_row_per_claim_with_quota_and_remaining(): void
    {
        $claim = $this->makeClaim(1.5);
        $claim->load(['employee.basicData', 'ticket.customer.basicData', 'approver.basicData', 'timesheets']);
        $quotas   = \App\Models\ConsultantMandaysDetail::approvedQuotas([self::TICKET]);
        $consumed = $this->claims->consumedMap([self::TICKET]);

        $export = new \App\Exports\MandaysClaimExport(collect([$claim]), $quotas, $consumed);
        $row = $export->collection()->first();

        $this->assertCount(count($export->headings()), $row);
        $this->assertSame('CLM-' . $claim->id, $row['claim']);
        $this->assertSame(1.5, $row['md_consumed']);
        $this->assertSame('Submitted', $row['status']);
        $this->assertSame(round($quotas[self::TICKET . '_' . self::EMPLOYEE] - 1.5, 2), $row['remaining']);
    }

    // ── Who rejected an entry ─────────────────────────────────────────────────

    public function test_rejecting_an_entry_records_who_and_when_and_the_list_names_them(): void
    {
        $this->grantProjectApproval();
        $entry = Timesheet::create([
            'employee_id' => self::EMPLOYEE, 'delivery_projects_id' => 3, 'date' => '2026-12-02', 'activity_date' => '2026-12-02',
            'start_time' => '09:00', 'end_time' => '10:00', 'duration_minutes' => 60, 'status' => 'submitted', 'description' => 'Setup',
        ]);

        $this->actingAsEmployee(self::HEAD);
        $reject = app(TimesheetController::class)->reject(Request::create("/api/timesheets/{$entry->id}/reject", 'POST', ['rejection_reason' => 'Wrong project']), $entry->id);

        $this->assertSame(200, $reject->getStatusCode(), (string) $reject->getContent());
        $fresh = $entry->fresh();
        $this->assertSame('rejected', $fresh->status);
        $this->assertSame(self::HEAD, (int) $fresh->rejected_by);
        $this->assertNotNull($fresh->rejected_at);
        $this->assertNull($fresh->approved_by, 'a rejection is not recorded as an approval');

        $this->assertStringContainsString('rejector_name', file_get_contents(app_path('Http/Controllers/TimesheetController.php')));
        $this->assertSame(self::HEAD, (int) $fresh->rejector?->employee_id);
    }

    public function test_the_approval_list_has_an_action_by_column_that_names_the_approver_or_the_rejecter(): void
    {
        $js   = file_get_contents(public_path('js/calendar-timesheets.js'));
        $view = file_get_contents(resource_path('views/calendar/timesheets.blade.php'));

        $this->assertStringContainsString("'key' => 'ActionBy', 'label' => 'Action By'", $view);
        $this->assertStringContainsString("t.status === 'approved' ? t.approver_name : (t.status === 'rejected' ? t.rejector_name : t.employee_name)", $js);
        $this->assertStringContainsString('_tsActionByName(timesheet)', $js);
    }

    public function test_every_column_header_of_the_approval_all_tab_can_be_searched_filtered_and_sorted(): void
    {
        $js   = file_get_contents(public_path('js/calendar-timesheets.js'));
        $view = file_get_contents(resource_path('views/calendar/timesheets.blade.php'));

        foreach (['Kind' => 'kind', 'Time' => 'time', 'Duration' => 'duration', 'Desc' => 'description', 'ActionBy' => 'actionBy'] as $key => $sort) {
            $this->assertStringContainsString("'key' => '{$key}'", $view, "{$key} header");
            $this->assertStringContainsString("'sort' => '{$sort}'", $view, "{$key} sorts");
            $this->assertStringContainsString("{$sort}:", $js, "{$sort} has a comparator");
        }
        // The headers that already had a search or filter now sort too.
        foreach (['project', 'activity', 'status'] as $sort) {
            $this->assertStringContainsString("data-ts-sort=\"{$sort}\"", $view);
            $this->assertStringContainsString("{$sort}:", $js);
        }
        // Reset and the empty-list message know about the new boxes.
        foreach (['colFilterTsKind', 'colFilterTsDurationMin', 'colFilterTsDurationMax', 'colFilterTsDesc', 'colFilterTsActionBy', 'colFilterTsTime'] as $id) {
            $this->assertStringContainsString("'{$id}'", $js);
        }
        $this->assertStringContainsString('function clearTsColPanelQuiet', $js);
        $this->assertFileExists(resource_path('views/calendar/partials/ts-col-th.blade.php'));
    }

    private function grantProjectApproval(): void
    {
        $menu = DB::table('menu')->insertGetId(['name' => 'timesheet.approve.project', 'slug' => 'timesheet.approve.project']);
        DB::table('role_menu')->insert(['role_id' => RoleId::DELIVERY_SUPPORT_HEAD->value, 'menu_id' => $menu, 'can_view' => true]);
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

    // ── New Claim form ────────────────────────────────────────────────────────

    public function test_new_claim_form_lists_every_entry_of_a_ticket_newest_first_and_marks_the_claimed_ones(): void
    {
        $old      = $this->makeEntry('2026-11-30', '09:00', '10:00');
        $claimed  = $this->makeEntry('2026-12-01', '09:00', '10:00');
        $approved = $this->makeEntry('2026-12-02', '09:00', '10:00');
        $morning  = $this->makeEntry('2026-12-03', '08:00', '09:00');
        $evening  = $this->makeEntry('2026-12-03', '19:00', '20:00');
        $this->makeEntry('2026-12-02', '13:00', '14:00', self::TICKET, self::OTHER);

        $waiting = $this->claims->create(self::EMPLOYEE, self::TICKET, [$claimed->id], 0.5, null);
        $done    = $this->claims->create(self::EMPLOYEE, self::TICKET, [$approved->id], 0.5, null);
        $this->claims->approve($done, self::HEAD);

        $this->actingAsEmployee(self::EMPLOYEE);
        $form = fn () => app(MandaysClaimController::class)->claimable()->getData()->data;

        [$ticket] = $form();
        $rows = collect($ticket->timesheets);
        $this->assertSame([$evening->id, $morning->id, $approved->id, $claimed->id, $old->id], $rows->pluck('id')->all(), 'newest first, own entries only');
        $this->assertSame([true, true, false, false, true], $rows->pluck('claimable')->all());
        $this->assertSame([null, null, $done->id, $waiting->id, null], $rows->pluck('claim_id')->all());
        $this->assertSame([null, null, 'approved', 'submitted', null], $rows->pluck('claim_status')->all());
        $this->assertSame(3, $ticket->claimable_count);

        // A rejected claim releases its entry again.
        $this->claims->reject($waiting, 'no');
        $this->actingAsEmployee(self::EMPLOYEE);
        $this->assertSame(4, $form()[0]->claimable_count);
    }

    public function test_new_claim_form_keeps_a_ticket_whose_entries_are_all_claimed(): void
    {
        $this->makeClaim(1.0);

        $this->actingAsEmployee(self::EMPLOYEE);
        $data = app(MandaysClaimController::class)->claimable()->getData()->data;

        $this->assertCount(1, $data);
        $this->assertSame(0, $data[0]->claimable_count);
        $this->assertFalse($data[0]->timesheets[0]->claimable);

        // A deleted ticket with nothing left to claim is not offered.
        DB::table('ticket')->where('ticket_id', self::TICKET)->update(['deleted_at' => now()]);
        $this->assertSame([], app(MandaysClaimController::class)->claimable()->getData()->data);
    }

    public function test_claim_detail_lists_its_timesheets_newest_first(): void
    {
        $old     = $this->makeEntry('2026-11-30', '09:00', '10:00');
        $morning = $this->makeEntry('2026-12-03', '08:00', '09:00');
        $evening = $this->makeEntry('2026-12-03', '19:00', '20:00');
        $claim   = $this->claims->create(self::EMPLOYEE, self::TICKET, [$morning->id, $old->id, $evening->id], 1.0, null);

        $this->actingAsEmployee(self::EMPLOYEE);
        $detail = app(MandaysClaimController::class)->show($claim->id)->getData()->data;

        $this->assertSame([$evening->id, $morning->id, $old->id], array_column($detail->timesheets, 'id'));
    }

    // ── what the approver sees on one claim ───────────────────────────────────

    public function test_claim_detail_shows_how_the_quota_is_used_up_and_where_the_work_was_done(): void
    {
        $this->claims->approve($this->makeClaim(1.0), self::HEAD);
        $waiting  = $this->makeClaim(0.5);
        $rejected = $this->makeClaim(2.0);
        $this->claims->reject($rejected, 'no');
        $claim = $this->makeClaim(1.5);
        $claim->timesheets->first()->update(['location' => 'Customer office', 'gps_latitude' => -6.2, 'gps_longitude' => 106.8, 'gps_address' => 'Jakarta', 'notes' => 'On call']);

        $this->actingAsEmployee(self::HEAD);
        $show = fn (int $id) => app(MandaysClaimController::class)->show($id)->getData()->data->detail;

        $this->assertSame(
            ['quota' => 5, 'approved_other' => 1, 'waiting_other' => 0.5, 'this_claim' => 1.5, 'counted' => true, 'after' => 2],
            (array) $show($claim->id)->quota
        );
        // A rejected claim consumes nothing.
        $this->assertFalse($show($rejected->id)->quota->counted);
        $this->assertEquals(2.0, $show($rejected->id)->quota->after);

        $entry = $show($claim->id)->timesheets[0];
        $this->assertSame(['remote', 'Customer office', 'Jakarta', 'On call'], [$entry->presence, $entry->location, $entry->gps_address, $entry->notes]);
        $this->assertSame(1, substr_count(json_encode($show($claim->id)->history), '"id":' . $waiting->id . ','));
    }

    public function test_claim_history_of_the_ticket_holds_colleagues_only_for_an_approver(): void
    {
        $mineBefore = $this->makeClaim(1.0);
        $theirs     = $this->makeClaimFor(self::OTHER, 1.0);
        $claim      = $this->makeClaim(1.0);
        $history = fn () => array_column(app(MandaysClaimController::class)->show($claim->id)->getData()->data->detail->history, 'id');

        $this->actingAsEmployee(self::HEAD);
        $this->assertSame([$theirs->id, $mineBefore->id], $history());

        $this->actingAsEmployee(self::EMPLOYEE);
        $this->assertSame([$mineBefore->id], $history());
    }

    public function test_new_claim_form_says_which_period_the_claim_goes_into(): void
    {
        $this->actingAsEmployee(self::EMPLOYEE);
        $meta = app(MandaysClaimController::class)->claimable()->getData()->meta;

        $this->assertSame(['year' => 2026, 'month' => 12], (array) $meta->period);
    }

    // ── export: the two sheets ────────────────────────────────────────────────

    public function test_claim_export_has_a_sheet_of_every_timesheet_and_keeps_typed_text_as_text(): void
    {
        $short = $this->makeEntry('2026-12-01', '09:00', '11:00');   // 2h
        $long  = $this->makeEntry('2026-12-02', '09:00', '15:00');   // 6h
        $short->update(['description' => '=1+1', 'location' => 'Office']);
        $claim = $this->claims->create(self::EMPLOYEE, self::TICKET, [$short->id, $long->id], 2.0, '=SUM(A1:A2)');

        $this->actingAsEmployee(self::HEAD);
        $book = fn (array $body) => \PhpOffice\PhpSpreadsheet\IOFactory::load(
            app(MandaysClaimController::class)->export(Request::create('/api/mandays-claims/export', 'POST', $body))->getFile()->getPathname()
        );

        $full = $book(['ids' => [$claim->id]]);
        $this->assertSame(['Claims', 'Timesheets'], $full->getSheetNames());
        $rows = $full->getSheetByName('Timesheets')->toArray(null, false, false, false);
        $head = array_flip($rows[0]);

        $this->assertCount(3, $rows);
        $this->assertSame(['02 Dec 2026', '01 Dec 2026'], [$rows[1][$head['Activity Date']], $rows[2][$head['Activity Date']]]);
        $this->assertEquals([1.5, 0.5], [$rows[1][$head['MD Share']], $rows[2][$head['MD Share']]]);
        $this->assertSame('=1+1', $rows[2][$head['Work Description']]);
        $this->assertSame('s', $full->getSheetByName('Timesheets')->getCell([$head['Work Description'] + 1, 3])->getDataType(), 'text, not a formula');

        $claims = $full->getSheetByName('Claims')->toArray(null, false, false, false);
        $this->assertSame('=SUM(A1:A2)', $claims[1][array_search('Notes', $claims[0], true)]);

        // The field picker narrows the Claims sheet only, and the text stays text there too.
        $picked = $book(['ids' => [$claim->id], 'cols' => ['Claim', 'Notes']]);
        $this->assertSame(['Claims', 'Timesheets'], $picked->getSheetNames());
        $this->assertSame(['Claim', 'Notes'], $picked->getSheetByName('Claims')->toArray()[0]);
        $this->assertSame('s', $picked->getSheetByName('Claims')->getCell('B2')->getDataType());
        $this->assertSame(count($rows[0]), count($picked->getSheetByName('Timesheets')->toArray()[0]));
    }

    // ── who approved a claimed entry ──────────────────────────────────────────

    public function test_approving_a_claim_records_the_approver_on_its_timesheets(): void
    {
        DB::table('employee_basic_data')->insert(['employee_id' => self::HEAD, 'first_name' => 'Hana', 'last_name' => 'Head']);
        $claim = $this->makeClaim(1.0, 2);
        $ids   = $claim->timesheets->pluck('id');

        $this->claims->approve($claim, self::HEAD);

        foreach (Timesheet::whereIn('id', $ids)->get() as $entry) {
            $this->assertSame('approved', $entry->status);
            $this->assertSame(self::HEAD, (int) $entry->approved_by);
            $this->assertSame('2026-12-04 10:00:00', $entry->approved_at->format('Y-m-d H:i:s'));
        }

        // What the approval page puts under Action By.
        $this->actingAsEmployee(self::HEAD);
        $rows = app(TimesheetController::class)->submittedForApproval(Request::create('/x', 'GET'))->getData()->data;
        $this->assertSame(['Hana Head', 'Hana Head'], array_column($rows, 'approver_name'));
    }

    public function test_rejecting_a_claim_records_no_approver_on_its_timesheets(): void
    {
        $claim = $this->makeClaim(1.0);
        $this->claims->reject($claim, 'no');

        $entry = $claim->timesheets->first()->fresh();
        $this->assertNull($entry->approved_by);
        $this->assertNull($entry->approved_at);
    }

    // ── admin timesheet import ────────────────────────────────────────────────

    public function test_imported_support_rows_arrive_unclaimed_with_their_duration_and_can_be_claimed(): void
    {
        $result = $this->importTimesheets([
            ['EC30', '2026-12-01', '09:00', '13:00', 'Submitted in the file', '#100', 'submitted', '1.0'],
            ['EC30', '2026-12-02', '09:00', '10:30', 'Approved in the file', '#100', 'approved', '0.5'],
            ['EC30', '2026-12-03', '09:00', '10:00', 'Blank status', '#100', '', ''],
            ['EC30', '2026-12-03', '13:00', '15:00', 'Office row', '', '', '0.25'],
        ]);

        $this->assertSame(4, $result->imported, implode(' | ', (array) $result->errors));
        $this->assertStringContainsString('3 timesheet Support', implode(' | ', (array) $result->errors));

        $support = Timesheet::whereNotNull('ticket_id')->orderBy('date')->get();
        $this->assertSame(['draft', 'draft', 'draft'], $support->pluck('status')->all());
        $this->assertSame([240, 90, 60], $support->pluck('duration_minutes')->map(fn ($m) => (int) $m)->all());
        $this->assertSame([null, null, null], $support->pluck('md_consumed')->all());
        $this->assertSame('2026-12-01', $support->first()->activity_date->toDateString());

        // A row without a ticket keeps what the file says.
        $office = Timesheet::whereNull('ticket_id')->first();
        $this->assertSame('submitted', $office->status);
        $this->assertSame(120, (int) $office->duration_minutes);
        $this->assertSame(0.25, (float) $office->md_consumed);

        $claim = $this->claims->create(self::EMPLOYEE, self::TICKET, $support->pluck('id')->all(), 1.0, null);
        $this->assertSame('submitted', $claim->status);
        $this->assertSame(0.81, MandaysClaimService::totalDays($claim->timesheets));
    }

    /** @param  array<int, string[]>  $rows  eci, date, start, end, description, ticket number, status, md */
    private function importTimesheets(array $rows): object
    {
        DB::table('employee')->where('employee_id', self::EMPLOYEE)->update(['eci' => 'EC30']);
        DB::table('ticket')->where('ticket_id', self::TICKET)->update(['ticket_number' => '#100']);
        $menu = DB::table('menu')->insertGetId(['name' => 'control-center.backup', 'slug' => 'control-center.backup']);
        DB::table('role_menu')->insert(['role_id' => RoleId::DELIVERY_SUPPORT_HEAD->value, 'menu_id' => $menu, 'can_view' => true]);
        $this->actingAsEmployee(self::HEAD);

        $csv = "Employee ECI,Date,Start Time,End Time,Description,Ticket Number,Status,MD Consumed\n";
        foreach ($rows as $row) {
            $csv .= implode(',', $row) . "\n";
        }
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('timesheets.csv', $csv);

        $response = app(\App\Http\Controllers\AdminBackupController::class)->importTimesheet(
            Request::create('/api/admin/import/timesheet', 'POST', [], [], ['file' => $file])
        );
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        return $response->getData();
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

    public function test_paged_list_filters_and_sorts_by_the_type_time_duration_and_description_headers(): void
    {
        Schema::dropIfExists('delivery_projects');
        Schema::create('delivery_projects', function ($t) {
            $t->id();
            $t->string('name');
            $t->float('location_latitude')->nullable();
            $t->float('location_longitude')->nullable();
        });
        DB::table('delivery_projects')->insert(['id' => 7, 'name' => 'Alpha Rollout']);
        DB::table('ticket')->where('ticket_id', self::TICKET)->update(['ticket_number' => '#26070113']);

        $base = ['employee_id' => self::EMPLOYEE, 'status' => 'draft', 'date' => '2026-12-04'];
        $project = Timesheet::create($base + ['delivery_projects_id' => 7, 'start_time' => '09:00', 'end_time' => '10:30', 'duration_minutes' => 90, 'description' => 'Configure module', 'presence' => 'onsite', 'location' => 'Site Cikampek']);
        $np      = Timesheet::create($base + ['is_non_project' => true, 'start_time' => '13:00', 'end_time' => '14:00', 'duration_minutes' => 60, 'description' => 'Internal training', 'presence' => 'remote', 'location' => 'Home']);
        $office  = Timesheet::create($base + ['start_time' => '08:00', 'end_time' => '12:00', 'duration_minutes' => 240, 'description' => 'Admin work', 'presence' => 'remote']);
        $support = $this->makeEntry('2026-12-04', '14:00', '16:00');
        $support->update(['description' => 'Fix printer', 'presence' => 'remote', 'location' => 'Kantor EC']);

        $this->actingAsEmployee(self::EMPLOYEE);
        $all = fn (array $q) => $this->pagedIds($q, 50);

        // Type
        $this->assertSame([$project->id], $all(['f_kind' => 'project']));
        $this->assertSame([$np->id], $all(['f_kind' => 'non_project']));
        $this->assertSame([$office->id], $all(['f_kind' => 'office']));
        $this->assertSame([$support->id], $all(['f_kind' => 'support']));

        // Time: a start or end time, or both sides of a range
        $this->assertSame([$project->id], $all(['f_time' => '09:00']), 'start time');
        $this->assertSame([$support->id], $all(['f_time' => '16:00']), 'end time');
        $this->assertSame([$np->id], $all(['f_time' => '13:00 - 14:00']));
        $this->assertSame([], $all(['f_time' => '13:00 - 16:00']));

        // Duration in hours
        $this->assertEqualsCanonicalizing([$office->id, $support->id], $all(['f_dur_min' => '2']));
        $this->assertSame([$project->id], $all(['f_dur_min' => '1.5', 'f_dur_max' => '1.5']));
        $this->assertSame([$np->id], $all(['f_dur_max' => '1']));

        // Description, and the broader Project/Ticket and Activity searches
        $this->assertSame([$np->id], $all(['f_desc' => 'TRAINING']));
        $this->assertSame([$project->id], $all(['f_ticket' => 'alpha']), 'project name');
        $this->assertSame([$support->id], $all(['f_ticket' => '26070113']), 'ticket number');
        $this->assertSame([$project->id], $all(['f_activity' => 'on site']), 'presence written as on the screen');
        $this->assertSame([$support->id], $all(['f_activity' => 'kantor']), 'place');

        // Sorting
        $ids = fn (string $sort, string $dir) => $all(['sort' => $sort, 'dir' => $dir]);
        $this->assertSame([$np->id, $project->id, $support->id, $office->id], $ids('duration', 'asc'), 'duration 1h, 1.5h, 2h, 4h');
        $this->assertSame([$office->id, $project->id, $np->id, $support->id], $ids('time', 'asc'), 'time 08, 09, 13, 14');
        $this->assertSame([$np->id, $office->id, $project->id, $support->id], $ids('kind', 'asc'), 'non_project, office, project, support');
        $this->assertSame([$office->id, $project->id, $support->id, $np->id], $ids('description', 'asc'), 'Admin, Configure, Fix, Internal');
        $this->assertSame([$project->id, $office->id, $np->id, $support->id], $ids('activity', 'asc'), 'presence (onsite before remote), then place');
        $this->assertSame([$office->id, $np->id, $support->id, $project->id], $ids('project', 'asc'), 'no project or ticket first, then the ticket number, then the project name');

        // An unknown sort key is ignored instead of reaching the SQL
        $this->assertCount(4, $all(['sort' => 'id; drop table timesheets', 'dir' => 'asc']));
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
        $this->grant('timesheet.export', RoleId::DELIVERY_SUPPORT_HEAD->value);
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

    // ── Timesheet Review tab Support mengikuti aturan menu Timesheets ─────────

    public function test_review_support_entry_stays_claimable_and_cannot_reuse_a_time(): void
    {
        \Illuminate\Support\Facades\Schema::create('app_configs', function ($t) {
            $t->string('key')->primary();
            $t->text('value')->nullable();
        });

        $save = function (string $start, string $end) {
            $method = new \ReflectionMethod(\App\Http\Controllers\TimesheetReviewSupportController::class, 'persistEntry');

            return $method->invoke(
                app(\App\Http\Controllers\TimesheetReviewSupportController::class),
                ['date' => '2026-12-02', 'start_time' => $start, 'end_time' => $end, 'ticket_id' => self::TICKET, 'presence' => 'remote', 'description' => 'Correction'],
                ['employee_id' => self::OTHER, 'year' => 2026, 'month' => 12, 'reason' => 'correction'],
            );
        };

        $entry = $save('08:00', '10:00');
        $this->assertSame('draft', $entry->status);
        $this->assertNull($entry->md_consumed);

        $this->expectException(\App\Support\TimesheetReviewException::class);
        $this->expectExceptionMessage('overlaps');
        $save('09:00', '11:00');
    }

    // ── query safety (2026-12-16 audit) ───────────────────────────────────────

    public function test_a_support_entry_cannot_be_future_dated_through_other_type_fields(): void
    {
        foreach ([['is_non_project' => 1], ['delivery_projects_id' => 0]] as $extra) {
            $response = $this->saveSupport($extra + ['date' => '2026-12-04', 'activity_date' => '2027-03-15']);

            $this->assertSame(422, $response->getStatusCode(), $response->getContent());
            $this->assertArrayHasKey('activity_date', $response->getData(true)['errors']);
        }
        $this->assertSame(0, Timesheet::count());

        $entry = $this->makeEntry('2026-12-01', '09:00', '10:00');
        $response = $this->updateSupport($entry->id, ['is_non_project' => 1, 'date' => '2026-12-04', 'activity_date' => '2027-03-15']);

        $this->assertSame(422, $response->getStatusCode(), $response->getContent());
        $this->assertSame('2026-12-01', $entry->fresh()->activity_date->toDateString());
    }

    public function test_only_a_support_entry_keeps_an_activity_date(): void
    {
        $this->grant('timesheet.log.office', RoleId::DELIVERY_SUPPORT_USER->value);

        $response = $this->saveOffice(['activity_date' => '2020-01-01', 'md_consumed' => 9999]);

        $this->assertSame(201, $response->getStatusCode(), $response->getContent());
        $entry = Timesheet::first();
        $this->assertNull($entry->activity_date, 'or the time-slot and 16 hour checks would date it elsewhere');
        $this->assertNull($entry->md_consumed, 'MD typed in a request is ignored');
    }

    public function test_md_typed_on_an_edit_is_ignored_too(): void
    {
        $this->grant('timesheet.log.office', RoleId::DELIVERY_SUPPORT_USER->value);
        $this->saveOffice([]);
        $id = Timesheet::first()->id;

        $response = app(TimesheetController::class)->update(Request::create("/api/timesheets/{$id}/update", 'POST', [
            'date' => '2026-12-03', 'start_time' => '18:00', 'end_time' => '19:00',
            'description' => 'Paperwork', 'activity_type' => 'other', 'md_consumed' => 50,
        ]), $id);

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertNull(Timesheet::find($id)->md_consumed);
    }

    public function test_editing_an_entry_of_another_type_keeps_the_md_it_already_has(): void
    {
        $this->grant('timesheet.log.office', RoleId::DELIVERY_SUPPORT_USER->value);
        $this->saveOffice([]);
        $id = Timesheet::first()->id;
        Timesheet::whereKey($id)->update(['md_consumed' => 2]); // for example a row that came in through the import

        $response = app(TimesheetController::class)->update(Request::create("/api/timesheets/{$id}/update", 'POST', [
            'date' => '2026-12-03', 'start_time' => '18:00', 'end_time' => '19:00',
            'description' => 'Paperwork, corrected', 'activity_type' => 'other', 'md_consumed' => 50,
        ]), $id);

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertEquals(2, Timesheet::find($id)->md_consumed, 'the edit changes the text, not the MD, and typed MD is still ignored');
    }

    public function test_an_external_employee_logs_only_on_tickets_they_lead_or_join(): void
    {
        DB::table('employee_basic_data')->insert(['employee_id' => self::EMPLOYEE, 'employee_type' => 'External']);
        $support = DB::table('delivery_support')->insertGetId(['co_pm_id' => self::EMPLOYEE]);
        DB::table('delivery_support_activities')->insert(['delivery_support_id' => $support, 'ticket_id' => self::OTHER_TICKET]);

        $refused = $this->saveSupport(['ticket_id' => self::OTHER_TICKET]);
        $this->assertSame(422, $refused->getStatusCode(), 'Co PM alone is not enough for an external employee, like in the ticket picker');
        $this->assertSame(0, Timesheet::count());

        DB::table('ticket')->where('ticket_id', self::OTHER_TICKET)->update(['ticket_lead_id' => self::EMPLOYEE]);
        $this->assertSame(201, $this->saveSupport(['ticket_id' => self::OTHER_TICKET])->getStatusCode());
    }

    public function test_the_detail_window_offers_edit_on_your_own_entries_only(): void
    {
        $panel = file_get_contents(resource_path('views/calendar/partials/timesheet-detail-panel.blade.php'));

        $this->assertStringContainsString('Number(t.employee_id) === currentEmployeeId()', $panel);
    }

    public function test_nobody_deletes_a_timesheet_that_is_not_a_draft(): void
    {
        $entry = $this->makeEntry('2026-12-02', '09:00', '10:00');
        $entry->update(['status' => 'approved']);

        foreach ([self::EMPLOYEE, self::HEAD] as $who) {
            $this->actingAsEmployee($who);
            $response = app(TimesheetController::class)->destroy($entry->id);

            $this->assertSame(403, $response->getStatusCode());
            $this->assertNotNull(Timesheet::find($entry->id));
        }
    }

    public function test_support_time_can_only_be_logged_on_your_own_tickets(): void
    {
        $response = $this->saveSupport(['ticket_id' => self::OTHER_TICKET]);
        $this->assertSame(422, $response->getStatusCode(), $response->getContent());
        $this->assertStringContainsString('ticket you work on', $response->getData(true)['message']);
        $this->assertSame(0, Timesheet::count());

        DB::table('ticket_member')->insert(['ticket_id' => self::OTHER_TICKET, 'employee_id' => self::EMPLOYEE, 'is_active' => true]);
        $this->assertSame(201, $this->saveSupport(['ticket_id' => self::OTHER_TICKET])->getStatusCode());

        DB::table('ticket')->where('ticket_id', self::OTHER_TICKET)->update(['is_hidden' => true]);
        $this->assertSame(422, $this->saveSupport(['ticket_id' => self::OTHER_TICKET, 'activity_date' => '2026-12-02'])->getStatusCode());
    }

    public function test_the_lead_and_the_co_pm_may_log_on_the_ticket(): void
    {
        DB::table('ticket')->where('ticket_id', self::OTHER_TICKET)->update(['ticket_lead_id' => self::EMPLOYEE]);
        $this->assertSame(201, $this->saveSupport(['ticket_id' => self::OTHER_TICKET])->getStatusCode());

        DB::table('ticket')->where('ticket_id', self::OTHER_TICKET)->update(['ticket_lead_id' => null]);
        $support = DB::table('delivery_support')->insertGetId(['co_pm_id' => self::EMPLOYEE]);
        DB::table('delivery_support_activities')->insert(['delivery_support_id' => $support, 'ticket_id' => self::OTHER_TICKET]);
        $this->assertSame(201, $this->saveSupport(['ticket_id' => self::OTHER_TICKET, 'activity_date' => '2026-12-02'])->getStatusCode());
    }

    public function test_an_edit_cannot_move_an_entry_to_someone_elses_ticket_but_keeps_its_own(): void
    {
        $entry = $this->makeEntry('2026-12-01', '09:00', '10:00');

        $response = $this->updateSupport($entry->id, ['ticket_id' => self::OTHER_TICKET]);
        $this->assertSame(422, $response->getStatusCode(), $response->getContent());
        $this->assertSame(self::TICKET, (int) $entry->fresh()->ticket_id);

        // The employee lost both the quota and the team place: the ticket already on the entry stays usable.
        DB::table('consultant_mandays_detail')->delete();
        $response = $this->updateSupport($entry->id, ['description' => 'Still my entry']);
        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
    }

    public function test_statistics_only_count_what_the_user_may_see(): void
    {
        $this->makeEntry('2026-12-01', '09:00', '11:00');
        $this->makeEntry('2026-12-01', '13:00', '16:00', self::TICKET, self::OTHER);

        $this->actingAsEmployee(self::EMPLOYEE);
        $mine = $this->statistics([]);
        $this->assertEqualsWithDelta(2.0, $mine['total_hours'], 0.001);
        $this->assertSame(1, $mine['total_entries'], 'entries are counted whether billable or not');
        $this->assertEqualsWithDelta(0.0, $this->statistics(['employee_id' => self::OTHER])['total_hours'], 0.001);

        $this->actingAsEmployee(self::HEAD);
        $this->assertEqualsWithDelta(3.0, $this->statistics(['employee_id' => self::OTHER])['total_hours'], 0.001);
        $this->assertSame(2, $this->statistics([])['total_entries']);
    }

    public function test_one_timesheet_opens_only_for_its_owner_or_an_approver_of_its_type(): void
    {
        $entry = $this->makeEntry('2026-12-01', '09:00', '10:00');

        foreach ([self::EMPLOYEE => 200, self::HEAD => 200, self::OTHER => 403] as $who => $status) {
            $this->actingAsEmployee($who);
            $this->assertSame($status, app(TimesheetController::class)->show($entry->id)->getStatusCode(), "employee {$who}");
        }
    }

    public function test_an_entry_claimed_while_being_edited_is_not_overwritten(): void
    {
        $entry = $this->makeEntry('2026-12-01', '09:00', '10:00');
        $this->claimedMeanwhile($entry->id);

        $response = $this->updateSupport($entry->id, ['start_time' => '13:00', 'end_time' => '17:00']);

        $this->assertSame(403, $response->getStatusCode(), $response->getContent());
        $this->assertSame('09:00', substr((string) $entry->fresh()->start_time, 0, 5));
    }

    public function test_an_entry_claimed_while_being_deleted_is_kept(): void
    {
        $entry = $this->makeEntry('2026-12-01', '09:00', '10:00');
        $this->claimedMeanwhile($entry->id);
        $this->actingAsEmployee(self::EMPLOYEE);

        $response = app(TimesheetController::class)->destroy($entry->id);

        $this->assertSame(403, $response->getStatusCode(), $response->getContent());
        $this->assertNotNull(Timesheet::find($entry->id));
    }

    public function test_timesheet_exports_keep_typed_text_as_text(): void
    {
        $typed = '=HYPERLINK("http://example.invalid","open")';
        $entry = $this->makeEntry('2026-12-01', '09:00', '10:00');
        $entry->update(['description' => $typed, 'location' => '=1+1']);
        $rows = Timesheet::whereKey($entry->id)->get();

        $exports = [
            'approval'       => new \App\Exports\TimesheetApprovalExport($rows),
            'support'        => new \App\Exports\TimesheetSupportExport($rows, [], collect()),
            'project'        => new \App\Exports\TimesheetProjectExport($rows),
            'non project'    => new \App\Exports\TimesheetNonProjectExport($rows),
            'office'         => new \App\Exports\TimesheetOfficeExport($rows),
            'md validation'  => new \App\Exports\TimesheetReportExport(collect([array_fill_keys(['employee_name', 'jatah_md', 'md_consumed', 'period_month', 'period_year', 'status', 'ticket_number'], $typed)])),
            'picked columns' => new \App\Exports\SelectedColumnsExport(new \App\Exports\TimesheetOfficeExport($rows), ['Description', 'Activity Detail', 'Location']),
        ];

        foreach ($exports as $name => $export) {
            $file = tempnam(sys_get_temp_dir(), 'ts');
            file_put_contents($file, \Maatwebsite\Excel\Facades\Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX));
            $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet();
            $formulas = [];
            $asText = 0;
            foreach ($sheet->getCellCollection()->getCoordinates() as $coordinate) {
                $cell = $sheet->getCell($coordinate);
                if ($cell->getDataType() === 'f') {
                    $formulas[] = $coordinate;
                } elseif (str_starts_with((string) $cell->getValue(), '=')) {
                    $asText++;
                }
            }
            unlink($file);

            $this->assertSame([], $formulas, "{$name} export wrote a formula");
            $this->assertGreaterThan(0, $asText, "{$name} export lost the typed text");
        }
    }

    private function statistics(array $query): array
    {
        return app(TimesheetController::class)
            ->statistics(Request::create('/api/timesheets/statistics', 'GET', $query))
            ->getData(true)['data'];
    }

    private function grant(string $slug, int $role): void
    {
        $menu = DB::table('menu')->insertGetId(['name' => $slug, 'slug' => $slug]);
        DB::table('role_menu')->insert(['role_id' => $role, 'menu_id' => $menu, 'can_view' => true]);
    }

    private function saveOffice(array $override)
    {
        $this->actingAsEmployee(self::EMPLOYEE);

        return app(TimesheetController::class)->store(Request::create('/api/timesheets', 'POST', array_merge([
            'employee_id' => self::EMPLOYEE, 'date' => '2026-12-03', 'start_time' => '18:00', 'end_time' => '19:00',
            'description' => 'Paperwork', 'activity_type' => 'other',
        ], $override)));
    }

    /**
     * Stands in for a claim saved by another request: the entry turns "submitted" right when the
     * edit or delete takes the employee lock, after its first check has already passed.
     */
    private function claimedMeanwhile(int $timesheetId): void
    {
        DB::listen(function ($query) use ($timesheetId) {
            if (DB::transactionLevel() > 0 && str_contains($query->sql, 'from "employee" where "employee_id" = ?')) {
                DB::table('timesheets')->where('id', $timesheetId)->update(['status' => 'submitted']);
            }
        });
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
            // Where the work was done: the place and the device GPS are mandatory, as for Project.
            'location' => 'Customer office', 'gps_latitude' => -6.2146, 'gps_longitude' => 106.8451, 'gps_accuracy' => 18,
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

    public function test_claim_page_has_a_back_button_to_timesheets_only_for_those_who_may_open_it(): void
    {
        $view       = file_get_contents(base_path('resources/views/calendar/claim-mandays.blade.php'));
        $controller = file_get_contents(base_path('app/Http/Controllers/CalendarController.php'));

        // The link is drawn only when the Timesheets menu is allowed, otherwise it would end in a 403.
        $this->assertMatchesRegularExpression("/@if\(\\\$canGoToTimesheets\)\s*<a href=\"\{\{ route\('calendar\.timesheets'\) \}\}\"/", $view);
        $this->assertStringContainsString("canAccessMenu('calendar.timesheets')", $controller);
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
            $t->string('eci')->nullable();
            $t->timestamps();
        });
        Schema::create('employee_basic_data', function ($t) {
            $t->id('basic_data_id');
            $t->unsignedBigInteger('employee_id');
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
            $t->string('personnel_subarea')->nullable();
            $t->string('employee_type')->nullable();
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

        // Entries that hold a time slot are listed with their project name.
        Schema::dropIfExists('delivery_projects');
        Schema::create('delivery_projects', function ($t) {
            $t->id();
            $t->string('name');
            $t->float('location_latitude')->nullable();
            $t->float('location_longitude')->nullable();
        });
        DB::table('delivery_projects')->insert(['id' => 7, 'name' => 'Alpha Rollout']);

        Schema::create('ticket', function ($t) {
            $t->unsignedBigInteger('ticket_id')->primary();
            $t->string('ticket_number')->nullable();
            $t->text('description')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('ticket_lead_id')->nullable();
            $t->boolean('is_hidden')->nullable();
            $t->timestamp('deleted_at')->nullable();
            $t->timestamps();
        });
        // Delivery Support links: its Co PM and DS Managers may log on its tickets.
        foreach (['delivery_support', 'delivery_support_activities', 'delivery_support_managers'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('delivery_support', function ($t) {
            $t->id();
            $t->unsignedBigInteger('co_pm_id')->nullable();
        });
        Schema::create('delivery_support_activities', function ($t) {
            $t->id();
            $t->unsignedBigInteger('delivery_support_id');
            $t->unsignedBigInteger('ticket_id')->nullable();
        });
        Schema::create('delivery_support_managers', function ($t) {
            $t->id();
            $t->unsignedBigInteger('delivery_support_id');
            $t->unsignedBigInteger('employee_id');
        });
        // The Project/Ticket search also looks at the customer of the ticket.
        Schema::create('delivery_project_activities', function ($t) {
            $t->id();
            $t->string('name')->nullable();
            $t->timestamps();
        });
        Schema::create('customer', function ($t) {
            $t->id('customer_id');
            $t->timestamps();
        });
        Schema::create('customer_basic_data', function ($t) {
            $t->id('basic_data_id');
            $t->unsignedBigInteger('customer_id');
            $t->string('name_1')->nullable();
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
            foreach (['employee_id', 'delivery_projects_id', 'activity_id', 'ticket_id', 'approved_by', 'rejected_by', 'duration_minutes', 'period_year', 'period_month', 'backdate_request_id'] as $c) {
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
            $t->timestamp('rejected_at')->nullable();
            $t->timestamp('gps_captured_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::dropIfExists('ticket_member');
        Schema::create('ticket_member', function ($t) {
            $t->unsignedBigInteger('ticket_id');
            $t->unsignedBigInteger('employee_id');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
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
