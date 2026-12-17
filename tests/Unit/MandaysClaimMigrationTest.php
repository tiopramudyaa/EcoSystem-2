<?php

namespace Tests\Unit;

use App\Services\MandaysClaimService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Backfill of Claim Mandays from the Support timesheets that carried their own MD:
 * the consumed MD per (employee, ticket) must be the same before and after, and no
 * submitted or approved Support entry may be left without a claim.
 */
class MandaysClaimMigrationTest extends TestCase
{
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

        foreach (['mandays_claim_timesheets', 'mandays_claims', 'timesheets', 'ticket', 'employee'] as $t) {
            Schema::dropIfExists($t);
        }

        Schema::create('employee', function ($t) {
            $t->unsignedBigInteger('employee_id')->primary();
            $t->timestamps();
        });
        Schema::create('ticket', function ($t) {
            $t->unsignedBigInteger('ticket_id')->primary();
            $t->timestamps();
        });
        Schema::create('timesheets', function ($t) {
            $t->id();
            foreach (['employee_id', 'delivery_projects_id', 'ticket_id', 'approved_by', 'duration_minutes', 'period_year', 'period_month'] as $c) {
                $t->unsignedBigInteger($c)->nullable();
            }
            $t->string('status')->nullable();
            $t->float('md_consumed')->nullable();
            $t->boolean('is_non_project')->default(false);
            $t->date('date');
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        (require base_path('database/migrations/2026_12_06_000001_create_mandays_claims_tables.php'))->up();

        DB::table('employee')->insert([['employee_id' => 1], ['employee_id' => 2], ['employee_id' => 9]]);
        DB::table('ticket')->insert([['ticket_id' => 10], ['ticket_id' => 11]]);
    }

    public function test_backfill_keeps_consumed_md_and_leaves_no_entry_without_a_claim(): void
    {
        $legacy = [
            // employee, ticket, status, md_consumed, minutes
            [1, 10, 'approved',  0.5,  240],
            [1, 10, 'approved',  1.0,  480],
            [1, 10, 'submitted', 0.25, 120],
            [1, 10, 'submitted', null, 240],   // no MD stored: falls back to duration / 480 = 0.5
            [1, 10, 'rejected',  2.0,  480],   // MD already given back
            [1, 10, 'draft',     3.0,  480],   // not claimed yet
            [2, 10, 'approved',  1.5,  600],
            [1, 11, 'submitted', 0.75, 360],
        ];
        foreach ($legacy as $i => [$employee, $ticket, $status, $md, $minutes]) {
            DB::table('timesheets')->insert([
                'employee_id' => $employee, 'ticket_id' => $ticket, 'status' => $status, 'md_consumed' => $md,
                'duration_minutes' => $minutes, 'date' => '2026-11-0' . ($i + 1), 'period_year' => 2026, 'period_month' => 11,
                'approved_by' => $status === 'approved' ? 9 : null, 'approved_at' => $status === 'approved' ? '2026-11-20 08:00:00' : null,
            ]);
        }
        // Not Support, or deleted: must be ignored.
        DB::table('timesheets')->insert(['employee_id' => 1, 'ticket_id' => null, 'delivery_projects_id' => 5, 'status' => 'approved',
            'md_consumed' => null, 'duration_minutes' => 480, 'date' => '2026-11-09']);
        DB::table('timesheets')->insert(['employee_id' => 1, 'ticket_id' => 10, 'status' => 'approved', 'md_consumed' => 4.0,
            'duration_minutes' => 480, 'date' => '2026-11-10', 'deleted_at' => '2026-11-11 00:00:00']);

        $before = $this->legacyConsumed();

        (require base_path('database/migrations/2026_12_06_000003_backfill_claims_from_support_timesheets.php'))->up();

        $service = app(MandaysClaimService::class);
        $after   = $service->consumedMap([10, 11]);
        ksort($before);
        ksort($after);

        $this->assertSame($before, $after);
        $this->assertSame(['10_1' => 2.25, '10_2' => 1.5, '11_1' => 0.75], $after);

        $this->assertSame(0, DB::table('timesheets')->whereNull('deleted_at')->whereNotNull('ticket_id')
            ->whereIn('status', ['submitted', 'approved'])
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('mandays_claim_timesheets')->whereColumn('timesheet_id', 'timesheets.id'))
            ->count(), 'no submitted or approved Support entry without a claim');

        // One claim per claimed entry, with the status and approver copied.
        $this->assertSame(6, DB::table('mandays_claims')->count());
        $approved = DB::table('mandays_claims')->where('status', 'approved')->first();
        $this->assertSame(9, (int) $approved->approved_by);
        $this->assertSame('2026-11-20 08:00:00', $approved->approved_at);
        $this->assertSame(0.5, (float) DB::table('mandays_claims')->where('md_consumed', 0.5)->where('status', 'submitted')->value('md_consumed'));
    }

    public function test_backfill_can_run_twice_without_duplicating_claims(): void
    {
        DB::table('timesheets')->insert([
            'employee_id' => 1, 'ticket_id' => 10, 'status' => 'approved', 'md_consumed' => 1.0,
            'duration_minutes' => 480, 'date' => '2026-11-02',
        ]);
        $migration = require base_path('database/migrations/2026_12_06_000003_backfill_claims_from_support_timesheets.php');

        $migration->up();
        $migration->up();

        $this->assertSame(1, DB::table('mandays_claims')->count());
        $this->assertSame(1, DB::table('mandays_claim_timesheets')->count());
    }

    public function test_approver_backfill_fills_only_the_empty_entries_of_approved_claims(): void
    {
        $entry = fn (array $extra) => DB::table('timesheets')->insertGetId($extra + [
            'employee_id' => 1, 'ticket_id' => 10, 'duration_minutes' => 60, 'date' => '2026-12-02', 'status' => 'approved',
        ]);
        $claim = function (string $status, array $entries, ?int $approver) {
            $id = DB::table('mandays_claims')->insertGetId([
                'employee_id' => 1, 'ticket_id' => 10, 'submit_date' => '2026-12-04', 'md_consumed' => 1, 'status' => $status,
                'approved_by' => $approver, 'approved_at' => $approver ? '2026-12-15 17:27:43' : null,
            ]);
            foreach ($entries as $timesheet) {
                DB::table('mandays_claim_timesheets')->insert(['mandays_claim_id' => $id, 'timesheet_id' => $timesheet]);
            }
        };

        $empty   = $entry([]);
        $named   = $entry(['approved_by' => 2, 'approved_at' => '2026-11-01 08:00:00']);
        $pending = $entry(['status' => 'submitted']);
        $claim('approved', [$empty, $named], 9);
        $claim('submitted', [$pending], null);

        $migration = require base_path('database/migrations/2026_12_16_000001_backfill_approver_on_claimed_timesheets.php');
        $migration->up();
        $migration->up();

        $row = fn (int $id) => DB::table('timesheets')->where('id', $id)->first();
        $this->assertSame([9, '2026-12-15 17:27:43'], [(int) $row($empty)->approved_by, $row($empty)->approved_at]);
        $this->assertSame([2, '2026-11-01 08:00:00'], [(int) $row($named)->approved_by, $row($named)->approved_at], 'an existing approver stays');
        $this->assertNull($row($pending)->approved_by);
    }

    /** What the old per-entry model counted: MD of submitted and approved Support entries. */
    private function legacyConsumed(): array
    {
        $map = [];
        $rows = DB::table('timesheets')->whereNull('deleted_at')->whereNotNull('ticket_id')
            ->whereNull('delivery_projects_id')->whereIn('status', ['submitted', 'approved'])->get();
        foreach ($rows as $row) {
            $key = $row->ticket_id . '_' . $row->employee_id;
            $map[$key] = round(($map[$key] ?? 0) + ($row->md_consumed ?? $row->duration_minutes / 480), 2);
        }

        return $map;
    }
}
