<?php

namespace Tests\Feature\Reimbursement;

use App\Models\Reimbursement\ReimbursementRequest;
use App\Services\Approval\ApprovalEngine;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * An approver assigned per document (project manager, replacement, ticket lead) is on no configured workflow. They must
 * keep access to that document after their own decision, and gain nothing on other documents. SQLite in-memory.
 */
class ObjectApproverAccessTest extends TestCase
{
    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not loaded.');
        }
        parent::setUp();

        Schema::create('reimbursement_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('employee_id');
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('reimbursement_request_approvals', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('reimbursement_request_id');
            $t->string('approver_type')->nullable();
            $t->unsignedBigInteger('approver_role_id')->nullable();
            $t->json('approver_employee_ids')->nullable();
            $t->boolean('chosen_by_requester')->default(false);
            $t->unsignedBigInteger('acted_by')->nullable();
            $t->string('status')->default('waiting');
            $t->timestamps();
        });
        Schema::create('employee_role_assignment', function (Blueprint $t) {
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('role_id');
        });

        DB::table('reimbursement_requests')->insert([['id' => 1, 'employee_id' => 10], ['id' => 2, 'employee_id' => 10]]);
        DB::table('reimbursement_request_approvals')->insert([
            ['reimbursement_request_id' => 1, 'approver_type' => 'employee', 'approver_employee_ids' => json_encode([20]), 'acted_by' => 20, 'status' => 'approved'],
        ]);
    }

    private function named(int $document, int $employee): bool
    {
        return app(ApprovalEngine::class)->namedOnDocument('reimbursement', ReimbursementRequest::findOrFail($document), $employee);
    }

    public function test_an_approver_keeps_access_after_acting(): void
    {
        $this->assertTrue($this->named(1, 20));
    }

    /** The two review pages (module page and My Approvals) must both stay open after the decision. */
    public function test_both_review_pages_stay_open_for_an_approver_who_already_acted(): void
    {
        $gate = new \ReflectionMethod(\App\Http\Middleware\CheckMenuOrDesignatedApprover::class, 'isNamedOnRouteDocument');
        $middleware = app(\App\Http\Middleware\CheckMenuOrDesignatedApprover::class);
        $request = function (array $parameters) {
            $request = \Illuminate\Http\Request::create('/x');
            $request->setRouteResolver(fn () => new class($parameters) {
                public function __construct(private array $parameters) {}
                public function parameter($name, $default = null) { return $this->parameters[$name] ?? $default; }
            });

            return $request;
        };

        $this->assertTrue($gate->invoke($middleware, $request(['module' => 'reimbursement', 'id' => 1]), 'any', 20));
        $this->assertTrue($gate->invoke($middleware, $request(['reimbursementRequest' => ReimbursementRequest::find(1)]), 'reimbursement', 20));
        $this->assertFalse($gate->invoke($middleware, $request(['module' => 'reimbursement', 'id' => 2]), 'any', 20));
        $this->assertFalse($gate->invoke($middleware, $request(['module' => 'reimbursement', 'id' => 1]), 'any', 10));
    }

    public function test_it_gives_no_access_to_another_document_or_to_a_stranger(): void
    {
        $this->assertFalse($this->named(2, 20));
        $this->assertFalse($this->named(1, 30));
    }

    public function test_being_only_the_requester_does_not_open_the_review_page(): void
    {
        $this->assertFalse($this->named(1, 10));
    }
}
