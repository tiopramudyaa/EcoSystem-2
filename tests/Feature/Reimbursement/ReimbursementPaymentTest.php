<?php

namespace Tests\Feature\Reimbursement;

use App\Models\Reimbursement\ReimbursementRequest;
use App\Services\Reimbursement\ReimbursementService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Reimbursement no longer ends at "approved": an approved document is AWAITING PAYMENT until Finance records it, then PAID. These tests
 * pin the rules — only an approved, unpaid, not-deleted document can be paid; once; never in the future; a reversal needs a reason —
 * and that the requester is told. In-memory SQLite with only the tables this reads.
 */
class ReimbursementPaymentTest extends TestCase
{
    private const REQUESTER = 11;
    private const FINANCE = 31;

    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not loaded (run: php -d extension=pdo_sqlite -d extension=sqlite3 vendor/bin/phpunit).');
        }
        parent::setUp();

        Schema::create('reimbursement_requests', function (Blueprint $t) {
            $t->id();
            $t->string('request_no');
            $t->unsignedBigInteger('employee_id');
            $t->date('request_date');
            $t->string('title')->nullable();
            $t->string('currency', 3)->default('IDR');
            $t->decimal('total_amount', 15, 2)->default(0);
            $t->unsignedSmallInteger('item_count')->default(1);
            $t->string('status');
            $t->unsignedSmallInteger('current_step_order')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->unsignedBigInteger('paid_by')->nullable();
            $t->string('payment_reference', 100)->nullable();
            $t->string('payment_note', 255)->nullable();
            $t->unsignedBigInteger('deleted_by')->nullable();
            $t->string('delete_reason')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('reimbursement_request_approvals', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('reimbursement_request_id');
            $t->unsignedTinyInteger('order_seq');
            $t->string('step_name', 100);
            $t->string('approver_type', 20)->default('employee');
            $t->unsignedBigInteger('approver_role_id')->nullable();
            $t->json('approver_employee_ids')->nullable();
            $t->string('signs_as')->nullable();
            $t->string('action', 10)->default('sign');
            $t->string('origin')->nullable();
            $t->string('signature_path')->nullable();
            $t->timestamp('signed_at')->nullable();
            $t->string('status', 20)->default('waiting');
            $t->unsignedBigInteger('acted_by')->nullable();
            $t->timestamp('acted_at')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('employee', function (Blueprint $t) {
            $t->id('employee_id');
            $t->string('eci')->nullable();
            $t->boolean('is_active')->default(true);
        });
        Schema::create('employee_role_assignment', function (Blueprint $t) {
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('role_id');
        });
        Schema::create('notifications', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('employee_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('type');
            $t->unsignedBigInteger('ticket_id')->nullable();
            $t->unsignedBigInteger('from_employee_id')->nullable();
            $t->string('from_name')->nullable();
            $t->text('preview')->nullable();
            $t->string('link')->nullable();
            $t->boolean('is_read')->default(false);
            $t->timestamps();
        });
    }

    private function request(string $status = 'approved', array $extra = []): ReimbursementRequest
    {
        $id = DB::table('reimbursement_requests')->insertGetId($extra + [
            'request_no' => 'RB/2026/10/00001', 'employee_id' => self::REQUESTER, 'request_date' => '2026-10-05', 'title' => 'Taxi to client',
            'total_amount' => 150000, 'status' => $status, 'completed_at' => $status === 'approved' ? now() : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return ReimbursementRequest::find($id);
    }

    private function service(): ReimbursementService
    {
        return app(ReimbursementService::class);
    }

    public function test_an_approved_document_starts_as_awaiting_payment(): void
    {
        $doc = $this->request();

        $this->assertSame('awaiting', $doc->paymentStatus());
        $this->assertTrue($doc->isPayable());
        $this->assertSame('Awaiting payment', $doc->paymentLabel());
        $this->assertSame(1, ReimbursementRequest::awaitingPayment()->count());
        $this->assertSame(0, ReimbursementRequest::paid()->count());
    }

    public function test_only_an_approved_document_has_a_payment_state(): void
    {
        foreach (['submitted', 'in_review', 'rejected'] as $status) {
            $doc = $this->request($status);
            $this->assertNull($doc->paymentStatus(), "$status has no payment state");
            $this->assertFalse($doc->isPayable());
            $result = $this->service()->markPaid($doc, self::FINANCE, []);
            $this->assertFalse($result['allowed'], "$status cannot be paid");
            $this->assertNull($doc->fresh()->paid_at);
        }
    }

    public function test_recording_a_payment_marks_it_paid_with_who_when_and_reference_and_tells_the_requester(): void
    {
        $doc = $this->request();

        $result = $this->service()->markPaid($doc, self::FINANCE, ['paid_on' => '2026-10-10', 'reference' => 'TRF-889', 'note' => 'Batch 3']);

        $this->assertTrue($result['allowed']);
        $fresh = $doc->fresh();
        $this->assertSame('paid', $fresh->paymentStatus());
        $this->assertSame('2026-10-10', $fresh->paid_at->toDateString());
        $this->assertSame(self::FINANCE, (int) $fresh->paid_by);
        $this->assertSame('TRF-889', $fresh->payment_reference);
        $this->assertSame('Paid 10 Oct 2026', $fresh->paymentLabel());
        $this->assertSame('approved', $fresh->status, 'the approval status is untouched');
        $this->assertSame(1, ReimbursementRequest::paid()->count());
        $this->assertSame(0, ReimbursementRequest::awaitingPayment()->count());

        $note = DB::table('notifications')->where('type', 'reimbursement_paid')->first();
        $this->assertNotNull($note, 'the requester is told');
        $this->assertSame(self::REQUESTER, (int) $note->employee_id);
    }

    public function test_a_document_cannot_be_paid_twice(): void
    {
        $doc = $this->request();
        $this->service()->markPaid($doc, self::FINANCE, ['paid_on' => '2026-10-10', 'reference' => 'FIRST']);

        $second = $this->service()->markPaid($doc->fresh(), self::FINANCE, ['paid_on' => '2026-10-11', 'reference' => 'SECOND']);

        $this->assertFalse($second['allowed']);
        $this->assertStringContainsString('already paid', $second['reason']);
        $this->assertSame('FIRST', $doc->fresh()->payment_reference, 'the first payment record is kept');
    }

    public function test_a_payment_date_in_the_future_is_refused(): void
    {
        $doc = $this->request();

        $result = $this->service()->markPaid($doc, self::FINANCE, ['paid_on' => now()->addDays(3)->toDateString()]);

        $this->assertFalse($result['allowed']);
        $this->assertNull($doc->fresh()->paid_at);
    }

    public function test_a_deleted_document_cannot_be_paid(): void
    {
        $doc = $this->request();
        $doc->delete();

        $result = $this->service()->markPaid($doc->fresh() ?? ReimbursementRequest::withTrashed()->find($doc->id), self::FINANCE, []);

        $this->assertFalse($result['allowed']);
    }

    public function test_reversing_a_payment_needs_a_reason_and_puts_the_document_back_to_awaiting(): void
    {
        $doc = $this->request();
        $this->service()->markPaid($doc, self::FINANCE, ['paid_on' => '2026-10-10', 'reference' => 'TRF-1']);

        $noReason = $this->service()->reversePayment($doc->fresh(), self::FINANCE, '  ');
        $this->assertFalse($noReason['allowed']);
        $this->assertTrue($doc->fresh()->isPaid(), 'still paid without a reason');

        $ok = $this->service()->reversePayment($doc->fresh(), self::FINANCE, 'Paid to the wrong account');
        $this->assertTrue($ok['allowed']);

        $fresh = $doc->fresh();
        $this->assertSame('awaiting', $fresh->paymentStatus());
        $this->assertNull($fresh->paid_at);
        $this->assertNull($fresh->payment_reference);
        $this->assertStringContainsString('Paid to the wrong account', $fresh->payment_note, 'the reason is kept on the document');
        $this->assertStringContainsString('TRF-1', $fresh->payment_note, 'and what was reversed');
        $this->assertSame(1, DB::table('notifications')->where('type', 'reimbursement_payment_reversed')->count());
    }

    public function test_there_is_nothing_to_reverse_on_an_unpaid_document(): void
    {
        $doc = $this->request();

        $this->assertFalse($this->service()->reversePayment($doc, self::FINANCE, 'No reason needed')['allowed']);
    }

    // ── "Mark transfer done" steps (Accounting, Cashier) ────────────────────

    private const CASHIER = 41;

    /** An approved document: the director signed, Accounting then Cashier still have to confirm the transfer. */
    private function withTransferSteps(string $status = 'approved'): ReimbursementRequest
    {
        $doc = $this->request($status);
        foreach ([
            [1, 'Direksi', 'direksi', 'sign', 'approved', 21],
            [2, 'Accounting', 'accounting', 'done', 'waiting', self::FINANCE],
            [3, 'Cashier', 'cashier', 'done', 'waiting', self::CASHIER],
        ] as [$seq, $name, $signs, $action, $stepStatus, $person]) {
            DB::table('reimbursement_request_approvals')->insert([
                'reimbursement_request_id' => $doc->id, 'order_seq' => $seq, 'step_name' => $name, 'signs_as' => $signs, 'action' => $action,
                'status' => $stepStatus, 'approver_employee_ids' => json_encode([$person]),
            ]);
        }

        return $doc->fresh();
    }

    public function test_the_transfer_is_confirmed_in_order_and_the_last_confirmation_marks_the_document_paid(): void
    {
        $doc = $this->withTransferSteps();
        $this->assertSame('Accounting', $doc->currentTransferStep()->step_name);

        $this->assertFalse($this->service()->markTransferDone($doc, self::CASHIER)['allowed'], 'the cashier waits for accounting');

        $first = $this->service()->markTransferDone($doc->fresh(), self::FINANCE, 'TRF-1');
        $this->assertTrue($first['allowed']);
        $this->assertFalse($first['paid']);
        $this->assertSame('awaiting', $doc->fresh()->paymentStatus());

        $last = $this->service()->markTransferDone($doc->fresh(), self::CASHIER);
        $this->assertTrue($last['allowed']);
        $this->assertTrue($last['paid']);
        $this->assertTrue($doc->fresh()->isPaid());
        $this->assertSame(self::CASHIER, (int) $doc->fresh()->paid_by);
        $this->assertSame(1, DB::table('notifications')->where('type', 'reimbursement_paid')->count());
    }

    public function test_a_transfer_cannot_be_confirmed_before_the_document_is_approved(): void
    {
        $doc = $this->withTransferSteps('in_review');

        $this->assertNull($doc->currentTransferStep());
        $this->assertFalse($this->service()->markTransferDone($doc, self::FINANCE)['allowed']);
    }

    public function test_the_requester_cannot_confirm_the_transfer_of_their_own_reimbursement(): void
    {
        $doc = $this->withTransferSteps();
        DB::table('reimbursement_request_approvals')->where('order_seq', 2)->update(['approver_employee_ids' => json_encode([self::REQUESTER])]);

        $this->assertFalse($this->service()->markTransferDone($doc->fresh(), self::REQUESTER)['allowed']);
    }

    public function test_paying_directly_closes_the_waiting_transfer_steps_and_a_reversal_reopens_them(): void
    {
        $doc = $this->withTransferSteps();

        $this->assertTrue($this->service()->markPaid($doc, self::FINANCE, ['paid_on' => '2026-10-10'])['allowed']);
        $this->assertSame(['skipped', 'skipped'], $doc->approvals()->where('action', 'done')->pluck('status')->all());

        $this->assertTrue($this->service()->reversePayment($doc->fresh(), self::FINANCE, 'Wrong account')['allowed']);
        $this->assertSame(['waiting', 'waiting'], $doc->approvals()->where('action', 'done')->pluck('status')->all());
        $this->assertSame('Accounting', $doc->fresh()->currentTransferStep()->step_name);
    }

    public function test_only_sign_steps_get_a_signature_box_and_direksi_is_labelled_approver(): void
    {
        Schema::create('employee_basic_data', function (Blueprint $t) {
            $t->id('basic_data_id');
            $t->unsignedBigInteger('employee_id');
            $t->string('nick_name')->nullable();
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
        });
        $doc = $this->withTransferSteps();
        DB::table('reimbursement_request_approvals')->insert([
            'reimbursement_request_id' => $doc->id, 'order_seq' => 4, 'step_name' => 'GA Approver', 'signs_as' => 'ga_approver', 'action' => 'review', 'status' => 'approved',
        ]);
        DB::table('reimbursement_request_approvals')->insert([
            'reimbursement_request_id' => $doc->id, 'order_seq' => 5, 'step_name' => 'Project Manager: Alpha', 'action' => 'sign', 'status' => 'approved',
        ]);

        $boxes = $this->service()->signatureBoxes($doc->fresh('approvals'));

        $this->assertSame(['Requester', 'Approver', 'Project Manager'], array_column($boxes, 'label'));
    }
}
