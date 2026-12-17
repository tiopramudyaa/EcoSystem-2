<?php

namespace Tests\Feature\LeavePermit;

use App\Http\Controllers\HR\LeavePermitController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The all-employees quota list and its export read every employee's quota through ONE batch (quotaSummaryContext) instead of
 * ~2 queries per leave type per employee (5,000+ queries for 240 people). The batch has to give exactly the numbers the
 * single-employee path gives: same types per gender, same approved/pending sums, same monthly reset for the CHD type.
 */
class LeaveQuotaBatchTest extends TestCase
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
        });
        Schema::create('employee_basic_data', function (Blueprint $t) {
            $t->unsignedBigInteger('employee_id')->primary();
            $t->string('gender')->nullable();
        });
        Schema::create('leave_permit_types', function (Blueprint $t) {
            $t->id();
            $t->string('code');
            $t->string('name')->nullable();
            $t->string('category')->nullable();
            $t->decimal('default_quota', 5, 1)->default(0);
            $t->string('gender_target')->default('all');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('leave_permit_applications', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('leave_permit_type_id');
            $t->date('start_date');
            $t->decimal('total_days', 5, 2)->default(1);
            $t->string('status')->default('pending');
        });
    }

    private function seedScenario(int $year, int $month): array
    {
        $types = [];
        foreach ([['CTH', 'all', 12], ['CMA', 'L', 3], ['CKM', 'P', 90], ['CHD', 'P', 1], ['CSK', 'all', 0]] as [$code, $gender, $quota]) {
            $types[$code] = DB::table('leave_permit_types')->insertGetId([
                'code' => $code, 'name' => $code, 'category' => 'leave', 'default_quota' => $quota, 'gender_target' => $gender, 'is_active' => 1,
            ]);
        }
        DB::table('leave_permit_types')->insert(['code' => 'OFF', 'gender_target' => 'all', 'is_active' => 0, 'default_quota' => 9]);

        // 1 = male, 2 = female, 3 = no basic data row at all
        foreach ([1 => 'Male', 2 => 'Female', 3 => null] as $id => $gender) {
            DB::table('employee')->insert(['employee_id' => $id, 'eci' => "E$id"]);
            if ($gender !== null) {
                DB::table('employee_basic_data')->insert(['employee_id' => $id, 'gender' => $gender]);
            }
        }

        $row = fn (int $emp, string $type, string $date, float $days, string $status) => DB::table('leave_permit_applications')->insert([
            'employee_id' => $emp, 'leave_permit_type_id' => $types[$type], 'start_date' => $date, 'total_days' => $days, 'status' => $status,
        ]);
        $thisMonth = sprintf('%04d-%02d-10', $year, $month);
        $otherMonth = sprintf('%04d-%02d-10', $year, $month === 1 ? 2 : 1);
        $lastYear = sprintf('%04d-%02d-10', $year - 1, $month);

        $row(1, 'CTH', $thisMonth, 2.5, 'approved');
        $row(1, 'CTH', $otherMonth, 1, 'pending');
        $row(1, 'CTH', $thisMonth, 4, 'rejected');       // neither approved nor pending: ignored
        $row(1, 'CTH', $lastYear, 5, 'approved');        // another year: ignored
        $row(2, 'CTH', $otherMonth, 3, 'approved');
        $row(2, 'CHD', $thisMonth, 1, 'approved');       // monthly reset: counts only in this month
        $row(2, 'CHD', $otherMonth, 1, 'approved');      // other month: ignored for CHD
        $row(2, 'CHD', $thisMonth, 0.5, 'pending');
        $row(1, 'CSK', $thisMonth, 2, 'approved');       // event based: counted but uncapped
        $row(3, 'CSK', $otherMonth, 1, 'pending');

        return $types;
    }

    public function test_batch_context_gives_exactly_the_single_employee_numbers(): void
    {
        $year = (int) date('Y');
        $month = (int) date('n');
        $this->seedScenario($year, $month);
        $controller = new LeavePermitController();
        $context = $controller->quotaSummaryContext($year);

        foreach ([1, 2, 3] as $employeeId) {
            $single = $controller->calculateUserQuotaSummary($employeeId, $year);
            $batch  = $controller->calculateUserQuotaSummary($employeeId, $year, null, $context);

            $this->assertNotEmpty($single, "employee $employeeId should have quota rows");
            $this->assertSame(json_encode($single), json_encode($batch), "employee $employeeId differs between the two paths");
        }

        // spot-check real numbers, so "both wrong in the same way" cannot pass
        $male = collect($controller->calculateUserQuotaSummary(1, $year, null, $context))->keyBy('type_code');
        $this->assertSame(2.5, $male['CTH']['used_quota']);
        $this->assertSame(1.0, $male['CTH']['pending_quota']);
        $this->assertSame(8.5, $male['CTH']['remaining_quota']);
        $this->assertArrayNotHasKey('CKM', $male->all(), 'a male employee does not get the female-only type');
        $this->assertArrayNotHasKey('OFF', $male->all(), 'an inactive type is never listed');

        $female = collect($controller->calculateUserQuotaSummary(2, $year, null, $context))->keyBy('type_code');
        $this->assertSame(1.0, $female['CHD']['used_quota'], 'CHD counts only the current month');
        $this->assertSame(0.5, $female['CHD']['pending_quota']);
        $this->assertArrayNotHasKey('CMA', $female->all(), 'a female employee does not get the male-only type');
    }

    public function test_batch_path_runs_no_query_per_employee(): void
    {
        $year = (int) date('Y');
        $this->seedScenario($year, (int) date('n'));
        $controller = new LeavePermitController();
        $context = $controller->quotaSummaryContext($year);

        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        foreach ([1, 2, 3, 1, 2, 3] as $employeeId) {
            $controller->calculateUserQuotaSummary($employeeId, $year, null, $context);
        }

        $this->assertSame(0, $queries, 'with a preloaded context nothing is read from the database per employee');
    }

    public function test_one_person_alone_costs_a_fixed_number_of_queries_not_two_per_type(): void
    {
        $year = (int) date('Y');
        $this->seedScenario($year, (int) date('n'));
        $controller = new LeavePermitController();

        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        $rows = $controller->calculateUserQuotaSummary(1, $year);

        $this->assertNotEmpty($rows);
        $this->assertLessThanOrEqual(4, $queries, 'types + gender + yearly sums + monthly sums, whatever the number of types');
    }

    public function test_the_context_limited_to_some_employees_gives_those_employees_the_same_numbers(): void
    {
        $year = (int) date('Y');
        $this->seedScenario($year, (int) date('n'));
        $controller = new LeavePermitController();
        $everyone = $controller->quotaSummaryContext($year);
        $limited  = $controller->quotaSummaryContext($year, null, [1, 3]);

        foreach ([1, 3] as $employeeId) {
            $this->assertSame(
                json_encode($controller->calculateUserQuotaSummary($employeeId, $year, null, $everyone)),
                json_encode($controller->calculateUserQuotaSummary($employeeId, $year, null, $limited)),
            );
        }
    }
}
