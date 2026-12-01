<?php

namespace Tests\Feature\Reimbursement;

use App\Models\ObjectFund\ObjectFlowSetting;
use App\Services\ObjectFund\ObjectApproverResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Who approves an expense charged to an Object. The rules that protect money: the Project Manager approval never
 * disappears silently, nobody is assigned to approve their own expense, and a replacement is used when a role is
 * empty or held by the requester. SQLite in-memory with only the tables the resolver reads.
 */
class ObjectApproverResolverTest extends TestCase
{
    private const REQUESTER = 1;
    private const ADMIN = 2;
    private const PM = 3;
    private const ADMIN_REPLACEMENT = 4;   // "Fithriya": takes the admin step when a project has none
    private const PM_REPLACEMENT = 5;
    private const OLD_LEAD = 6;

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
            $t->id();
            $t->unsignedBigInteger('employee_id');
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
        });
        Schema::create('delivery_projects', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->boolean('is_closed')->default(false);
            $t->unsignedBigInteger('project_admin_id')->nullable();
            $t->unsignedBigInteger('project_manager_id')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('delivery_project_employee', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('delivery_projects_id');
            $t->unsignedBigInteger('employee_id')->nullable();
            $t->string('role')->nullable();
            $t->date('start_date')->nullable();
            $t->date('end_date')->nullable();
        });

        foreach (range(1, 6) as $id) {
            DB::table('employee')->insert(['employee_id' => $id, 'eci' => 'E' . $id, 'is_active' => true]);
        }
    }

    private function project(?int $admin, ?int $manager): int
    {
        return DB::table('delivery_projects')->insertGetId(['name' => 'Alpha', 'project_admin_id' => $admin, 'project_manager_id' => $manager]);
    }

    private function settings(array $overrides = []): ObjectFlowSetting
    {
        return new ObjectFlowSetting($overrides + [
            'project_admin_enabled' => true, 'project_manager_enabled' => true, 'project_order' => 'admin_first',
            'project_fallback_employee_id' => self::ADMIN_REPLACEMENT,
            'project_manager_fallback_employee_id' => self::PM_REPLACEMENT,
        ]);
    }

    /** @return array{0: array<int, int>, 1: ?string, 2: array<int, string>} */
    private function resolve(int $projectId, int $requester = self::REQUESTER, array $settings = []): array
    {
        $result = (new ObjectApproverResolver())->resolve(
            [['cost_center_type' => 'project', 'delivery_project_id' => $projectId]], $requester, $this->settings($settings)
        );

        return [array_map(fn ($s) => $s['approver_employee_ids'][0] ?? 0, $result['steps']), $result['error'], $result['skipped']];
    }

    public function test_admin_then_manager_approve_a_complete_project(): void
    {
        [$who, $error] = $this->resolve($this->project(self::ADMIN, self::PM));

        $this->assertNull($error);
        $this->assertSame([self::ADMIN, self::PM], $who);
    }

    public function test_a_project_without_admin_goes_to_the_admin_replacement_and_the_manager_still_approves(): void
    {
        [$who] = $this->resolve($this->project(null, self::PM));

        $this->assertSame([self::ADMIN_REPLACEMENT, self::PM], $who);
    }

    public function test_a_project_without_admin_and_manager_still_has_two_different_approvals(): void
    {
        [$who] = $this->resolve($this->project(null, null));

        $this->assertSame([self::ADMIN_REPLACEMENT, self::PM_REPLACEMENT], $who);
    }

    public function test_when_the_requester_is_the_manager_the_replacement_approves(): void
    {
        [$who, $error, $notes] = $this->resolve($this->project(self::ADMIN, self::PM), self::PM);

        $this->assertNull($error);
        $this->assertSame([self::ADMIN, self::PM_REPLACEMENT], $who);
        $this->assertNotEmpty($notes);
    }

    public function test_the_manager_approval_is_never_skipped_when_there_is_no_replacement(): void
    {
        [$who, $error] = $this->resolve($this->project(self::ADMIN, self::PM), self::PM, ['project_manager_fallback_employee_id' => null]);

        $this->assertSame([], $who);
        $this->assertStringContainsString('Project Manager', (string) $error);
    }

    public function test_the_admin_replacement_filing_for_a_project_without_admin_does_not_approve_themselves(): void
    {
        [$who, $error] = $this->resolve($this->project(null, self::PM), self::ADMIN_REPLACEMENT);

        $this->assertNull($error);
        $this->assertSame([self::PM], $who);
    }

    public function test_a_missing_manager_without_replacement_refuses_the_submission(): void
    {
        [, $error] = $this->resolve($this->project(self::ADMIN, null), self::REQUESTER, ['project_manager_fallback_employee_id' => null]);

        $this->assertStringContainsString('no Project Manager', (string) $error);
    }

    public function test_only_assignments_valid_today_count_and_project_manager_outranks_lead(): void
    {
        $id = $this->project(self::ADMIN, null);
        DB::table('delivery_project_employee')->insert([
            ['delivery_projects_id' => $id, 'employee_id' => self::OLD_LEAD, 'role' => 'Lead', 'start_date' => null, 'end_date' => null],
            ['delivery_projects_id' => $id, 'employee_id' => self::PM_REPLACEMENT, 'role' => 'Project Manager', 'start_date' => null, 'end_date' => now()->subDay()->toDateString()],
            ['delivery_projects_id' => $id, 'employee_id' => self::PM, 'role' => 'Project Manager', 'start_date' => now()->subMonth()->toDateString(), 'end_date' => null],
        ]);

        [$who] = $this->resolve($id);

        $this->assertSame([self::ADMIN, self::PM], $who);
    }
}
