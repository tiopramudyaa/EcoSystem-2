<?php

namespace Tests\Feature\Reimbursement;

use App\Models\Reimbursement\ReimbursementRequest;
use App\Models\ReportingPeriod;
use App\Services\Reimbursement\TimesheetReimbursementService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Kapan entri timesheet tetap terkunci atau dilepas lagi, dan daftar periode pelaporan. In-memory SQLite. */
class TimesheetReimbursementLockTest extends TestCase
{
    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not loaded (run: php -d extension=pdo_sqlite -d extension=sqlite3 vendor/bin/phpunit).');
        }
        parent::setUp();

        Schema::create('reimbursement_timesheet_links', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('reimbursement_request_id');
            $t->unsignedBigInteger('active_timesheet_id')->nullable();
            $t->timestamp('released_at')->nullable();
            $t->timestamps();
        });
        DB::table('reimbursement_timesheet_links')->insert([
            ['reimbursement_request_id' => 1, 'active_timesheet_id' => 10],
            ['reimbursement_request_id' => 2, 'active_timesheet_id' => 20],
        ]);
    }

    private function active(): array
    {
        return DB::table('reimbursement_timesheet_links')->whereNotNull('active_timesheet_id')
            ->orderBy('id')->pluck('active_timesheet_id')->map(fn ($id) => (int) $id)->all();
    }

    public function test_release_frees_only_the_entries_of_that_document(): void
    {
        TimesheetReimbursementService::release(1);

        $this->assertSame([20], $this->active());
        $this->assertNotNull(DB::table('reimbursement_timesheet_links')->where('reimbursement_request_id', 1)->value('released_at'));
        $this->assertSame(2, DB::table('reimbursement_timesheet_links')->count());
    }

    public function test_rejected_voided_and_deleted_documents_release_but_a_paid_one_does_not(): void
    {
        $fire = function (string $event, array $changes, array $before = []) {
            $model = (new ReimbursementRequest())->forceFill(['id' => 1] + $before);
            $model->syncOriginal();
            $model->forceFill($changes)->syncChanges();
            DB::table('reimbursement_timesheet_links')->where('reimbursement_request_id', 1)->update(['active_timesheet_id' => 10]);
            app('events')->dispatch("eloquent.{$event}: " . ReimbursementRequest::class, $model);

            return $this->active() === [20];
        };

        $this->assertTrue($fire('updated', ['status' => 'rejected'], ['status' => 'submitted']));
        $this->assertTrue($fire('updated', ['voided_at' => now()], ['status' => 'approved']));
        $this->assertFalse($fire('updated', ['status' => 'approved'], ['status' => 'submitted']));
        $this->assertTrue($fire('deleted', [], ['status' => 'submitted']));
        $this->assertFalse($fire('deleted', [], ['status' => 'approved', 'paid_at' => now()]));
    }

    public function test_recent_periods_run_from_the_21st_to_the_20th(): void
    {
        Carbon::setTestNow('2026-12-21');
        $periods = ReportingPeriod::recent(3);
        Carbon::setTestNow();

        $this->assertSame(['2027-01', '2026-12', '2026-11'], array_keys($periods));
        $this->assertSame('2026-12-21', $periods['2027-01']['from']->toDateString());
        $this->assertSame('2027-01-20', $periods['2027-01']['to']->toDateString());
    }
}
