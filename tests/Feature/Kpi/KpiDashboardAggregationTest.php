<?php

namespace Tests\Feature\Kpi;

use App\Http\Controllers\HR\KpiController;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

/**
 * The HR KPI dashboard's charts (score by position/department, 6-month trend, 5-year trend) are computed from light rows in one
 * query each, not by loading every evaluation of the period with its relations. These pin the numbers they must give, including
 * the awkward rows: no overall score (falls back to supervisor scores, then self achievements), no details, a template that no
 * longer exists, an employee without master data, and a score of exactly 0.
 */
class KpiDashboardAggregationTest extends TestCase
{
    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not loaded.');
        }
        parent::setUp();

        Schema::create('employee', function (Blueprint $t) {
            $t->unsignedBigInteger('employee_id')->primary();
            $t->string('eci')->nullable();
        });
        Schema::create('employee_basic_data', function (Blueprint $t) {
            $t->unsignedBigInteger('employee_id')->primary();
            $t->string('position')->nullable();
            $t->string('department')->nullable();
        });
        Schema::create('kpi_templates', function (Blueprint $t) {
            $t->id();
            $t->string('target_type')->default('supervisor');
        });
        Schema::create('kpi_evaluations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('template_id')->nullable();
            $t->string('period_month');
            $t->string('status')->default('draft');
            $t->decimal('overall_score', 5, 2)->nullable();
            $t->timestamp('self_assessed_at')->nullable();
            $t->timestamp('reviewed_at')->nullable();
        });
        Schema::create('kpi_evaluation_details', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('evaluation_id');
            $t->unsignedBigInteger('indicator_id')->nullable();
            $t->decimal('self_achievement', 5, 2)->nullable();
            $t->decimal('supervisor_score', 5, 2)->nullable();
        });

        DB::table('kpi_templates')->insert([['id' => 1, 'target_type' => 'self'], ['id' => 2, 'target_type' => 'supervisor']]);
        DB::table('employee')->insert([['employee_id' => 1, 'eci' => 'A'], ['employee_id' => 2, 'eci' => 'B'], ['employee_id' => 3, 'eci' => 'C']]);
        DB::table('employee_basic_data')->insert([
            ['employee_id' => 1, 'position' => 'Consultant', 'department' => 'Ops'],
            ['employee_id' => 2, 'position' => null, 'department' => 'Sales'],
            // employee 3 has no master data at all
        ]);
    }

    private function evaluation(int $employee, ?int $template, string $period, ?float $score, array $extra = [], array $details = []): int
    {
        $id = DB::table('kpi_evaluations')->insertGetId($extra + ['employee_id' => $employee, 'template_id' => $template, 'period_month' => $period, 'overall_score' => $score]);
        foreach ($details as [$self, $sup]) {
            DB::table('kpi_evaluation_details')->insert(['evaluation_id' => $id, 'self_achievement' => $self, 'supervisor_score' => $sup]);
        }

        return $id;
    }

    private function invokeController(string $method, ...$args)
    {
        $m = new ReflectionMethod(KpiController::class, $method);
        $m->setAccessible(true);

        return $m->invoke(new KpiController(), ...$args);
    }

    public function test_score_by_department_groups_by_position_then_department_then_unassigned(): void
    {
        $p = '2026-12';
        $this->evaluation(1, 2, $p, 80);                                                        // Consultant 80
        $this->evaluation(1, 1, $p, 60);                                                        // Consultant 60  -> avg 70
        $this->evaluation(2, 2, $p, null, [], [[50, 90], [70, null]]);                          // Sales: supervisor scores win -> 90
        $this->evaluation(2, 2, $p, null, [], [[40, null], [60, null]]);                        // Sales: only self -> 50  -> avg 70
        $this->evaluation(3, 2, $p, null, [], [[null, null]]);                                  // Unassigned, nothing to score: left out
        $this->evaluation(3, 2, $p, 0);                                                         // Unassigned, a real zero
        $this->evaluation(1, 2, $p, null);                                                      // no details at all: left out
        $this->evaluation(1, 2, '2026-11', 10);                                                 // other period: ignored

        $result = collect($this->invokeController('getScoreByDepartment', $p))->keyBy('position');

        $this->assertSame(['Consultant', 'Sales', 'Unassigned'], $result->keys()->sort()->values()->all());
        $this->assertSame(70.0, (float) $result['Consultant']['avg_score']);
        $this->assertSame(2, $result['Consultant']['count']);
        $this->assertSame(70.0, (float) $result['Sales']['avg_score']);
        $this->assertSame(2, $result['Sales']['count']);
        $this->assertSame(0.0, (float) $result['Unassigned']['avg_score']);
        $this->assertSame(1, $result['Unassigned']['count']);
        $this->assertSame(['Consultant', 'Sales', 'Unassigned'], array_column($this->invokeController('getScoreByDepartment', $p), 'position'), 'sorted by average, high to low (ties keep insertion order)');
    }

    public function test_the_monthly_trend_splits_kinds_and_counts_only_submitted_ones(): void
    {
        $now = Carbon::now();
        $thisMonth = $now->format('Y-m');
        $lastMonth = $now->copy()->subMonth()->format('Y-m');

        // this month: a self row (self-assessed), a self row NOT submitted, a lead row reviewed, a lead row on a deleted template
        $this->evaluation(1, 1, $thisMonth, 80, ['self_assessed_at' => $now]);
        $this->evaluation(2, 1, $thisMonth, 40);
        $this->evaluation(1, 2, $thisMonth, 60, ['reviewed_at' => $now]);
        $this->evaluation(2, 999, $thisMonth, 100, ['reviewed_at' => $now]);
        $this->evaluation(3, 2, $lastMonth, 50);

        $trend = collect($this->invokeController('getMonthlyTrend', 6))->keyBy('period');

        $this->assertCount(6, $trend);
        $this->assertSame(70.0, (float) $trend[$thisMonth]['avg_score'], '(80 + 40 + 60 + 100) / 4 = 70');
        $this->assertSame(80.0, (float) $trend[$thisMonth]['self'], 'the unsubmitted self row is not counted');
        $this->assertSame(80.0, (float) $trend[$thisMonth]['lead'], '(60 + 100) / 2: a missing template counts as a lead row');
        $this->assertNull($trend[$thisMonth]['upward']);
        $this->assertSame(50.0, (float) $trend[$lastMonth]['avg_score']);
        $this->assertNull($trend[$lastMonth]['lead'], 'not reviewed yet');
        $emptyMonth = $now->copy()->subMonths(4)->format('Y-m');
        $this->assertNull($trend[$emptyMonth]['avg_score']);
    }

    public function test_the_charts_run_a_fixed_number_of_queries_however_many_evaluations_exist(): void
    {
        $p = Carbon::now()->format('Y-m');
        for ($i = 0; $i < 60; $i++) {
            $this->evaluation(1 + $i % 3, 1 + $i % 2, $p, $i % 5 === 0 ? null : 50 + $i, ['self_assessed_at' => Carbon::now()], [[40, 70]]);
        }

        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        $this->invokeController('getScoreByDepartment', $p);
        $this->invokeController('getMonthlyTrend', 6);
        $this->invokeController('getTrendData', 'annual');

        $this->assertLessThanOrEqual(6, $queries, "$queries queries for 60 evaluations");
    }
}
