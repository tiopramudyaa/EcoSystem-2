<?php

namespace Tests\Feature\Kpi;

use App\Models\KpiEvaluation;
use App\Support\KpiAssignments;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * KpiAssignments::syncPeriod makes a period's evaluations mirror template targeting: a draft (with one detail row per indicator)
 * for every employee a template applies to, pristine auto-drafts of pairs that no longer match are removed, touched ones never.
 * It must do this in a handful of queries however many people are matched (it ran an INSERT pair per evaluation before).
 */
class KpiAssignmentsSyncTest extends TestCase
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
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('employee_basic_data', function (Blueprint $t) {
            $t->unsignedBigInteger('employee_id')->primary();
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
            $t->string('position')->nullable();
            $t->string('direct_supervision')->nullable();
            $t->timestamps();
        });
        Schema::create('employee_role', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
        });
        Schema::create('employee_role_assignment', function (Blueprint $t) {
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('role_id');
            $t->timestamps();
        });
        Schema::create('delivery_projects', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('delivery_project_employee', function (Blueprint $t) {
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('delivery_projects_id');
        });
        Schema::create('kpi_templates', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('role_id')->nullable();
            $t->string('name')->nullable();
            $t->text('description')->nullable();
            $t->string('period_type')->default('monthly');
            $t->unsignedTinyInteger('deadline_day')->nullable();
            $t->unsignedTinyInteger('deadline_month')->nullable();
            $t->unsignedSmallInteger('deadline_year')->nullable();
            $t->string('target_type')->default('supervisor');
            $t->boolean('is_anonymous')->default(false);
            $t->json('target_roles')->nullable();
            $t->json('target_positions')->nullable();
            $t->json('target_employees')->nullable();
            $t->json('subject_employees')->nullable();
            $t->json('peer_groups')->nullable();
            $t->json('target_projects')->nullable();
            $t->unsignedTinyInteger('score_divisor')->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        Schema::create('kpi_indicators', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('template_id');
            $t->string('name')->nullable();
            $t->string('answer_type')->default('rating');
            $t->unsignedTinyInteger('rating_max')->nullable();
            $t->text('description')->nullable();
            $t->string('measurement_unit')->nullable();
            $t->decimal('target_value', 10, 2)->nullable();
            $t->decimal('weight', 5, 2)->nullable();
            $t->unsignedTinyInteger('order_seq')->nullable();
            $t->timestamps();
        });
        Schema::create('kpi_evaluations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('template_id');
            $t->string('period_month');
            $t->unsignedBigInteger('supervisor_id')->nullable();
            $t->string('status')->default('draft');
            $t->boolean('is_anonymous')->default(false);
            $t->decimal('overall_score', 5, 2)->nullable();
            $t->text('general_notes')->nullable();
            $t->timestamp('self_assessed_at')->nullable();
            $t->date('self_deadline')->nullable();
            $t->timestamp('reviewed_at')->nullable();
            $t->date('supervisor_deadline')->nullable();
            $t->timestamp('hr_approved_at')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->unsignedBigInteger('published_by')->nullable();
            $t->unsignedBigInteger('hr_approved_by')->nullable();
            $t->text('hr_notes')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });
        Schema::create('kpi_evaluation_details', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('evaluation_id');
            $t->unsignedBigInteger('indicator_id');
            $t->decimal('self_achievement', 5, 2)->nullable();
            $t->string('actual_achievement')->nullable();
            $t->text('self_notes')->nullable();
            $t->timestamp('self_submitted_at')->nullable();
            $t->decimal('supervisor_score', 5, 2)->nullable();
            $t->unsignedTinyInteger('star_rating')->nullable();
            $t->text('supervisor_notes')->nullable();
            $t->timestamp('supervisor_submitted_at')->nullable();
            $t->decimal('weighted_score', 5, 2)->nullable();
            $t->timestamps();
        });
    }

    private function people(int $n): void
    {
        for ($i = 1; $i <= $n; $i++) {
            DB::table('employee')->insert(['employee_id' => $i, 'eci' => "E$i", 'is_active' => true]);
            DB::table('employee_basic_data')->insert(['employee_id' => $i, 'first_name' => "P$i", 'direct_supervision' => null]);
        }
    }

    private function template(string $target = 'self', int $indicators = 3, bool $active = true): int
    {
        $id = DB::table('kpi_templates')->insertGetId([
            'name' => "T$target", 'target_type' => $target, 'is_active' => $active, 'period_type' => 'monthly',
            'created_at' => '2020-01-01 00:00:00', 'updated_at' => '2020-01-01 00:00:00',
        ]);
        for ($k = 1; $k <= $indicators; $k++) {
            DB::table('kpi_indicators')->insert(['template_id' => $id, 'name' => "I$k", 'answer_type' => 'rating', 'order_seq' => $k]);
        }

        return $id;
    }

    public function test_every_matched_employee_gets_a_draft_with_one_detail_per_indicator(): void
    {
        $this->people(30);
        $tpl = $this->template('self', 3);

        $result = KpiAssignments::syncPeriod('2026-12', 7, true);

        $this->assertSame(['created' => 30, 'removed' => 0], $result);
        $rows = KpiEvaluation::where('period_month', '2026-12')->get();
        $this->assertCount(30, $rows);
        $this->assertSame([$tpl], $rows->pluck('template_id')->unique()->all());
        $this->assertSame(['draft'], $rows->pluck('status')->unique()->all());
        $this->assertSame([7], $rows->pluck('created_by')->map(fn ($v) => (int) $v)->unique()->all());
        foreach ($rows as $evaluation) {
            $this->assertSame(3, DB::table('kpi_evaluation_details')->where('evaluation_id', $evaluation->id)->count(), "evaluation {$evaluation->id}");
        }
        $this->assertSame(90, DB::table('kpi_evaluation_details')->count());
    }

    public function test_a_second_run_creates_nothing(): void
    {
        $this->people(10);
        $this->template('self', 2);
        KpiAssignments::syncPeriod('2026-12', 1, true);

        $this->assertSame(['created' => 0, 'removed' => 0], KpiAssignments::syncPeriod('2026-12', 1, true));
        $this->assertSame(10, KpiEvaluation::count());
    }

    public function test_creating_many_evaluations_costs_a_fixed_number_of_queries(): void
    {
        $this->people(120);
        $this->template('self', 4);

        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        KpiAssignments::syncPeriod('2026-12', 1, true);

        // 120 evaluations x 4 indicators: templates + indicators + employees (+ roles/projects/basic data) + a few multi-row inserts.
        $this->assertLessThanOrEqual(25, $queries, "$queries queries for 120 new evaluations");
        $this->assertSame(120, KpiEvaluation::count());
        $this->assertSame(480, DB::table('kpi_evaluation_details')->count());
    }

    public function test_pristine_drafts_of_a_deactivated_template_go_but_touched_ones_stay(): void
    {
        $this->people(6);
        $old = $this->template('self', 2);
        KpiAssignments::syncPeriod('2026-12', 1, true);
        // two of the six were already worked on: one self-assessed, one scored
        DB::table('kpi_evaluations')->where('employee_id', 1)->update(['self_assessed_at' => now()]);
        DB::table('kpi_evaluations')->where('employee_id', 2)->update(['overall_score' => 80]);
        DB::table('kpi_templates')->where('id', $old)->update(['is_active' => false]);

        $result = KpiAssignments::syncPeriod('2026-12', 1, true);

        $this->assertSame(['created' => 0, 'removed' => 4], $result);
        $this->assertSame([1, 2], KpiEvaluation::orderBy('employee_id')->pluck('employee_id')->map(fn ($v) => (int) $v)->all());
    }

    public function test_assigning_a_template_to_a_selection_skips_holders_and_repeats_and_looks_nothing_up_per_person(): void
    {
        $this->people(24);
        $tpl = $this->template('supervisor', 3);
        // 2 of the selection already hold this template for the period
        foreach ([1, 2] as $e) {
            DB::table('kpi_evaluations')->insert(['employee_id' => $e, 'template_id' => $tpl, 'period_month' => '2027-03', 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
        }
        session(['user' => ['id' => 99]]);
        $ids = array_merge(range(1, 24), [5]);   // 5 listed twice
        $request = \Illuminate\Http\Request::create('/x', 'POST', ['employee_ids' => $ids, 'template_id' => $tpl, 'period_month' => '2027-03'], [], [], ['HTTP_ACCEPT' => 'application/json']);

        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        $response = app(\App\Http\Controllers\HR\KpiController::class)->storeEvaluation($request);

        $this->assertSame('KPI evaluation created for 22 employee(s). (3 skipped as already existing for this period).', $response->getData()->message);
        $this->assertSame(24, KpiEvaluation::where('period_month', '2027-03')->count());
        $this->assertSame(22 * 3, DB::table('kpi_evaluation_details')->count());
        // no supervisor chosen: it falls back to the signed-in HR user for people without a direct supervisor
        $this->assertSame([99], KpiEvaluation::where('period_month', '2027-03')->whereNotIn('employee_id', [1, 2])->pluck('supervisor_id')->map(fn ($v) => (int) $v)->unique()->all());
        // 22 creations: one INSERT for the evaluation and one for its indicator rows each (+ a few fixed reads), no lookups per person
        $this->assertLessThanOrEqual(22 * 2 + 12, $queries, "$queries queries");
    }
}
