<?php

namespace Tests\Unit;

use App\Enums\RoleId;
use App\Exceptions\BackdateNotAllowedException;
use App\Http\Controllers\PeriodManagementController;
use App\Http\Controllers\TimesheetBackdateController;
use App\Http\Controllers\TimesheetController;
use App\Models\Employee;
use App\Models\PeriodLateExceptionRequest;
use App\Models\ReportingPeriod;
use App\Models\Timesheet;
use App\Models\TimesheetBackdateRequest;
use App\Services\TimesheetBackdateService;
use App\Support\LateAccessApproval;
use App\Support\LateAccessSettings;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Request Late Access: Back Date. Hari ini dibekukan di Jumat 4 Desember 2026;
 * periode December 2026 (21 Nov - 20 Dec) terbuka, November 2026 sudah ditutup.
 */
class TimesheetBackdateTest extends TestCase
{
    private const CONSULTANT = 30;
    private const HEAD       = 40;
    private const RPMO       = 50;
    private const OUTSIDER   = 60;

    private const PROJECT       = 7;
    private const OTHER_PROJECT = 8;

    private const OPEN_DATE   = '2026-12-02';
    private const CLOSED_DATE = '2026-11-10';

    private TimesheetBackdateService $service;

    protected function setUp(): void
    {
        parent::setUp();

        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not available.');
        }
        // Tes ini drop & create tabel: jangan pernah jalan di database sungguhan.
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Runs only on the SQLite test database.');
        }

        Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00', 'Asia/Jakarta'));
        Http::preventStrayRequests();

        $this->createTables();
        (require base_path('database/migrations/2026_04_24_000001_create_period_late_exception_requests_table.php'))->up();
        (require base_path('database/migrations/2026_04_24_000002_add_expires_at_to_period_late_exception_requests.php'))->up();
        (require base_path('database/migrations/2026_12_04_000001_create_timesheet_backdate_requests.php'))->up();
        (require base_path('database/migrations/2026_12_19_000003_add_fill_reminded_at_to_late_access_requests.php'))->up();
        $this->seedData();

        $this->service = app(TimesheetBackdateService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── aturan tanggal ────────────────────────────────────────────────────────

    public function test_past_date_in_open_period_can_be_requested(): void
    {
        $check = $this->check(self::OPEN_DATE);

        $this->assertTrue($check['allowed'], $check['message']);
    }

    public function test_today_and_future_are_not_back_dates(): void
    {
        $this->assertSame('not_past', $this->check('2026-12-04')['code']);
        $this->assertSame('not_past', $this->check('2026-12-07')['code']);
    }

    public function test_passed_period_tells_the_user_to_request_closed_period_first(): void
    {
        $check = $this->check(self::CLOSED_DATE);

        $this->assertFalse($check['allowed']);
        $this->assertSame('needs_closed_period', $check['code']);
        $this->assertSame(
            'This period has already passed, so Back Date is not available yet. Please request Closed Period access for November 2026 first, then submit the Back Date request after it has been approved.',
            $check['message']
        );
        $this->assertSame($this->periodId(11), $check['period_id']);
    }

    public function test_domain_closed_period_needs_closed_period_access(): void
    {
        ReportingPeriod::where('month', 12)->update(['project_status' => 'closed']);

        $this->assertSame('needs_closed_period', $this->check(self::OPEN_DATE)['code']);
    }

    public function test_period_not_yet_opened_by_head_is_not_reported_as_passed(): void
    {
        ReportingPeriod::where('month', 12)->update(['project_status' => 'not_open']);

        $this->assertSame('not_open', $this->check(self::OPEN_DATE)['code']);
    }

    public function test_approved_closed_period_access_unlocks_back_date(): void
    {
        $this->grantClosedPeriod(now()->addDays(10));

        $this->assertTrue($this->check(self::CLOSED_DATE)['allowed']);
    }

    // ── pengajuan ─────────────────────────────────────────────────────────────

    public function test_request_is_refused_for_a_passed_period(): void
    {
        $this->assertRefused('passed', fn () => $this->submitRequest([self::CLOSED_DATE]));
        $this->assertSame(0, TimesheetBackdateRequest::count());
    }

    public function test_request_limits(): void
    {
        $this->assertRefused('at most 5', fn () => $this->submitRequest(
            ['2026-11-23', '2026-11-24', '2026-11-25', '2026-11-26', '2026-11-27', '2026-11-30']
        ));
        $this->assertRefused('you are a member', fn () => $this->service->createRequest(
            self::CONSULTANT, 'project', self::OTHER_PROJECT, [self::OPEN_DATE], 'x'
        ));

        $this->submitRequest([self::OPEN_DATE]);
        $this->assertRefused('already have', fn () => $this->submitRequest(['2026-12-01', self::OPEN_DATE]));
        $this->assertSame(1, TimesheetBackdateRequest::count());
    }

    public function test_two_level_approval_gives_48_hours(): void
    {
        $request = $this->submitRequest([self::OPEN_DATE]);

        $this->assertRefused('no longer waiting for RPMO', fn () => $this->service->rpmoDecide($request, self::RPMO, true, 'ok'));
        $this->assertRefused('your own request', fn () => $this->service->headDecide($request, self::CONSULTANT, true, 'ok'));

        $request = $this->service->headDecide($request, self::HEAD, true, 'ok');
        $this->assertSame('pending_rpmo', $request->status);
        $this->assertNull($this->access(self::OPEN_DATE));

        $request = $this->service->rpmoDecide($request, self::RPMO, true, 'ok');
        $this->assertSame('approved', $request->status);
        $this->assertSame('2026-12-06 10:00', $request->expires_at->format('Y-m-d H:i'));
        $this->assertNotNull($this->access(self::OPEN_DATE));
        $this->assertNull($this->access('2026-12-01'));
        $this->assertSame(['2026-12-02'], array_column($this->service->availableDates(self::CONSULTANT), 'date'));

        Carbon::setTestNow(now()->addHours(49));
        $this->assertNull($this->access(self::OPEN_DATE));
        $this->assertSame([], $this->service->availableDates(self::CONSULTANT));
    }

    public function test_expiry_never_outlives_closed_period_access(): void
    {
        $this->grantClosedPeriod(now()->addHours(20));

        $request = $this->approved([self::CLOSED_DATE]);

        $this->assertSame(now()->addHours(20)->format('Y-m-d H:i'), $request->expires_at->format('Y-m-d H:i'));
    }

    public function test_approval_is_refused_when_the_period_closed_in_the_meantime(): void
    {
        $request = $this->service->headDecide($this->submitRequest([self::OPEN_DATE]), self::HEAD, true, 'ok');
        ReportingPeriod::where('month', 12)->update(['global_status' => 'closed']);

        $this->assertRefused('Cannot approve', fn () => $this->service->rpmoDecide($request, self::RPMO, true, 'ok'));
        $this->assertSame('pending_rpmo', $request->fresh()->status);
    }

    // ── gate timesheet ────────────────────────────────────────────────────────

    public function test_without_back_date_flag_project_timesheet_is_still_dated_today(): void
    {
        $this->approved([self::OPEN_DATE]);

        $response = $this->saveTimesheet(['date' => self::OPEN_DATE]);

        $this->assertSame(201, $response->getStatusCode(), $response->getContent());
        $this->assertSame('2026-12-04', Timesheet::first()->date->toDateString());
        $this->assertNull(Timesheet::first()->backdate_request_id);
    }

    public function test_back_date_without_approval_is_refused(): void
    {
        $response = $this->saveTimesheet(['date' => self::OPEN_DATE, 'is_backdate' => true]);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertStringContainsString('do not have active Back Date access', $response->getData()->message);
        $this->assertSame(0, Timesheet::count());
    }

    public function test_back_date_in_passed_period_returns_the_notice(): void
    {
        $response = $this->saveTimesheet(['date' => self::CLOSED_DATE, 'is_backdate' => true]);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertStringContainsString('request Closed Period access for November 2026 first', $response->getData()->message);
    }

    public function test_closed_period_access_alone_does_not_back_date_a_project_timesheet(): void
    {
        $this->grantClosedPeriod(now()->addDays(10));

        $response = $this->saveTimesheet(['date' => self::CLOSED_DATE, 'is_backdate' => true]);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(0, Timesheet::count());
    }

    public function test_approved_back_date_saves_on_that_date_and_blocks_overlap(): void
    {
        $request = $this->approved([self::OPEN_DATE]);

        $response = $this->saveTimesheet(['date' => self::OPEN_DATE, 'is_backdate' => true]);

        $this->assertSame(201, $response->getStatusCode(), $response->getContent());
        $entry = Timesheet::first();
        $this->assertSame(self::OPEN_DATE, $entry->date->toDateString());
        $this->assertSame($request->id, (int) $entry->backdate_request_id);
        $this->assertSame([2026, 12], [(int) $entry->period_year, (int) $entry->period_month]);

        $again = $this->saveTimesheet(['date' => self::OPEN_DATE, 'is_backdate' => true]);
        $this->assertSame(422, $again->getStatusCode());
        $this->assertStringContainsString('overlaps', $again->getData()->message);
    }

    public function test_expired_access_blocks_edit_and_submit_of_the_draft(): void
    {
        $this->approved([self::OPEN_DATE]);
        $this->saveTimesheet(['date' => self::OPEN_DATE, 'is_backdate' => true]);
        $entry = Timesheet::first();

        $this->assertSame(200, $this->editTimesheet($entry->id, ['description' => 'edited'])->getStatusCode());

        Carbon::setTestNow(now()->addHours(49));

        $edit = $this->editTimesheet($entry->id, ['description' => 'late edit']);
        $this->assertSame(422, $edit->getStatusCode());

        $submit = $this->submitTimesheet($entry->id);
        $this->assertSame(422, $submit->getStatusCode());
        $this->assertStringContainsString('has expired', $submit->getData()->message);
        $this->assertSame('draft', $entry->fresh()->status);
    }

    public function test_period_closed_after_approval_returns_the_notice_on_save(): void
    {
        $this->approved([self::OPEN_DATE]);
        ReportingPeriod::where('month', 12)->update(['global_status' => 'closed']);

        $response = $this->saveTimesheet(['date' => self::OPEN_DATE, 'is_backdate' => true]);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertStringContainsString('request Closed Period access for December 2026 first', $response->getData()->message);
    }

    public function test_back_dated_entry_cannot_move_to_a_project_without_access(): void
    {
        $this->approved([self::OPEN_DATE]);
        $this->saveTimesheet(['date' => self::OPEN_DATE, 'is_backdate' => true]);
        DB::table('delivery_project_employee')->insert(['delivery_projects_id' => self::OTHER_PROJECT, 'employee_id' => self::CONSULTANT]);

        $response = $this->editTimesheet(Timesheet::first()->id, ['delivery_projects_id' => self::OTHER_PROJECT, 'is_without_activity' => true]);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(self::PROJECT, (int) Timesheet::first()->delivery_projects_id);
    }

    public function test_back_dated_entry_cannot_change_into_another_type(): void
    {
        $this->approved([self::OPEN_DATE]);
        $this->saveTimesheet(['date' => self::OPEN_DATE, 'is_backdate' => true]);

        $response = $this->editTimesheet(Timesheet::first()->id, ['delivery_projects_id' => null, 'is_non_project' => true]);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertStringContainsString('must stay a Project timesheet', $response->getData()->message);
    }

    public function test_active_access_allows_submit(): void
    {
        $this->approved([self::OPEN_DATE]);
        $this->saveTimesheet(['date' => self::OPEN_DATE, 'is_backdate' => true]);

        $response = $this->submitTimesheet(Timesheet::first()->id);

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertSame('submitted', Timesheet::first()->status);
    }

    public function test_ordinary_draft_from_an_earlier_day_still_submits(): void
    {
        $this->saveTimesheet([]);
        Carbon::setTestNow(now()->addDays(4));

        $response = $this->submitTimesheet(Timesheet::first()->id);

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
    }

    // ── daftar dan layar approver ─────────────────────────────────────────────

    public function test_closed_period_dropdown_includes_periods_closed_for_the_domain(): void
    {
        ReportingPeriod::where('month', 12)->update(['project_status' => 'closed']);
        $this->actingAsEmployee(self::CONSULTANT);

        $ids = array_column(app(PeriodManagementController::class)->closedPeriods()->getData(true)['data'], 'id');

        $this->assertContains($this->periodId(11), $ids);
        $this->assertContains($this->periodId(12), $ids);
    }

    public function test_open_period_is_not_offered_as_closed(): void
    {
        $this->actingAsEmployee(self::CONSULTANT);

        $ids = array_column(app(PeriodManagementController::class)->closedPeriods()->getData(true)['data'], 'id');

        $this->assertSame([$this->periodId(11)], $ids);
    }

    public function test_queue_scope_and_decision_permissions(): void
    {
        $request    = $this->submitRequest([self::OPEN_DATE]);
        $controller = app(TimesheetBackdateController::class);

        $this->actingAsEmployee(self::OUTSIDER);
        $this->assertSame(403, $controller->queue()->getStatusCode());
        $this->assertSame(403, $controller->headDecide($this->decision('approve'), $request)->getStatusCode());

        $this->actingAsEmployee(self::RPMO);
        $this->assertCount(0, $controller->queue()->getData()->data);
        $this->assertSame(403, $controller->headDecide($this->decision('approve'), $request)->getStatusCode());

        $this->actingAsEmployee(self::HEAD);
        $this->assertCount(1, $controller->queue()->getData()->data);
        $this->assertSame(403, $controller->rpmoDecide($this->decision('approve'), $request)->getStatusCode());
        $this->assertSame(200, $controller->headDecide($this->decision('approve'), $request)->getStatusCode());
        $this->assertCount(0, $controller->queue()->getData()->data);

        $this->actingAsEmployee(self::RPMO);
        $this->assertSame(200, $controller->rpmoDecide($this->decision('reject'), $request->fresh())->getStatusCode());

        $this->actingAsEmployee(self::HEAD);
        $this->assertSame('rejected', $controller->queue()->getData()->data[0]->status);

        $this->assertSame(
            ['late_exception_head_approved', 'late_exception_pending_rpmo', 'late_exception_rejected'],
            DB::table('notifications')->orderBy('type')->pluck('type')->all()
        );
    }

    public function test_submitting_a_request_notifies_the_head(): void
    {
        $this->actingAsEmployee(self::CONSULTANT);

        $response = app(TimesheetBackdateController::class)->store(Request::create('/api/timesheets/backdate', 'POST', [
            'dates' => [self::OPEN_DATE], 'delivery_projects_id' => self::PROJECT, 'notes' => 'Forgot to submit',
        ]));

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertSame([self::HEAD], DB::table('notifications')->where('type', 'late_exception_submitted')->pluck('employee_id')->map(fn ($v) => (int) $v)->all());
    }

    // ── domain Back Date dan izin lihat saja ──────────────────────────────────

    public function test_requester_whose_main_role_is_support_still_goes_to_the_project_head(): void
    {
        $supportHead = $this->addEmployee(80, [RoleId::DELIVERY_SUPPORT_HEAD->value]);
        $this->grant(RoleId::DELIVERY_SUPPORT_HEAD->value, ['rpmo.periods.manage-support']);
        // Role utama Delivery Support User (id terkecil), juga anggota tim Project
        $requester = $this->addEmployee(70, [RoleId::DELIVERY_SUPPORT_USER->value, RoleId::DELIVERY_PROJECT_USER->value]);
        DB::table('delivery_project_employee')->insert(['delivery_projects_id' => self::PROJECT, 'employee_id' => $requester]);

        $this->actingAsEmployee($requester);
        $response = app(TimesheetBackdateController::class)->store(Request::create('/api/timesheets/backdate', 'POST', [
            'dates' => [self::OPEN_DATE], 'delivery_projects_id' => self::PROJECT, 'notes' => 'Forgot to fill',
        ]));

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertSame('project', TimesheetBackdateRequest::first()->domain);
        $this->assertSame([self::HEAD], DB::table('notifications')->where('type', 'late_exception_submitted')->pluck('employee_id')->map(fn ($v) => (int) $v)->all());

        $controller = app(TimesheetBackdateController::class);
        $this->actingAsEmployee($supportHead);
        $this->assertCount(0, $controller->queue()->getData()->data);
        $this->assertSame(403, $controller->headDecide($this->decision('approve'), TimesheetBackdateRequest::first())->getStatusCode());
    }

    public function test_requester_whose_main_role_has_no_period_domain_can_request(): void
    {
        $requester = $this->addEmployee(90, [902]);
        $this->grant(902, ['timesheet.create', 'timesheet.log.project']);
        DB::table('delivery_project_employee')->insert(['delivery_projects_id' => self::PROJECT, 'employee_id' => $requester]);

        $this->actingAsEmployee($requester);
        $response = app(TimesheetBackdateController::class)->store(Request::create('/api/timesheets/backdate', 'POST', [
            'dates' => [self::OPEN_DATE], 'delivery_projects_id' => self::PROJECT, 'notes' => 'Forgot to fill',
        ]));

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertSame('project', TimesheetBackdateRequest::first()->domain);
    }

    public function test_view_only_permission_sees_project_requests_but_cannot_decide(): void
    {
        $viewer = $this->addEmployee(95, [903]);
        $this->grant(903, [LateAccessApproval::VIEW_PROJECT]);
        $request = $this->submitRequest([self::OPEN_DATE]);
        $controller = app(TimesheetBackdateController::class);

        $this->actingAsEmployee($viewer);
        $rows = $controller->queue()->getData()->data;
        $this->assertCount(1, $rows);
        $this->assertFalse($rows[0]->can_decide);
        $this->assertSame(403, $controller->headDecide($this->decision('approve'), $request)->getStatusCode());
        $this->assertSame(403, $controller->rpmoDecide($this->decision('approve'), $request)->getStatusCode());

        // Tetap terlihat setelah Head menyetujui (tahap RPMO), dan Head melihat can_decide hanya di tahapnya
        $this->actingAsEmployee(self::HEAD);
        $this->assertTrue($controller->queue()->getData()->data[0]->can_decide);
        $controller->headDecide($this->decision('approve'), $request);

        $this->actingAsEmployee($viewer);
        $rows = $controller->queue()->getData()->data;
        $this->assertSame('pending_rpmo', $rows[0]->status);
        $this->assertFalse($rows[0]->can_decide);

        $this->actingAsEmployee(self::RPMO);
        $this->assertTrue($controller->queue()->getData()->data[0]->can_decide);

        $this->assertSame(0, DB::table('notifications')->where('employee_id', $viewer)->count());
    }

    public function test_view_only_permission_opens_the_closed_period_queue_without_deciding(): void
    {
        $viewer = $this->addEmployee(95, [903]);
        $this->grant(903, [LateAccessApproval::VIEW_PROJECT]);
        $this->actingAsEmployee(self::CONSULTANT);
        app(PeriodManagementController::class)->createExceptionRequest(Request::create('/x', 'POST', [
            'period_id' => $this->periodId(11), 'notes' => 'Forgot to fill',
        ]));

        $this->actingAsEmployee($viewer);
        $rows = app(PeriodManagementController::class)->listExceptionRequests(Request::create('/x'))->getData()->data;

        $this->assertCount(1, $rows);
        $this->assertFalse($rows[0]->can_decide);
    }

    // ── domain Closed Period dipilih di form ──────────────────────────────────

    public function test_closed_period_form_offers_project_and_support_to_a_support_member_of_a_project(): void
    {
        $requester = $this->addEmployee(70, [RoleId::DELIVERY_SUPPORT_USER->value, RoleId::DELIVERY_PROJECT_USER->value]);

        $this->actingAsEmployee($requester);
        $this->assertSame(['project', 'support'], app(PeriodManagementController::class)->closedPeriods()->getData(true)['domains']);

        $this->actingAsEmployee(self::CONSULTANT);
        $this->assertSame(['project'], app(PeriodManagementController::class)->closedPeriods()->getData(true)['domains']);
    }

    public function test_closed_period_for_project_goes_to_the_project_head_whatever_the_main_role(): void
    {
        $supportHead = $this->addEmployee(80, [RoleId::DELIVERY_SUPPORT_HEAD->value]);
        $this->grant(RoleId::DELIVERY_SUPPORT_HEAD->value, ['rpmo.periods.manage-support']);
        $requester = $this->addEmployee(70, [RoleId::DELIVERY_SUPPORT_USER->value, RoleId::DELIVERY_PROJECT_USER->value]);

        $this->actingAsEmployee($requester);
        $response = app(PeriodManagementController::class)->createExceptionRequest(Request::create('/x', 'POST', [
            'period_id' => $this->periodId(11), 'notes' => 'Forgot to fill', 'domain' => 'project',
        ]));

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertSame('project', PeriodLateExceptionRequest::first()->domain);
        $this->assertSame([self::HEAD], DB::table('notifications')->where('type', 'late_exception_submitted')->pluck('employee_id')->map(fn ($v) => (int) $v)->all());

        $this->actingAsEmployee($supportHead);
        $this->assertCount(0, app(PeriodManagementController::class)->listExceptionRequests(Request::create('/x'))->getData()->data);
    }

    public function test_closed_period_without_a_choice_keeps_the_main_role_domain(): void
    {
        $requester = $this->addEmployee(70, [RoleId::DELIVERY_SUPPORT_USER->value, RoleId::DELIVERY_PROJECT_USER->value]);

        $this->actingAsEmployee($requester);
        app(PeriodManagementController::class)->createExceptionRequest(Request::create('/x', 'POST', [
            'period_id' => $this->periodId(11), 'notes' => 'Forgot to fill',
        ]));

        $this->assertSame('support', PeriodLateExceptionRequest::first()->domain);
    }

    public function test_closed_period_domain_outside_the_choices_is_refused(): void
    {
        $this->actingAsEmployee(self::CONSULTANT);
        $response = app(PeriodManagementController::class)->createExceptionRequest(Request::create('/x', 'POST', [
            'period_id' => $this->periodId(11), 'notes' => 'Forgot to fill', 'domain' => 'support',
        ]));

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(0, PeriodLateExceptionRequest::count());
    }

    public function test_project_closed_period_unlocks_project_timesheets_for_a_support_main_role(): void
    {
        $requester = $this->addEmployee(70, [RoleId::DELIVERY_SUPPORT_USER->value, RoleId::DELIVERY_PROJECT_USER->value]);
        PeriodLateExceptionRequest::create([
            'period_id' => $this->periodId(11), 'employee_id' => $requester, 'domain' => 'project',
            'notes' => 'x', 'status' => 'approved', 'expires_at' => now()->addDays(3),
        ]);
        $periods = app(\App\Services\PeriodService::class);

        $this->assertTrue($periods->canSubmitTimesheet($requester, Carbon::parse(self::CLOSED_DATE), 'project')['allowed']);
        $this->assertFalse($periods->canSubmitTimesheet($requester, Carbon::parse(self::CLOSED_DATE))['allowed']);
    }

    public function test_support_closed_period_opens_the_support_gate_for_a_project_member(): void
    {
        $periods = app(\App\Services\PeriodService::class);
        $gate = fn () => $periods->canSubmitTimesheet(self::CONSULTANT, Carbon::parse(self::CLOSED_DATE), 'support')['allowed'];
        $this->assertFalse($gate());

        PeriodLateExceptionRequest::create([
            'period_id' => $this->periodId(11), 'employee_id' => self::CONSULTANT, 'domain' => 'support',
            'notes' => 'x', 'status' => 'approved', 'expires_at' => now()->addDays(3),
        ]);

        $this->assertTrue($gate());
    }

    // ── alur penuh dan notifikasi ─────────────────────────────────────────────

    public function test_back_date_flow_notifies_the_right_person_at_every_step(): void
    {
        $this->actingAsEmployee(self::CONSULTANT);
        app(TimesheetBackdateController::class)->store(Request::create('/x', 'POST', [
            'dates' => [self::OPEN_DATE], 'delivery_projects_id' => self::PROJECT, 'notes' => 'Forgot',
        ]));
        $row = TimesheetBackdateRequest::first();
        $this->assertNotified('late_exception_submitted', self::HEAD, LateAccessApproval::PERIOD_LINK);

        $this->actingAsEmployee(self::HEAD);
        $this->assertSame(200, app(TimesheetBackdateController::class)->headDecide($this->decision('approve'), $row)->getStatusCode());
        $this->assertNotified('late_exception_head_approved', self::CONSULTANT, '/calendar/timesheets');
        $this->assertNotified('late_exception_pending_rpmo', self::RPMO, LateAccessApproval::PERIOD_LINK);

        $this->actingAsEmployee(self::RPMO);
        $this->assertSame(200, app(TimesheetBackdateController::class)->rpmoDecide($this->decision('approve'), $row->fresh())->getStatusCode());
        $this->assertNotified('late_exception_approved', self::CONSULTANT, '/calendar/timesheets');
        $this->assertSame(201, $this->saveTimesheet(['date' => self::OPEN_DATE, 'is_backdate' => true])->getStatusCode());
    }

    public function test_closed_period_flow_notifies_the_right_person_at_every_step(): void
    {
        $this->actingAsEmployee(self::CONSULTANT);
        $periods = app(PeriodManagementController::class);
        $this->assertSame(200, $periods->createExceptionRequest($this->closedRequest())->getStatusCode());
        $row = PeriodLateExceptionRequest::first();
        $this->assertNotified('late_exception_submitted', self::HEAD, LateAccessApproval::PERIOD_LINK);

        $this->actingAsEmployee(self::HEAD);
        $this->assertSame(200, $periods->headDecideRequest($this->decision('approve'), $row)->getStatusCode());
        $this->assertNotified('late_exception_head_approved', self::CONSULTANT, '/calendar/timesheets');
        $this->assertNotified('late_exception_pending_rpmo', self::RPMO, LateAccessApproval::PERIOD_LINK);

        $this->actingAsEmployee(self::RPMO);
        $response = $periods->rpmoDecideRequest(Request::create('/x', 'POST', [
            'decision' => 'approve', 'notes' => 'ok', 'expires_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
        ]), $row->fresh());
        $this->assertSame(200, $response->getStatusCode());
        $this->assertNotified('late_exception_approved', self::CONSULTANT, '/calendar/timesheets');
        $this->assertTrue(app(\App\Services\PeriodService::class)
            ->canSubmitTimesheet(self::CONSULTANT, Carbon::parse(self::CLOSED_DATE), 'project')['allowed']);
    }

    public function test_rejection_tells_the_requester_the_reason(): void
    {
        $row = $this->submitRequest([self::OPEN_DATE]);
        $this->actingAsEmployee(self::HEAD);
        app(TimesheetBackdateController::class)->headDecide($this->decision('reject'), $row);

        $this->assertNotified('late_exception_head_rejected', self::CONSULTANT, '/calendar/timesheets');
        $this->assertStringContainsString('Reason: checked',
            DB::table('notifications')->where('type', 'late_exception_head_rejected')->value('preview'));
    }

    // ── keamanan keputusan dan pengajuan ──────────────────────────────────────

    public function test_nobody_decides_their_own_closed_period_request(): void
    {
        $periods = app(\App\Services\PeriodService::class);
        $row = $periods->createLateExceptionRequest($this->periodId(11), self::HEAD, 'project', 'x');
        $this->actingAsEmployee(self::HEAD);
        $controller = app(PeriodManagementController::class);

        $this->assertFalse($controller->listExceptionRequests(Request::create('/x'))->getData()->data[0]->can_decide);
        $response = $controller->headDecideRequest($this->decision('approve'), $row);
        $this->assertSame(422, $response->getStatusCode());
        $this->assertStringContainsString('your own request', $response->getData()->message);
        $this->assertSame('pending_head', $row->fresh()->status);
    }

    public function test_second_decision_on_a_stale_closed_period_row_is_refused(): void
    {
        $periods = app(\App\Services\PeriodService::class);
        $row = $periods->createLateExceptionRequest($this->periodId(11), self::CONSULTANT, 'project', 'x');
        $stale = PeriodLateExceptionRequest::find($row->id);
        $periods->headApproveLateRequest($row, self::HEAD, 1, 'ok');

        try {
            $periods->headRejectLateRequest($stale, self::HEAD, 1, 'no');
            $this->fail('The second decision should have been refused.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('no longer waiting for Head', $e->getMessage());
        }
        $this->assertSame('pending_rpmo', $row->fresh()->status);
    }

    public function test_closed_period_request_needs_the_create_timesheet_permission(): void
    {
        $this->actingAsEmployee($this->addEmployee(97, [RoleId::DELIVERY_SUPPORT_USER->value]));
        $response = app(PeriodManagementController::class)->createExceptionRequest($this->closedRequest());

        $this->assertSame(403, $response->getStatusCode());
        $this->assertStringContainsString('permission to request late access', $response->getData()->message);
        $this->assertSame(0, PeriodLateExceptionRequest::count());
    }

    public function test_reminder_without_a_project_head_is_reported_and_not_counted(): void
    {
        $viewer = $this->addEmployee(95, [903]);
        $this->grant(903, [LateAccessApproval::VIEW_PROJECT]);
        $row = $this->submitRequest([self::OPEN_DATE]);
        DB::table('employee_role_assignment')->where('employee_id', self::HEAD)->delete();
        $this->actingAsEmployee($viewer);
        $controller = app(PeriodManagementController::class);

        $response = $controller->remindHead('back_date', $row->id);
        $this->assertSame(422, $response->getStatusCode());
        $this->assertStringContainsString('No Project Head', $response->getData()->message);
        $this->assertSame(422, $controller->remindHead('back_date', $row->id)->getStatusCode());
    }

    private function closedRequest(): Request
    {
        return Request::create('/x', 'POST', ['period_id' => $this->periodId(11), 'notes' => 'Forgot to fill']);
    }

    private function assertNotified(string $type, int $employeeId, string $link): void
    {
        $this->assertSame(
            [[$employeeId, $link]],
            DB::table('notifications')->where('type', $type)->get()->map(fn ($n) => [(int) $n->employee_id, $n->link])->all(),
            $type
        );
    }

    // ── pengingat dari pemantau ───────────────────────────────────────────────

    public function test_viewer_can_remind_the_project_head_once_a_day(): void
    {
        $viewer = $this->addEmployee(95, [903]);
        $this->grant(903, [LateAccessApproval::VIEW_PROJECT]);
        $request    = $this->submitRequest([self::OPEN_DATE]);
        $controller = app(PeriodManagementController::class);

        $this->actingAsEmployee($viewer);
        $this->assertTrue(app(TimesheetBackdateController::class)->queue()->getData()->data[0]->can_remind);
        $this->assertSame(200, $controller->remindHead('back_date', $request->id)->getStatusCode());
        $this->assertSame(429, $controller->remindHead('back_date', $request->id)->getStatusCode());

        $row = app(TimesheetBackdateController::class)->queue()->getData()->data[0];
        $this->assertFalse($row->can_remind);
        $this->assertNotNull($row->reminded_at);
        $this->assertSame([self::HEAD], DB::table('notifications')->where('type', 'late_exception_reminder')->pluck('employee_id')->map(fn ($v) => (int) $v)->all());
        // Pengingat tidak mengubah permintaan: tetap menunggu Head.
        $this->assertSame('pending_head', $request->fresh()->status);
        $this->assertNull($request->fresh()->rejected_at);

        Carbon::setTestNow(now()->addHours(25));
        $this->assertSame(200, $controller->remindHead('back_date', $request->id)->getStatusCode());
    }

    public function test_reminder_needs_the_view_permission_and_a_request_waiting_for_the_head(): void
    {
        $viewer  = $this->addEmployee(95, [903]);
        $this->grant(903, [LateAccessApproval::VIEW_PROJECT]);
        $request = $this->submitRequest([self::OPEN_DATE]);
        $controller = app(PeriodManagementController::class);

        $this->actingAsEmployee(self::CONSULTANT);
        $this->assertSame(403, $controller->remindHead('back_date', $request->id)->getStatusCode());

        $this->service->headDecide($request, self::HEAD, true, 'ok');
        $this->actingAsEmployee($viewer);
        $this->assertSame(422, $controller->remindHead('back_date', $request->id)->getStatusCode());
        $this->assertSame(0, DB::table('notifications')->where('type', 'late_exception_reminder')->count());
    }

    public function test_viewer_can_remind_about_a_closed_period_request(): void
    {
        $viewer = $this->addEmployee(95, [903]);
        $this->grant(903, [LateAccessApproval::VIEW_PROJECT]);
        $this->actingAsEmployee(self::CONSULTANT);
        app(PeriodManagementController::class)->createExceptionRequest(Request::create('/x', 'POST', [
            'period_id' => $this->periodId(11), 'notes' => 'Forgot to fill',
        ]));

        $this->actingAsEmployee($viewer);
        $controller = app(PeriodManagementController::class);
        $this->assertTrue($controller->listExceptionRequests(Request::create('/x'))->getData()->data[0]->can_remind);
        $this->assertSame(200, $controller->remindHead('closed_period', PeriodLateExceptionRequest::first()->id)->getStatusCode());
    }

    public function test_project_head_with_the_view_permission_does_not_remind_himself(): void
    {
        $this->grant(RoleId::DELIVERY_PROJECT_HEAD->value, [LateAccessApproval::VIEW_PROJECT]);
        $request = $this->submitRequest([self::OPEN_DATE]);
        $this->actingAsEmployee(self::CONSULTANT);
        app(PeriodManagementController::class)->createExceptionRequest(Request::create('/x', 'POST', [
            'period_id' => $this->periodId(11), 'notes' => 'Forgot to fill',
        ]));

        $this->actingAsEmployee(self::HEAD);
        $controller = app(PeriodManagementController::class);
        $backDate   = app(TimesheetBackdateController::class)->queue()->getData()->data[0];
        $closed     = $controller->listExceptionRequests(Request::create('/x'))->getData()->data[0];

        $this->assertTrue($backDate->can_decide);
        $this->assertFalse($backDate->can_remind);
        $this->assertTrue($closed->can_decide);
        $this->assertFalse($closed->can_remind);
        $this->assertSame(422, $controller->remindHead('back_date', $request->id)->getStatusCode());
        $this->assertSame(422, $controller->remindHead('closed_period', PeriodLateExceptionRequest::first()->id)->getStatusCode());
        $this->assertSame(0, DB::table('notifications')->where('type', 'late_exception_reminder')->count());
    }

    public function test_resubmitted_closed_period_request_can_be_reminded_again(): void
    {
        $viewer = $this->addEmployee(95, [903]);
        $this->grant(903, [LateAccessApproval::VIEW_PROJECT]);
        $periods = app(\App\Services\PeriodService::class);
        $request = $periods->createLateExceptionRequest($this->periodId(11), self::CONSULTANT, 'project', 'x');

        $this->actingAsEmployee($viewer);
        $controller = app(PeriodManagementController::class);
        $this->assertSame(200, $controller->remindHead('closed_period', $request->id)->getStatusCode());

        $request->update(['status' => 'rejected']);
        $periods->createLateExceptionRequest($this->periodId(11), self::CONSULTANT, 'project', 'y');
        $this->assertSame(200, $controller->remindHead('closed_period', $request->id)->getStatusCode());
    }

    public function test_back_date_routes_are_not_swallowed_by_the_timesheet_id_route(): void
    {
        foreach (['options', 'check', 'mine', 'available'] as $action) {
            $route = Route::getRoutes()->match(Request::create("/api/timesheets/backdate/{$action}", 'GET'));
            $this->assertStringContainsString("TimesheetBackdateController@{$action}", $route->getActionName());
        }
    }

    // ── helper ────────────────────────────────────────────────────────────────

    private function check(string $date): array
    {
        return $this->service->checkDate(self::CONSULTANT, 'project', Carbon::parse($date));
    }

    private function submitRequest(array $dates): TimesheetBackdateRequest
    {
        return $this->service->createRequest(self::CONSULTANT, 'project', self::PROJECT, $dates, 'Forgot to submit');
    }

    private function approved(array $dates): TimesheetBackdateRequest
    {
        $request = $this->service->headDecide($this->submitRequest($dates), self::HEAD, true, 'ok');

        return $this->service->rpmoDecide($request, self::RPMO, true, 'ok');
    }

    private function access(string $date)
    {
        return $this->service->activeAccess(self::CONSULTANT, self::PROJECT, Carbon::parse($date));
    }

    private function assertRefused(string $needle, callable $action): void
    {
        try {
            $action();
            $this->fail("Expected refusal containing: {$needle}");
        } catch (BackdateNotAllowedException $e) {
            $this->assertStringContainsString($needle, $e->getMessage());
        }
    }

    private function periodId(int $month): int
    {
        return (int) ReportingPeriod::where('month', $month)->value('id');
    }

    private function grantClosedPeriod(Carbon $until): void
    {
        PeriodLateExceptionRequest::create([
            'period_id' => $this->periodId(11), 'employee_id' => self::CONSULTANT, 'domain' => 'project',
            'notes' => 'x', 'status' => 'approved', 'expires_at' => $until,
        ]);
    }

    // ── tempat persetujuan Head ───────────────────────────────────────────────

    public function test_project_head_who_approves_project_timesheets_decides_in_timesheets(): void
    {
        $this->grant(RoleId::DELIVERY_PROJECT_HEAD->value, ['calendar.timesheets', 'timesheet.approve.project']);
        $head = Employee::find(self::HEAD);

        $this->assertTrue(LateAccessApproval::projectHeadUsesTimesheets($head));
        $this->assertSame(LateAccessApproval::TIMESHEET_LINK, LateAccessApproval::headLink($head, 'project'));
        $this->assertSame(LateAccessApproval::PERIOD_LINK, LateAccessApproval::headLink($head, 'support'));
    }

    public function test_head_without_the_approval_page_stays_in_period_management(): void
    {
        $this->grant(RoleId::DELIVERY_PROJECT_HEAD->value, ['calendar.timesheets']);
        $head = Employee::find(self::HEAD);

        $this->assertFalse(LateAccessApproval::projectHeadUsesTimesheets($head));
        $this->assertSame(LateAccessApproval::PERIOD_LINK, LateAccessApproval::headLink($head, 'project'));
    }

    public function test_rpmo_and_consultant_do_not_get_the_timesheet_tab(): void
    {
        $this->grant(900, ['calendar.timesheets', 'timesheet.approve.project']);
        $this->grant(RoleId::DELIVERY_PROJECT_USER->value, ['calendar.timesheets']);

        $this->assertFalse(LateAccessApproval::projectHeadUsesTimesheets(Employee::find(self::RPMO)));
        $this->assertFalse(LateAccessApproval::projectHeadUsesTimesheets(Employee::find(self::CONSULTANT)));
    }

    public function test_viewer_sees_late_access_in_own_timesheets_without_rpmo(): void
    {
        $viewer = $this->addEmployee(95, [903]);
        $this->grant(903, ['calendar.timesheets', LateAccessApproval::VIEW_PROJECT]);

        $this->assertTrue(LateAccessApproval::viewerUsesTimesheets(Employee::find($viewer)));
        $this->assertFalse(Employee::find($viewer)->canAccessMenu('rpmo.periods'));
        $this->assertFalse(LateAccessApproval::projectHeadUsesTimesheets(Employee::find($viewer)));
    }

    public function test_view_tab_needs_both_the_page_and_the_permission(): void
    {
        $noPage = $this->addEmployee(95, [903]);
        $this->grant(903, [LateAccessApproval::VIEW_PROJECT]);
        $noPerm = $this->addEmployee(96, [904]);
        $this->grant(904, ['calendar.timesheets']);

        $this->assertFalse(LateAccessApproval::viewerUsesTimesheets(Employee::find($noPage)));
        $this->assertFalse(LateAccessApproval::viewerUsesTimesheets(Employee::find($noPerm)));
        $this->assertFalse(LateAccessApproval::viewerUsesTimesheets(null));
    }

    public function test_project_head_keeps_the_decision_view_even_with_the_view_permission(): void
    {
        $this->grant(RoleId::DELIVERY_PROJECT_HEAD->value, ['calendar.timesheets', 'timesheet.approve.project', LateAccessApproval::VIEW_PROJECT]);
        $head = Employee::find(self::HEAD);

        $this->assertTrue(LateAccessApproval::projectHeadUsesTimesheets($head));
        $this->assertFalse(LateAccessApproval::viewerUsesTimesheets($head));
    }

    public function test_view_permission_is_registered_under_calendar_timesheets(): void
    {
        $page = DB::table('menu')->insertGetId(['name' => 'Timesheets', 'slug' => 'calendar.timesheets']);
        DB::table('employee_role')->insertOrIgnore(['id' => RoleId::EC_ADMINISTRATOR->value, 'name' => 'EC Administrator']);

        (require base_path('database/migrations/2026_12_09_000001_add_late_access_view_project_permission.php'))->up();

        $menu = DB::table('menu')->where('slug', LateAccessApproval::VIEW_PROJECT)->first();
        $this->assertNotNull($menu);
        $this->assertSame($page, (int) $menu->parent_id);
        $this->assertSame([RoleId::EC_ADMINISTRATOR->value],
            DB::table('role_menu')->where('menu_id', $menu->id)->pluck('role_id')->map(fn ($r) => (int) $r)->all());
    }

    public function test_new_back_date_request_sends_the_head_to_the_timesheet_tab(): void
    {
        $this->grant(RoleId::DELIVERY_PROJECT_HEAD->value, ['calendar.timesheets', 'timesheet.approve.project']);
        $this->actingAsEmployee(self::CONSULTANT);

        $response = app(TimesheetBackdateController::class)->store(Request::create('/api/timesheets/backdate', 'POST', [
            'delivery_projects_id' => self::PROJECT, 'dates' => [self::OPEN_DATE], 'notes' => 'Forgot to fill',
        ]));

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertSame(
            LateAccessApproval::TIMESHEET_LINK,
            DB::table('notifications')->where('employee_id', self::HEAD)->value('link')
        );
    }

    private const SUPPORT_ROLES = [RoleId::DELIVERY_SUPPORT_USER->value, RoleId::DELIVERY_SUPPORT_HEAD->value];

    /** Karyawan baru dengan role berurutan (role pertama = role utama di sesi). */
    private function addEmployee(int $id, array $roleIds): int
    {
        DB::table('employee')->insert(['employee_id' => $id]);
        foreach ($roleIds as $role) {
            if (!DB::table('employee_role')->where('id', $role)->exists()) {
                DB::table('employee_role')->insert(['id' => $role, 'name' => "Role {$role}", 'period_domain' => match (true) {
                    in_array($role, self::SUPPORT_ROLES, true) => 'support',
                    in_array($role, [RoleId::DELIVERY_PROJECT_USER->value, RoleId::DELIVERY_PROJECT_HEAD->value], true) => 'project',
                    default => null,
                }]);
            }
            DB::table('employee_role_assignment')->insert(['employee_id' => $id, 'role_id' => $role]);
        }

        return $id;
    }

    public function test_period_domain_follows_the_main_role(): void
    {
        $periods = app(\App\Services\PeriodService::class);
        $requester = $this->addEmployee(70, [RoleId::DELIVERY_PROJECT_USER->value, RoleId::DELIVERY_SUPPORT_USER->value]);

        $this->assertSame('project', $periods->getDomainForEmployee($requester));
    }

    public function test_location_of_a_project_timesheet_follows_presence(): void
    {
        DB::table('delivery_projects')->where('id', self::PROJECT)->update(['location_name' => 'Gedung Klien']);

        $this->assertSame(422, $this->saveTimesheet(['presence' => 'remote', 'location' => 'Cafe'])->getStatusCode());
        $this->assertSame(201, $this->saveTimesheet(['presence' => 'onsite', 'location' => 'ketikan lain', 'start_time' => '08:00', 'end_time' => '10:00'])->getStatusCode());
        $this->assertSame('Gedung Klien', DB::table('timesheets')->orderByDesc('id')->value('location'));
        $this->assertSame(201, $this->saveTimesheet(['presence' => 'remote', 'location' => 'Rumah', 'start_time' => '13:00', 'end_time' => '15:00'])->getStatusCode());
        $this->assertSame('Rumah', DB::table('timesheets')->orderByDesc('id')->value('location'));
    }

    public function test_location_rule_keeps_an_old_entry_until_it_is_changed(): void
    {
        DB::table('delivery_projects')->where('id', self::PROJECT)->update(['location_name' => 'Gedung Klien']);
        $old = (object) ['delivery_projects_id' => self::PROJECT, 'presence' => 'Remote', 'location' => 'WFH'];
        $data = ['delivery_projects_id' => self::PROJECT, 'presence' => 'remote', 'location' => 'WFH'];

        $this->assertNull(\App\Services\TimesheetFormService::applyLocationRule($data, $old)[0]);
        $data['location'] = 'Cafe';
        $this->assertNotNull(\App\Services\TimesheetFormService::applyLocationRule($data, $old)[0]);
        $data = ['delivery_projects_id' => self::PROJECT, 'presence' => 'onsite', 'location' => 'apa saja'];
        \App\Services\TimesheetFormService::applyLocationRule($data, $old);
        $this->assertSame('Gedung Klien', $data['location']);
    }

    public function test_reviewer_may_change_the_onsite_location(): void
    {
        DB::table('delivery_projects')->where('id', self::PROJECT)->update(['location_name' => 'Gedung Klien']);
        foreach (['Gudang Cabang' => 'Gudang Cabang', '' => 'Gedung Klien'] as $typed => $expected) {
            $data = ['delivery_projects_id' => self::PROJECT, 'presence' => 'onsite', 'location' => $typed];
            \App\Services\TimesheetFormService::applyLocationRule($data, null, true);
            $this->assertSame($expected, $data['location']);
        }
    }

    public function test_hybrid_presence_is_refused(): void
    {
        $this->assertSame(422, $this->saveTimesheet(['presence' => 'hybrid', 'location' => 'Cafe'])->getStatusCode());
    }

    public function test_gps_addresses_are_filled_later_by_the_command_not_on_save(): void
    {
        \Illuminate\Support\Facades\Http::fake(['nominatim.openstreetmap.org/*' => \Illuminate\Support\Facades\Http::response(['display_name' => 'Jalan Contoh, Surabaya'])]);
        $this->assertSame(201, $this->saveTimesheet(['presence' => 'remote', 'location' => 'Rumah', 'gps_latitude' => -7.25, 'gps_longitude' => 112.75])->getStatusCode());
        \Illuminate\Support\Facades\Http::assertNothingSent();
        $this->assertNull(DB::table('timesheets')->orderByDesc('id')->value('gps_address'));

        $this->artisan('timesheets:geocode-missing')->assertSuccessful();
        $this->assertSame('Jalan Contoh, Surabaya', DB::table('timesheets')->orderByDesc('id')->value('gps_address'));
    }

    // ── pengaturan, Approve All, pengingat pemohon ────────────────────────────

    private function settings(array $override = []): array
    {
        return LateAccessSettings::save(array_merge(LateAccessSettings::DEFAULTS, $override));
    }

    public function test_access_duration_follows_the_settings(): void
    {
        $this->assertSame('for 2 days after approval', LateAccessSettings::durationLabel());

        $this->settings(['days' => 5]);
        $this->assertSame('2026-12-09 10:00', LateAccessSettings::expiry()->format('Y-m-d H:i'));

        $this->settings(['mode' => 'date', 'days' => 3, 'deadline' => '2026-12-08T17:00']);
        $this->assertSame('2026-12-08 17:00', $this->approved([self::OPEN_DATE])->expires_at->format('Y-m-d H:i'));

        // Deadline yang sudah lewat kembali ke jumlah hari.
        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->assertSame('2026-12-13 10:00', LateAccessSettings::expiry()->format('Y-m-d H:i'));
    }

    public function test_only_rpmo_changes_the_settings(): void
    {
        $request = fn () => Request::create('/x', 'POST', ['days' => 4] + LateAccessSettings::DEFAULTS);

        $this->actingAsEmployee(self::HEAD);
        $this->assertSame(403, app(PeriodManagementController::class)->saveLateAccessSettings($request())->getStatusCode());
        $this->assertSame(2, LateAccessSettings::get()['days']);

        $this->actingAsEmployee(self::RPMO);
        $this->assertSame(200, app(PeriodManagementController::class)->saveLateAccessSettings($request())->getStatusCode());
        $this->assertSame(4, LateAccessSettings::get()['days']);
        $this->assertSame('link', LateAccessSettings::get()['show']);
        $this->settings(['show' => 'hide']);
        $this->assertSame('hide', LateAccessSettings::get()['show']);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(PeriodManagementController::class)->saveLateAccessSettings(
            Request::create('/x', 'POST', ['mode' => 'date', 'deadline' => '2026-12-01T10:00'] + LateAccessSettings::DEFAULTS)
        );
    }

    public function test_approve_many_skips_nothing_and_reports_failures(): void
    {
        $a = $this->submitRequest([self::OPEN_DATE]);
        $b = $this->submitRequest(['2026-12-01']);
        $approve = fn (array $items) => app(PeriodManagementController::class)->approveMany(Request::create('/x', 'POST', ['items' => $items]));
        $item = fn ($r, string $level) => ['type' => 'back_date', 'id' => $r->id, 'level' => $level];

        $this->actingAsEmployee(self::HEAD);
        $response = $approve([$item($a, 'head'), $item($b, 'head')]);
        $this->assertSame('2 requests approved. Waiting for RPMO approval.', $response->getData(true)['message']);
        // Head tidak bisa memakai jalur ini untuk tahap RPMO.
        $this->assertSame(422, $approve([$item($a, 'rpmo')])->getStatusCode());
        $this->assertSame('pending_rpmo', $a->fresh()->status);

        $this->actingAsEmployee(self::RPMO);
        $this->service->rpmoDecide($b, self::RPMO, false, 'no');
        $data = $approve([$item($a, 'rpmo'), $item($b, 'rpmo')])->getData(true);
        $this->assertSame([1, 1], [$data['approved'], $data['failed']]);
        $this->assertStringContainsString('no longer waiting for RPMO', $data['message']);
        $this->assertSame(['approved', 'rejected'], [$a->fresh()->status, $b->fresh()->status]);
        $this->assertNull($a->fresh()->rpmo_notes);
    }

    public function test_closed_period_approval_uses_the_settings_without_a_deadline(): void
    {
        $row = PeriodLateExceptionRequest::create(['period_id' => $this->periodId(11), 'employee_id' => self::CONSULTANT, 'domain' => 'project', 'notes' => 'x', 'status' => 'pending_rpmo']);
        $this->actingAsEmployee(self::RPMO);

        $response = app(PeriodManagementController::class)->rpmoDecideRequest(Request::create('/x', 'POST', ['decision' => 'approve']), $row);

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertSame('2026-12-06 10:00', $row->fresh()->expires_at->format('Y-m-d H:i'));
    }

    public function test_notes_are_required_for_rejection_and_optionally_for_approval(): void
    {
        $rule = fn (string $decision) => LateAccessApproval::notesRule(Request::create('/x', 'POST', ['decision' => $decision]));

        $this->assertSame('nullable|string|max:1000', $rule('approve'));
        $this->assertSame('required|string|max:1000', $rule('reject'));
        $this->settings(['notes' => 'optional']);
        $this->assertSame('nullable|string|max:1000', $rule('approve'));
        $this->settings(['notes' => 'required']);
        $this->assertSame('required|string|max:1000', $rule('approve'));
    }

    public function test_requester_reason_follows_the_settings(): void
    {
        $this->actingAsEmployee(self::CONSULTANT);
        $submit = fn (string $date) => app(TimesheetBackdateController::class)->store(Request::create('/x', 'POST', [
            'dates' => [$date], 'delivery_projects_id' => self::PROJECT,
        ]));

        foreach (['optional' => self::OPEN_DATE, 'off' => '2026-12-01'] as $mode => $date) {
            $this->settings(['reason' => $mode]);
            $response = $submit($date);
            $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        }
        $this->assertSame(['', ''], TimesheetBackdateRequest::orderBy('id')->pluck('notes')->all());
        $this->assertStringNotContainsString('Notes:', DB::table('notifications')->orderByDesc('id')->value('preview'));

        $this->settings(['reason' => 'required']);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $submit('2026-12-02');
    }

    public function test_reminder_times_follow_the_approval(): void
    {
        $times = fn (string $at) => array_map(fn ($t) => $t->format('d H:i'), LateAccessSettings::reminderTimes(Carbon::parse($at), Carbon::parse($at)->addDays(2)));

        $this->assertSame(['04 12:00', '04 17:30', '05 09:00'], $times('2026-12-04 10:00'));
        $this->assertSame(['04 17:30', '05 09:00'], $times('2026-12-04 16:00'));
        $this->assertSame(['05 09:00'], $times('2026-12-04 19:00'));
        $this->settings(['remind' => false]);
        $this->assertSame([], $times('2026-12-04 10:00'));
    }

    public function test_only_the_requester_is_reminded_until_the_timesheet_is_submitted(): void
    {
        $this->approved([self::OPEN_DATE]);
        $this->approved(['2026-12-01']);
        $run = function (string $at): int {
            Carbon::setTestNow(Carbon::parse($at, 'Asia/Jakarta'));
            $this->artisan('notifications:late-access-reminders')->assertSuccessful();

            return DB::table('notifications')->where('type', 'late_access_fill_reminder')->count();
        };

        $this->assertSame(0, $run('2026-12-04 11:55:00'));
        $this->assertSame(1, $run('2026-12-04 12:00:00'), 'dua permintaan digabung dalam satu notifikasi');
        $this->assertSame(1, $run('2026-12-04 12:05:00'));
        $this->assertSame([self::CONSULTANT], DB::table('notifications')->where('type', 'late_access_fill_reminder')->pluck('employee_id')->map(fn ($v) => (int) $v)->all());

        $entry = fn (string $date, string $status) => DB::table('timesheets')->insertGetId(['employee_id' => self::CONSULTANT, 'delivery_projects_id' => self::PROJECT, 'date' => $date, 'status' => $status]);
        $entry('2026-12-01', 'submitted');
        $draft = $entry(self::OPEN_DATE, 'draft');
        $this->assertSame(2, $run('2026-12-04 17:30:00'), 'draft belum dihitung terisi');
        $this->assertStringNotContainsString('1 Dec 2026', DB::table('notifications')->where('type', 'late_access_fill_reminder')->orderByDesc('id')->value('preview'));

        DB::table('timesheets')->where('id', $draft)->update(['status' => 'submitted']);
        $this->assertSame(2, $run('2026-12-05 09:00:00'));
    }

    private function grant(int $roleId, array $slugs): void
    {
        foreach ($slugs as $slug) {
            $menu = DB::table('menu')->where('slug', $slug)->value('id')
                ?? DB::table('menu')->insertGetId(['name' => $slug, 'slug' => $slug]);
            DB::table('role_menu')->insert(['role_id' => $roleId, 'menu_id' => $menu, 'can_view' => true]);
        }
    }

    private function actingAsEmployee(int $id): void
    {
        $roles = DB::table('employee_role_assignment')->where('employee_id', $id)->pluck('role_id')->map(fn ($v) => (int) $v)->all();
        session(['user' => ['id' => $id, 'name' => "EMP{$id}", 'role' => ['id' => $roles[0]], 'role_ids' => $roles]]);
    }

    private function payload(array $override): array
    {
        return array_merge([
            'employee_id' => self::CONSULTANT, 'date' => '2026-12-04', 'start_time' => '08:00', 'end_time' => '17:00',
            'description' => 'Config MM Inventory', 'delivery_projects_id' => self::PROJECT, 'activity_id' => 3,
            'presence' => 'onsite', 'location' => 'Kantor EC', 'gps_latitude' => -6.2, 'gps_longitude' => 106.8,
        ], $override);
    }

    private function saveTimesheet(array $override)
    {
        $this->actingAsEmployee(self::CONSULTANT);

        return app(TimesheetController::class)->store(Request::create('/api/timesheets', 'POST', $this->payload($override)));
    }

    private function editTimesheet(int $id, array $override)
    {
        $this->actingAsEmployee(self::CONSULTANT);
        $date = Timesheet::find($id)->date->toDateString();

        return app(TimesheetController::class)->update(
            Request::create("/api/timesheets/{$id}/update", 'POST', $this->payload(['date' => $date] + $override)), $id
        );
    }

    private function submitTimesheet(int $id)
    {
        $this->actingAsEmployee(self::CONSULTANT);

        return app(TimesheetController::class)->submit($id);
    }

    private function decision(string $decision): Request
    {
        return Request::create('/decide', 'POST', ['decision' => $decision, 'notes' => 'checked']);
    }

    private function seedData(): void
    {
        $roles = [
            self::CONSULTANT => RoleId::DELIVERY_PROJECT_USER->value,
            self::HEAD       => RoleId::DELIVERY_PROJECT_HEAD->value,
            self::RPMO       => 900,
            self::OUTSIDER   => 901,
        ];
        foreach ($roles as $employee => $role) {
            DB::table('employee')->insert(['employee_id' => $employee]);
            // Domain periode kini diatur per role (employee_role.period_domain), bukan dari ID role.
            $isProject = in_array($role, [RoleId::DELIVERY_PROJECT_USER->value, RoleId::DELIVERY_PROJECT_HEAD->value], true);
            DB::table('employee_role')->insert([
                'id'            => $role,
                'name'          => "Role {$role}",
                'period_domain' => $isProject ? 'project' : (in_array($role, self::SUPPORT_ROLES, true) ? 'support' : null),
            ]);
            DB::table('employee_role_assignment')->insert(['employee_id' => $employee, 'role_id' => $role]);
        }

        $grants = [
            'timesheet.create'            => [RoleId::DELIVERY_PROJECT_USER->value],
            'timesheet.log.project'       => [RoleId::DELIVERY_PROJECT_USER->value],
            'timesheet.log.non_project'   => [RoleId::DELIVERY_PROJECT_USER->value],
            'rpmo.periods.manage-project' => [RoleId::DELIVERY_PROJECT_HEAD->value],
            'rpmo.periods.manage-global'  => [900],
        ];
        foreach ($grants as $slug => $roleIds) {
            $menu = DB::table('menu')->insertGetId(['name' => $slug, 'slug' => $slug]);
            foreach ($roleIds as $role) {
                DB::table('role_menu')->insert(['role_id' => $role, 'menu_id' => $menu, 'can_view' => true]);
            }
        }

        DB::table('delivery_projects')->insert([
            ['id' => self::PROJECT, 'name' => 'Project Demo', 'category' => 'Open', 'is_closed' => false],
            ['id' => self::OTHER_PROJECT, 'name' => 'Other Project', 'category' => 'Open', 'is_closed' => false],
        ]);
        DB::table('delivery_project_employee')->insert(['delivery_projects_id' => self::PROJECT, 'employee_id' => self::CONSULTANT]);
        DB::table('delivery_project_activities')->insert([
            'id' => 3, 'delivery_projects_id' => self::PROJECT, 'name' => 'MM Inventory Configuration',
            'start_date' => '2026-10-01', 'end_date' => '2026-12-31',
        ]);
        DB::table('activity_employee')->insert(['delivery_project_activity_id' => 3, 'employee_id' => self::CONSULTANT]);

        foreach ([[11, '2026-10-21', '2026-11-20', 'closed'], [12, '2026-11-21', '2026-12-20', 'open']] as [$month, $start, $end, $status]) {
            DB::table('reporting_periods')->insert([
                'year' => 2026, 'month' => $month, 'start_date' => $start, 'end_date' => $end,
                'global_status' => $status, 'project_status' => $status, 'support_status' => $status,
            ]);
        }
    }

    private function createTables(): void
    {
        foreach (['timesheet_backdate_request_dates', 'timesheet_backdate_requests', 'period_late_exception_requests',
                  'timesheets', 'reporting_periods', 'activity_employee', 'delivery_project_activities',
                  'delivery_project_employee', 'delivery_projects', 'holidays', 'notifications', 'role_menu', 'menu',
                  'employee_role_assignment', 'employee_basic_data', 'employee_role', 'employee'] as $t) {
            Schema::dropIfExists($t);
        }

        Schema::create('app_configs', function ($t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->string('description')->nullable();
            $t->timestamps();
        });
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
            $t->string('type')->nullable();
            $t->string('route_name')->nullable();
            $t->string('icon')->nullable();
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
        Schema::create('delivery_projects', function ($t) {
            $t->id();
            $t->string('location_name')->nullable();
            $t->string('name');
            $t->string('category')->nullable();
            $t->boolean('is_closed')->default(false);
            $t->unsignedBigInteger('client_id')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('delivery_project_employee', function ($t) {
            $t->unsignedBigInteger('delivery_projects_id');
            $t->unsignedBigInteger('employee_id');
            foreach (['module', 'role', 'employee_type', 'vendor_id', 'vendor_name', 'member_name', 'member_position', 'start_date', 'end_date', 'notes'] as $c) {
                $t->string($c)->nullable();
            }
            $t->timestamps();
        });
        Schema::create('delivery_project_activities', function ($t) {
            $t->id();
            $t->unsignedBigInteger('delivery_projects_id');
            $t->string('name');
            $t->date('start_date')->nullable();
            $t->date('end_date')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('activity_employee', function ($t) {
            $t->unsignedBigInteger('delivery_project_activity_id');
            $t->unsignedBigInteger('employee_id');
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
        Schema::create('timesheets', function ($t) {
            $t->id();
            foreach (['employee_id', 'delivery_projects_id', 'activity_id', 'ticket_id', 'approved_by', 'duration_minutes', 'period_year', 'period_month'] as $c) {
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
    }
    public function test_period_management_link_opens_the_late_access_queue(): void
    {
        $this->assertSame('/rpmo/periods?late_access=1', LateAccessApproval::PERIOD_LINK);

        $view = file_get_contents(resource_path('views/rpmo/periods/index.blade.php'));
        $this->assertStringContainsString("has('late_access')", $view);
    }

    public function test_review_late_access_button_is_only_for_head_and_viewer(): void
    {
        $view = file_get_contents(resource_path('views/calendar/timesheets.blade.php'));

        $this->assertMatchesRegularExpression(
            '/@if\(\(\$lateApproval \?\? false\) \|\| \(\$lateView \?\? false\)\)\s*<button type="button" id="lateReviewBtn"/',
            $view
        );
        $this->assertStringContainsString('Review Late Access', $view);
    }

}
