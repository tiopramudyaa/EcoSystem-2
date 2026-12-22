<?php

namespace Tests\Feature\Reimbursement;

use App\Http\Controllers\HR_General\ReimbursementSettingController;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use ReflectionMethod;
use Tests\TestCase;

/** Dasar Reimbursement dari Timesheet: migrasi, aturan isian Settings, dan kunci anti dobel. In-memory SQLite. */
class TimesheetSettingTest extends TestCase
{
    private $migration;

    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not loaded (run: php -d extension=pdo_sqlite -d extension=sqlite3 vendor/bin/phpunit).');
        }
        parent::setUp();

        Schema::create('reimbursement_settings', fn (Blueprint $t) => $t->id());
        Schema::create('reimbursement_requests', fn (Blueprint $t) => $t->id());
        Schema::create('menu', function (Blueprint $t) {
            $t->id();
            $t->string('slug');
        });
        Schema::create('employee', function (Blueprint $t) {
            $t->unsignedBigInteger('employee_id')->primary();
            $t->boolean('is_active');
        });
        DB::table('employee')->insert([['employee_id' => 1, 'is_active' => 1], ['employee_id' => 2, 'is_active' => 0]]);
        DB::table('reimbursement_requests')->insert(['id' => 1]);

        $this->migration = require base_path('database/migrations/2026_12_21_000001_add_timesheet_to_reimbursement.php');
        $this->migration->up();
    }

    private function passes(array $override): bool
    {
        $method = new ReflectionMethod(ReimbursementSettingController::class, 'timesheetRules');
        $input  = $override + [
            'ts_payee_mode' => 'each', 'ts_coordinator_id' => null, 'ts_rate_project' => null,
            'ts_rate_non_project' => null, 'ts_rate_office' => null, 'ts_paid_presence' => 'all', 'ts_min_hours' => 0,
        ];

        return Validator::make($input, $method->invoke(new ReimbursementSettingController()))->passes();
    }

    public function test_rules_accept_empty_rates_and_refuse_bad_values(): void
    {
        $this->assertTrue($this->passes([]));
        $this->assertTrue($this->passes(['ts_rate_project' => 100000]));
        $this->assertFalse($this->passes(['ts_rate_project' => 0]));
        $this->assertFalse($this->passes(['ts_min_hours' => 17]));
        $this->assertFalse($this->passes(['ts_paid_presence' => 'remote']));
    }

    public function test_one_coordinator_needs_an_active_employee(): void
    {
        $this->assertFalse($this->passes(['ts_payee_mode' => 'one']));
        $this->assertFalse($this->passes(['ts_payee_mode' => 'one', 'ts_coordinator_id' => 2]));
        $this->assertTrue($this->passes(['ts_payee_mode' => 'one', 'ts_coordinator_id' => 1]));
    }

    public function test_an_entry_can_be_in_one_document_until_it_is_released(): void
    {
        $row = [
            'reimbursement_request_id' => 1, 'timesheet_id' => 7, 'active_timesheet_id' => 7,
            'employee_id' => 1, 'work_date' => '2026-12-01', 'daily_rate' => 100000,
        ];
        DB::table('reimbursement_timesheet_links')->insert($row);

        try {
            DB::table('reimbursement_timesheet_links')->insert($row);
            $this->fail('The same entry was linked twice.');
        } catch (QueryException) {
            $this->assertSame(1, DB::table('reimbursement_timesheet_links')->count());
        }

        DB::table('reimbursement_timesheet_links')->update(['active_timesheet_id' => null]);
        DB::table('reimbursement_timesheet_links')->insert($row);
        $this->assertSame(2, DB::table('reimbursement_timesheet_links')->count());
    }

    public function test_the_migration_can_be_rolled_back(): void
    {
        $this->migration->down();

        $this->assertFalse(Schema::hasTable('reimbursement_timesheet_links'));
        $this->assertFalse(Schema::hasColumn('reimbursement_settings', 'ts_payee_mode'));
    }
}
