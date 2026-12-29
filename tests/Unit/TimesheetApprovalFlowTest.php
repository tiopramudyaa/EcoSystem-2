<?php

namespace Tests\Unit;

use App\Services\TimesheetApprovalFlow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

/**
 * Approval bertingkat timesheet project: penentuan penyetuju, aturan khusus, dan alur status paket.
 * SQLite in-memory dengan tabel minimal.
 */
class TimesheetApprovalFlowTest extends TestCase
{
    private TimesheetApprovalFlow $flow;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('app_configs', function ($t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->string('description')->nullable();
            $t->timestamps();
        });
        Schema::create('employee', function ($t) {
            $t->id('employee_id');
            $t->boolean('is_active')->default(true);
            $t->string('eci')->nullable();
        });
        Schema::create('employee_basic_data', function ($t) {
            $t->id('basic_data_id');
            $t->unsignedBigInteger('employee_id');
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
        });
        Schema::create('delivery_projects', function ($t) {
            $t->id();
            $t->string('name')->nullable();
            $t->string('io_number')->nullable();
            $t->unsignedBigInteger('project_manager_id')->nullable();
            $t->unsignedBigInteger('co_pm_id')->nullable();
            $t->string('project_owner')->nullable();
        });
        Schema::create('delivery_project_employee', function ($t) {
            $t->id();
            $t->unsignedBigInteger('delivery_projects_id');
            $t->unsignedBigInteger('employee_id')->nullable();
            $t->string('role')->nullable();
        });
        Schema::create('timesheets', function ($t) {
            $t->id();
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('delivery_projects_id')->nullable();
            $t->boolean('is_non_project')->default(false);
            $t->date('date');
            $t->string('start_time')->nullable();
            $t->string('end_time')->nullable();
            $t->integer('duration_minutes')->default(0);
            $t->string('status')->default('draft');
            $t->string('rejection_reason')->nullable();
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->timestamp('deleted_at')->nullable();
            $t->timestamps();
        });
        Schema::create('notifications', function ($t) {
            $t->id();
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('type');
            $t->unsignedBigInteger('ticket_id')->nullable();
            $t->unsignedBigInteger('message_id')->nullable();
            $t->unsignedBigInteger('from_employee_id')->nullable();
            $t->string('from_name')->nullable();
            $t->string('preview')->nullable();
            $t->string('link')->nullable();
            $t->boolean('is_read')->default(false);
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
        (require base_path('database/migrations/2026_12_23_000005_create_timesheet_approval_tables.php'))->up();

        // 1 Anita (karyawan), 2 Budi (PM), 3 Citra (Owner), 4 Dewi (cadangan)
        foreach ([[1, 'Anita', 'A'], [2, 'Budi', 'B'], [3, 'Citra', 'C'], [4, 'Dewi', 'D']] as [$id, $f, $l]) {
            DB::table('employee')->insert(['employee_id' => $id, 'eci' => 'EC' . $id . '00']);
            DB::table('employee_basic_data')->insert(['employee_id' => $id, 'first_name' => $f, 'last_name' => $l]);
        }
        DB::table('delivery_projects')->insert(['id' => 10, 'name' => 'P', 'io_number' => 'IO-77', 'project_manager_id' => 2, 'project_owner' => 'Citra C']);
        $this->flow = app(TimesheetApprovalFlow::class);
    }

    private function cfg(array $o = []): array
    {
        return array_replace(TimesheetApprovalFlow::DEFAULTS, ['enabled' => 1, 'pilot_projects' => [10]], $o);
    }

    public function test_default_chain_is_pm_then_owner(): void
    {
        $r = $this->flow->resolve(10, 1, $this->cfg());
        $this->assertCount(2, $r['steps']);
        $this->assertSame([2, 3], array_column($r['steps'], 'approver_id'));
        $this->assertSame([], $r['warnings']);
    }

    public function test_no_pm_means_owner_approves_and_equal_people_merge_into_one_step(): void
    {
        DB::table('delivery_projects')->where('id', 10)->update(['project_manager_id' => null]);
        $r = $this->flow->resolve(10, 1, $this->cfg());
        $this->assertCount(1, $r['steps']);
        $this->assertSame(3, $r['steps'][0]['approver_id']);

        DB::table('delivery_projects')->where('id', 10)->update(['project_manager_id' => 3]);
        $this->assertCount(1, $this->flow->resolve(10, 1, $this->cfg())['steps']);
    }

    public function test_self_approve_on_marks_the_step_automatic_and_off_uses_the_fallback(): void
    {
        $on = $this->flow->resolve(10, 2, $this->cfg(['self_approve' => 1]));
        $this->assertTrue($on['steps'][0]['auto']);
        $this->assertSame(3, $on['steps'][1]['approver_id']);

        $off = $this->flow->resolve(10, 2, $this->cfg(['self_approve' => 0, 'fallback' => 'person', 'fallback_employee_id' => 4]));
        $this->assertFalse($off['steps'][0]['auto']);
        $this->assertSame(4, $off['steps'][0]['approver_id']);
    }

    public function test_missing_owner_without_fallback_gives_a_warning_and_blocks_submit(): void
    {
        DB::table('delivery_projects')->where('id', 10)->update(['project_owner' => 'Tidak Ada']);
        $r = $this->flow->resolve(10, 1, $this->cfg());
        $this->assertNotEmpty($r['warnings']);
        $this->assertTrue($r['steps'][1]['unresolved']);

        $fixed = $this->flow->resolve(10, 1, $this->cfg(['fallback' => 'person', 'fallback_employee_id' => 4]));
        $this->assertSame([], $fixed['warnings']);
        $this->assertSame('fallback', $fixed['steps'][1]['source']);
    }

    public function test_package_goes_through_both_levels_in_order(): void
    {
        $id = $this->flow->submit(1, 10, '2026-12');
        $this->assertSame(2, $this->flow->currentStep($id)->approver_employee_id);

        try {
            $this->flow->approve($id, 3);
            $this->fail('Owner must not approve before the PM.');
        } catch (RuntimeException) {
            $this->assertTrue(true);
        }

        $this->flow->approve($id, 2);
        $this->assertSame('pending', DB::table('timesheet_approval_batches')->find($id)->status);
        $this->assertSame(3, $this->flow->currentStep($id)->approver_employee_id);

        $this->flow->approve($id, 3);
        $this->assertSame('approved', DB::table('timesheet_approval_batches')->find($id)->status);
        $this->assertNull($this->flow->currentStep($id));
    }

    public function test_reject_needs_a_reason_and_closes_the_package(): void
    {
        $id = $this->flow->submit(1, 10, '2026-12');
        try {
            $this->flow->reject($id, 2, '  ');
            $this->fail('A blank reason must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame('pending', DB::table('timesheet_approval_batches')->find($id)->status);
        }

        $this->flow->reject($id, 2, 'Hours do not match');
        $this->assertSame('rejected', DB::table('timesheet_approval_batches')->find($id)->status);
        $this->assertSame('skipped', DB::table('timesheet_approval_steps')->where(['batch_id' => $id, 'level' => 2])->value('status'));
    }

    public function test_pm_submitting_own_package_skips_to_the_owner_and_resubmit_cancels_the_old_one(): void
    {
        $id = $this->flow->submit(2, 10, '2026-12');
        $this->assertSame(3, $this->flow->currentStep($id)->approver_employee_id);
        $this->assertSame([], $this->flow->pendingFor(2));
        $this->assertCount(1, $this->flow->pendingFor(3));

        $new = $this->flow->submit(2, 10, '2026-12');
        $this->assertSame('cancelled', DB::table('timesheet_approval_batches')->find($id)->status);
        $this->assertNotSame($id, $new);
    }

    public function test_inform_level_does_not_block_the_package(): void
    {
        $levels = [['role' => 'pm', 'mode' => 'approve', 'employee_id' => null], ['role' => 'owner', 'mode' => 'inform', 'employee_id' => null]];
        TimesheetApprovalFlow::save(['enabled' => 1, 'start_date' => '2026-12-21', 'pilot_projects' => [10], 'levels' => $levels]);

        $id = $this->flow->submit(1, 10, '2026-12');
        $this->flow->approve($id, 2);
        $this->assertSame('approved', DB::table('timesheet_approval_batches')->find($id)->status);
        $this->assertSame('informed', DB::table('timesheet_approval_steps')->where(['batch_id' => $id, 'level' => 2])->value('status'));
    }

    public function test_applies_only_when_enabled_after_start_date_and_for_pilot_projects(): void
    {
        $s = $this->cfg();
        $this->assertTrue($this->flow->appliesTo(10, '2026-12-21', $s));
        $this->assertFalse($this->flow->appliesTo(10, '2026-12-20', $s));
        $this->assertFalse($this->flow->appliesTo(11, '2026-12-25', $s));
        $this->assertFalse($this->flow->appliesTo(10, '2026-12-25', $this->cfg(['enabled' => 0])));
    }

    public function test_settings_validation_rejects_all_inform_and_empty_person(): void
    {
        $base = ['start_date' => '2026-12-21', 'fallback' => 'owner'];
        $this->assertNotEmpty(TimesheetApprovalFlow::save($base + ['levels' => [['role' => 'pm', 'mode' => 'inform']]]));
        $this->assertNotEmpty(TimesheetApprovalFlow::save($base + ['levels' => [['role' => 'person', 'mode' => 'approve']]]));
        $this->assertSame([], TimesheetApprovalFlow::save($base + ['enabled' => 1, 'pilot_projects' => ['10'], 'levels' => [['role' => 'pm', 'mode' => 'approve'], ['role' => 'owner', 'mode' => 'inform']]]));
        $saved = TimesheetApprovalFlow::settings();
        $this->assertSame(1, $saved['enabled']);
        $this->assertSame([10], $saved['pilot_projects']);
        $this->assertSame('inform', $saved['levels'][1]['mode']);
    }

    private function row(int $emp, string $date, string $status = 'submitted'): int
    {
        return DB::table('timesheets')->insertGetId(['employee_id' => $emp, 'delivery_projects_id' => 10, 'date' => $date, 'duration_minutes' => 480, 'status' => $status]);
    }

    public function test_period_follows_the_21_to_20_rule(): void
    {
        $this->assertSame('2026-12', TimesheetApprovalFlow::periodOf('2026-12-20'));
        $this->assertSame('2027-01', TimesheetApprovalFlow::periodOf('2026-12-21'));
    }

    public function test_rows_of_one_period_join_one_package_and_final_approval_approves_them(): void
    {
        $a = $this->row(1, '2026-12-22');
        $b = $this->row(1, '2026-12-23');
        $first = $this->flow->onRowSubmitted(1, 10, '2026-12-22');
        $second = $this->flow->onRowSubmitted(1, 10, '2026-12-23');
        $this->assertSame($first, $second, 'A second row of the same period must join the open package.');
        $this->assertSame(1, DB::table('notifications')->where('employee_id', 2)->where('type', 'timesheet_package_waiting')->count());

        $this->assertSame('next', $this->flow->approvePackage($first, 2));
        $this->assertSame('submitted', DB::table('timesheets')->find($a)->status, 'Rows stay submitted until the last level approves.');
        $this->assertSame(1, DB::table('notifications')->where('employee_id', 3)->count());

        $this->assertSame('approved', $this->flow->approvePackage($first, 3));
        $this->assertSame(['approved', 'approved'], [DB::table('timesheets')->find($a)->status, DB::table('timesheets')->find($b)->status]);
        $this->assertSame(3, (int) DB::table('timesheets')->find($a)->approved_by);
    }

    public function test_rejecting_a_package_rejects_its_submitted_rows_with_the_reason(): void
    {
        $a = $this->row(1, '2026-12-22');
        $id = $this->flow->onRowSubmitted(1, 10, '2026-12-22');
        $this->flow->rejectPackage($id, 2, 'Wrong project hours');
        $r = DB::table('timesheets')->find($a);
        $this->assertSame('rejected', $r->status);
        $this->assertSame('Wrong project hours', $r->rejection_reason);
        $this->assertSame(1, DB::table('notifications')->where('employee_id', 1)->where('type', 'timesheet_package_rejected')->count());

        // Perbaiki lalu ajukan lagi: paket baru dari level 1.
        DB::table('timesheets')->where('id', $a)->update(['status' => 'submitted']);
        $again = $this->flow->onRowSubmitted(1, 10, '2026-12-22');
        $this->assertNotSame($id, $again);
        $this->assertSame(1, $this->flow->currentStep($again)->level);
    }

    public function test_package_where_every_level_is_automatic_approves_rows_at_once(): void
    {
        DB::table('delivery_projects')->where('id', 10)->update(['project_manager_id' => 3]); // PM sama dengan Owner: satu langkah
        $a = $this->row(3, '2026-12-22');
        $id = $this->flow->onRowSubmitted(3, 10, '2026-12-22');
        $this->assertSame('approved', DB::table('timesheet_approval_batches')->find($id)->status);
        $this->assertSame('approved', DB::table('timesheets')->find($a)->status);
    }

    public function test_only_pilot_project_rows_use_a_package_and_a_blocker_is_reported(): void
    {
        $s = $this->cfg();
        $row = (object) ['delivery_projects_id' => 10, 'is_non_project' => 0, 'date' => '2026-12-22 00:00:00'];
        $this->assertTrue($this->flow->usesPackage($row, $s));
        $this->assertFalse($this->flow->usesPackage((object) ['delivery_projects_id' => 11, 'is_non_project' => 0, 'date' => '2026-12-22'], $s));
        $this->assertFalse($this->flow->usesPackage((object) ['delivery_projects_id' => null, 'is_non_project' => 0, 'date' => '2026-12-22'], $s));

        DB::table('delivery_projects')->where('id', 10)->update(['project_owner' => 'Tidak Ada']);
        TimesheetApprovalFlow::save(['enabled' => 1, 'start_date' => '2026-12-21', 'pilot_projects' => [10], 'levels' => [['role' => 'owner', 'mode' => 'approve']]]);
        $this->assertStringContainsString('no approver', (string) $this->flow->submitBlocker(1, 10));
    }

    private function second(): int
    {
        DB::table('delivery_projects')->insert(['id' => 11, 'name' => 'Rollout Warehouse', 'io_number' => 'IO-88', 'project_manager_id' => 2, 'project_owner' => 'Citra C']);

        return 11;
    }

    public function test_queue_search_matches_name_eci_project_and_io_and_every_word(): void
    {
        $p2 = $this->second();
        $this->flow->submit(1, 10, '2026-12');
        $this->flow->submit(4, $p2, '2026-12');

        $ids = fn (array $f) => array_column($this->flow->queue(2, $f), 'employee');
        $this->assertCount(2, $this->flow->queue(2));
        $this->assertSame(['Anita A'], $ids(['q' => 'anita']));
        $this->assertSame(['Dewi D'], $ids(['q' => 'EC400']), 'ECI');
        $this->assertSame(['Dewi D'], $ids(['q' => 'warehouse']), 'project name');
        $this->assertSame(['Anita A'], $ids(['q' => 'io-77']), 'IO number');
        $this->assertSame(['Dewi D'], $ids(['q' => 'dewi rollout']), 'all words must match');
        $this->assertSame([], $ids(['q' => 'anita rollout']));
        $this->assertSame([], $ids(['q' => '%']), 'wildcard characters are literal');
        $this->assertSame(['Dewi D'], $ids(['project' => $p2]));
        $this->assertSame([], $ids(['period' => '2026-11']));
        $this->assertCount(2, $this->flow->queue(2, ['period' => '2026-12']));
    }

    public function test_queue_only_lists_packages_whose_active_level_is_mine(): void
    {
        $this->flow->submit(1, 10, '2026-12');

        $this->assertCount(1, $this->flow->queue(2));
        $this->assertCount(0, $this->flow->queue(3), 'owner waits for the PM');
        $this->assertSame(1, $this->flow->pendingCount(2));
        $this->assertSame(0, $this->flow->pendingCount(3));
        $this->flow->approve($this->flow->pendingFor(2)[0]['batch']->id, 2);
        $this->assertCount(0, $this->flow->queue(2));
        $this->assertCount(1, $this->flow->queue(3));
    }

    public function test_history_is_paged_filtered_and_uses_a_fixed_number_of_queries(): void
    {
        for ($i = 0; $i < 7; $i++) {
            $id = $this->flow->submit(1, 10, '2026-' . str_pad((string) (1 + $i), 2, '0', STR_PAD_LEFT));
            $i % 2 === 0 ? $this->flow->approve($id, 2) : $this->flow->reject($id, 2, 'no');
        }
        $page1 = $this->flow->historyPage(2, [], 1, 3);
        $this->assertSame(7, $page1['total']);
        $this->assertSame(3, $page1['pages']);
        $this->assertCount(3, $page1['rows']);
        $this->assertCount(1, $this->flow->historyPage(2, [], 3, 3)['rows']);
        $this->assertSame(3, $this->flow->historyPage(2, ['result' => 'rejected'])['total']);
        $this->assertSame(1, $this->flow->historyPage(2, ['period' => '2026-03'])['total']);
        $this->assertSame(7, $this->flow->historyPage(2, ['q' => 'anita'])['total']);

        DB::enableQueryLog();
        $this->flow->historyPage(2, [], 1, 25);
        $few = count(DB::getQueryLog());
        DB::disableQueryLog();
        // 7 paket di 7 period berbeda: 5 query tetap + 1 query timesheet per period, bukan 7 query per paket (49).
        $this->assertLessThanOrEqual(13, $few, 'summaries are batched, not per row');
    }

    public function test_final_approval_and_row_status_are_one_step_and_submit_does_not_duplicate_the_package(): void
    {
        DB::table('timesheets')->insert(['employee_id' => 1, 'delivery_projects_id' => 10, 'date' => '2026-12-22', 'status' => 'submitted', 'duration_minutes' => 60]);
        $a = $this->flow->onRowSubmitted(1, 10, '2026-12-22', 1);
        $b = $this->flow->onRowSubmitted(1, 10, '2026-12-23', 1);
        $this->assertSame($a, $b);
        $this->assertSame(1, DB::table('timesheet_approval_batches')->where('status', 'pending')->count());

        $this->assertSame('next', $this->flow->approvePackage($a, 2));
        $this->assertSame('approved', $this->flow->approvePackage($a, 3));
        $this->assertSame('approved', DB::table('timesheets')->where('employee_id', 1)->value('status'));
    }

    public function test_sidebar_badge_counts_only_my_turn_with_one_query_and_never_breaks_the_page(): void
    {
        DB::table('timesheets')->insert(['employee_id' => 1, 'delivery_projects_id' => 10, 'date' => '2026-12-22', 'status' => 'submitted', 'duration_minutes' => 60]);
        $this->flow->onRowSubmitted(1, 10, '2026-12-22', 1);

        DB::enableQueryLog();
        $mine = $this->flow->waitingBadge(2);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(1, $mine, 'level 1 approver sees the package');
        $this->assertSame(0, $this->flow->waitingBadge(3), 'level 2 approver waits for level 1');
        $this->assertSame(0, $this->flow->waitingBadge(999));
        $this->assertSame(1, $queries, 'the badge is one query');

        DB::statement('drop table timesheet_approval_steps');
        $this->assertSame(0, $this->flow->waitingBadge(2), 'a missing table must not break every page');
    }

    public function test_queue_is_paged_and_page_summaries_use_a_fixed_number_of_queries(): void
    {
        for ($i = 1; $i <= 7; $i++) {
            DB::table('timesheets')->insert(['employee_id' => 1, 'delivery_projects_id' => 10, 'date' => sprintf('2026-%02d-25', $i), 'status' => 'submitted', 'duration_minutes' => 60]);
            $this->flow->submit(1, 10, sprintf('2026-%02d', $i + 1));
        }

        $p1 = $this->flow->queuePage(2, [], 1, 3);
        $this->assertSame(7, $p1['total']);
        $this->assertSame(3, $p1['pages']);
        $this->assertCount(3, $p1['rows']);
        $this->assertCount(1, $this->flow->queuePage(2, [], 3, 3)['rows']);
        $this->assertCount(1, $this->flow->queuePage(2, [], 99, 3)['rows'], 'a page beyond the end shows the last page');

        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->flow->queuePage(2, [], 1, 50);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        // Tujuh period berbeda tetap satu query timesheet, bukan satu per period.
        $this->assertLessThanOrEqual(8, $queries);
    }
}
