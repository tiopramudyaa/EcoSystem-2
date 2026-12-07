<?php

namespace Tests\Unit;

use App\Exceptions\AccommodationException;
use App\Http\Controllers\AccommodationController;
use App\Models\AccommodationRequest;
use App\Services\AccommodationMailer;
use App\Services\AccommodationService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Management > Accommodation: rules of the request, the approval, and the email sent through
 * Microsoft Graph. Today is frozen on Monday 7 December 2026.
 */
class AccommodationTest extends TestCase
{
    private const REQUESTER = 10;
    private const APPROVER  = 11;
    private const TRAVELER  = 12;

    private const PROJECT        = 1;
    private const CLOSED_PROJECT = 2;

    private const TICKET        = 5;
    private const CLOSED_TICKET = 6;

    private AccommodationService $service;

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

        Carbon::setTestNow(Carbon::parse('2026-12-07 10:00:00', 'Asia/Jakarta'));

        $this->createTables();
        $this->seedData();

        Storage::fake('local');
        Cache::put('password_setup.ms_graph_token', 'fake-token', 600);
        config(['services.microsoft_graph.sender_email' => 'sender@example.test']);

        $this->service = app(AccommodationService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── create: dates ─────────────────────────────────────────────────────────

    public function test_create_stores_a_submitted_request_with_a_pending_email(): void
    {
        $request = $this->makeRequest(['cc_emails' => ['B@Example.test', 'b@example.test', 'to@example.test']]);

        $this->assertSame('submitted', $request->status);
        $this->assertSame('pending', $request->email_status);
        $this->assertSame('to@example.test', $request->to_email);
        // Lower-cased, de-duplicated, and the To address is not repeated as CC.
        $this->assertSame(['b@example.test'], $request->cc_emails);
        $this->assertSame(2, $request->items[0]->nights());
    }

    public function test_start_date_cannot_be_in_the_past(): void
    {
        $this->expectException(AccommodationException::class);
        $this->expectExceptionMessage('Row 1: start date cannot be in the past.');

        $this->makeRequest(['check_in' => '2026-12-06', 'check_out' => '2026-12-08']);
    }

    public function test_start_date_today_is_allowed(): void
    {
        $request = $this->makeRequest(['check_in' => '2026-12-07', 'check_out' => '2026-12-08']);

        $this->assertSame(1, $request->items[0]->nights());
    }

    public function test_a_hotel_finish_date_must_be_after_the_start_date(): void
    {
        $this->expectException(AccommodationException::class);
        $this->expectExceptionMessage('finish date must be after start date');

        $this->makeRequest(['check_in' => '2026-12-10', 'check_out' => '2026-12-10']);
    }

    // ── create: who and what ──────────────────────────────────────────────────

    public function test_employee_must_be_active(): void
    {
        DB::table('employee')->where('employee_id', self::TRAVELER)->update(['is_active' => false]);

        $this->expectException(AccommodationException::class);
        $this->expectExceptionMessage('not found or is not active');

        $this->makeRequest();
    }

    public function test_project_must_exist_and_not_be_closed(): void
    {
        try {
            $this->makeRequest(['delivery_project_id' => 999]);
            $this->fail('Expected an unknown project to be rejected.');
        } catch (AccommodationException $e) {
            $this->assertStringContainsString('project was not found', $e->getMessage());
        }

        $this->expectException(AccommodationException::class);
        $this->expectExceptionMessage('project is closed');

        $this->makeRequest(['delivery_project_id' => self::CLOSED_PROJECT]);
    }

    public function test_overlapping_dates_for_the_same_employee_are_rejected(): void
    {
        $this->makeRequest(['check_in' => '2026-12-10', 'check_out' => '2026-12-14']);

        try {
            $this->makeRequest(['check_in' => '2026-12-13', 'check_out' => '2026-12-16']);
            $this->fail('Expected the overlapping request to be rejected.');
        } catch (AccommodationException $e) {
            $this->assertStringContainsString('overlaps', $e->getMessage());
        }

        // Back to back is fine: checking out on the 14th and in again on the 14th.
        $next = $this->makeRequest(['check_in' => '2026-12-14', 'check_out' => '2026-12-16']);
        $this->assertSame('submitted', $next->status);
    }

    public function test_a_rejected_request_does_not_block_new_dates(): void
    {
        $first = $this->makeRequest(['check_in' => '2026-12-10', 'check_out' => '2026-12-14']);
        $this->service->reject($first, self::APPROVER, 'Wrong hotel');

        $again = $this->makeRequest(['check_in' => '2026-12-10', 'check_out' => '2026-12-14']);

        $this->assertSame('submitted', $again->status);
    }

    public function test_cc_addresses_must_be_valid_and_at_most_ten(): void
    {
        try {
            $this->makeRequest(['cc_emails' => ['not-an-email']]);
            $this->fail('Expected an invalid CC to be rejected.');
        } catch (AccommodationException $e) {
            $this->assertStringContainsString('not a valid CC', $e->getMessage());
        }

        $this->expectException(AccommodationException::class);
        $this->expectExceptionMessage('at most 10 CC');

        $this->makeRequest(['cc_emails' => array_map(fn ($i) => "cc{$i}@example.test", range(1, 11))]);
    }

    // ── create: attachments ───────────────────────────────────────────────────

    public function test_attachments_are_stored_privately(): void
    {
        $request = $this->makeRequest([], [UploadedFile::fake()->create('voucher.pdf', 100, 'application/pdf')]);

        $file = $request->attachments()->first();
        $this->assertSame('voucher.pdf', $file->original_name);
        Storage::disk('local')->assertExists($file->path);
        $this->assertStringStartsWith('accommodation/' . $request->id . '/', $file->path);
    }

    public function test_attachment_rules(): void
    {
        $cases = [
            'extension'  => [[UploadedFile::fake()->create('run.exe', 10)], 'not allowed'],
            'file size'  => [[UploadedFile::fake()->create('big.pdf', 3000)], '2 MB or smaller'],
            'file count' => [array_map(fn ($i) => UploadedFile::fake()->create("f{$i}.pdf", 10), range(1, 6)), 'at most 5 files'],
            'total size' => [[
                UploadedFile::fake()->create('a.pdf', 1500),
                UploadedFile::fake()->create('b.pdf', 1500),
            ], '2.5 MB or smaller'],
        ];

        foreach ($cases as $name => [$files, $message]) {
            try {
                $this->makeRequest([], $files);
                $this->fail("Expected the {$name} rule to reject the upload.");
            } catch (AccommodationException $e) {
                $this->assertStringContainsString($message, $e->getMessage(), $name);
            }
        }

        $this->assertSame(0, AccommodationRequest::count(), 'A rejected upload must not leave a request behind.');
    }

    // ── approve and the email ─────────────────────────────────────────────────

    public function test_approve_sends_the_email_through_graph(): void
    {
        Http::fake(['*' => Http::response('', 202)]);

        $request = $this->makeRequest(
            ['cc_emails' => ['cc@example.test'], 'bcc_emails' => ['Hidden@Example.test', 'cc@example.test']],
            [UploadedFile::fake()->create('voucher.pdf', 50, 'application/pdf')]
        );

        $approved = $this->service->approve($request, self::APPROVER);

        $this->assertSame('approved', $approved->status);
        $this->assertSame(self::APPROVER, (int) $approved->decided_by);
        $this->assertSame('sent', $approved->email_status);
        $this->assertNull($approved->email_error);
        $this->assertNotNull($approved->email_sent_at);
        $this->assertSame(1, $approved->email_attempts);

        Http::assertSentCount(1);
        Http::assertSent(function (HttpRequest $http) {
            $message = $http['message'];

            return str_ends_with($http->url(), '/users/sender@example.test/sendMail')
                && $http->hasHeader('Authorization', 'Bearer fake-token')
                && $message['toRecipients'][0]['emailAddress']['address'] === 'to@example.test'
                && $message['ccRecipients'][0]['emailAddress']['address'] === 'cc@example.test'
                && count($message['bccRecipients']) === 1
                && $message['bccRecipients'][0]['emailAddress']['address'] === 'hidden@example.test'
                && str_contains($message['body']['content'], 'Budi Santoso')
                && $message['attachments'][0]['name'] === 'voucher.pdf'
                && $message['attachments'][0]['@odata.type'] === '#microsoft.graph.fileAttachment'
                && $message['subject'] === '[Accommodation Request] #3000001 Kick off project';
        });
    }

    public function test_nothing_is_sent_before_approval(): void
    {
        Http::fake();

        $this->makeRequest();

        Http::assertNothingSent();
    }

    public function test_requester_cannot_approve_or_reject_their_own_request(): void
    {
        Http::fake();
        $request = $this->makeRequest();

        foreach (['approve', 'reject'] as $action) {
            try {
                $action === 'approve'
                    ? $this->service->approve($request, self::REQUESTER)
                    : $this->service->reject($request, self::REQUESTER, 'No');
                $this->fail("Expected {$action} on your own request to be refused.");
            } catch (AccommodationException $e) {
                $this->assertStringContainsString('your own request', $e->getMessage());
            }
        }

        $this->assertSame('submitted', $request->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_only_a_submitted_request_can_be_decided(): void
    {
        Http::fake(['*' => Http::response('', 202)]);
        $request = $this->makeRequest();
        $this->service->approve($request, self::APPROVER);

        foreach (['approve', 'reject'] as $action) {
            try {
                $action === 'approve'
                    ? $this->service->approve($request, self::APPROVER)
                    : $this->service->reject($request, self::APPROVER, 'Late');
                $this->fail("Expected {$action} on a decided request to be refused.");
            } catch (AccommodationException $e) {
                $this->assertStringContainsString('Only submitted requests', $e->getMessage());
            }
        }

        Http::assertSentCount(1); // approving twice must not email twice
    }

    public function test_reject_records_the_reason_and_sends_no_email(): void
    {
        Http::fake();
        $request = $this->makeRequest();

        $rejected = $this->service->reject($request, self::APPROVER, 'Use the company hotel');

        $this->assertSame('rejected', $rejected->status);
        $this->assertSame('Use the company hotel', $rejected->rejection_reason);
        $this->assertSame('pending', $rejected->email_status);
        Http::assertNothingSent();
    }

    // ── a failed email does not undo the approval ─────────────────────────────

    public function test_graph_failure_keeps_the_approval_and_marks_the_email_failed(): void
    {
        Http::fake(['*' => Http::response(
            ['error' => ['code' => 'ErrorInvalidRecipients', 'message' => 'Recipient is not valid']],
            400
        )]);
        $request = $this->makeRequest();

        $approved = $this->service->approve($request, self::APPROVER);

        $this->assertSame('approved', $approved->status);
        $this->assertSame('failed', $approved->email_status);
        $this->assertStringContainsString('ErrorInvalidRecipients', $approved->email_error);
        $this->assertNull($approved->email_sent_at);
        $this->assertSame(1, $approved->email_attempts);
    }

    public function test_resend_after_a_failure_sends_once_and_then_refuses(): void
    {
        Http::fakeSequence()
            ->push(['error' => ['code' => 'ServiceUnavailable', 'message' => 'Try later']], 503)
            ->push('', 202);

        $request  = $this->makeRequest();
        $approved = $this->service->approve($request, self::APPROVER);
        $this->assertSame('failed', $approved->email_status);

        $resent = $this->service->resend($approved);
        $this->assertSame('sent', $resent->email_status);
        $this->assertNull($resent->email_error);
        $this->assertSame(2, $resent->email_attempts);

        try {
            $this->service->resend($resent);
            $this->fail('Expected resending a sent email to be refused.');
        } catch (AccommodationException $e) {
            $this->assertStringContainsString('already sent', $e->getMessage());
        }

        Http::assertSentCount(2);
    }

    public function test_resend_can_correct_the_recipient_after_a_failure(): void
    {
        Http::fakeSequence()
            ->push(['error' => ['code' => 'ErrorInvalidRecipients', 'message' => 'bad']], 400)
            ->push('', 202);

        $request  = $this->makeRequest(['cc_emails' => ['old-cc@example.test']]);
        $approved = $this->service->approve($request, self::APPROVER);
        $this->assertSame('failed', $approved->email_status);

        $resent = $this->service->resend($approved, 'Right@Example.test', ['new-cc@example.test', 'right@example.test']);

        $this->assertSame('sent', $resent->email_status);
        $this->assertSame('right@example.test', $resent->to_email);
        $this->assertSame(['new-cc@example.test'], $resent->cc_emails);

        Http::assertSent(fn (HttpRequest $http) => ($http['message']['toRecipients'][0]['emailAddress']['address'] ?? null) === 'right@example.test'
            && ($http['message']['ccRecipients'][0]['emailAddress']['address'] ?? null) === 'new-cc@example.test');
    }

    public function test_resend_keeps_the_addresses_when_none_are_given_and_refuses_a_bad_one(): void
    {
        Http::fakeSequence()->push('', 500)->push('', 202);

        $request  = $this->makeRequest(['cc_emails' => ['cc@example.test']]);
        $approved = $this->service->approve($request, self::APPROVER);

        try {
            $this->service->resend($approved, 'not-an-email');
            $this->fail('Expected an invalid address to be refused.');
        } catch (AccommodationException $e) {
            $this->assertStringContainsString('not a valid email', $e->getMessage());
        }
        $this->assertSame('failed', $approved->fresh()->email_status, 'a refused resend leaves the request as it was');

        $resent = $this->service->resend($approved);
        $this->assertSame('to@example.test', $resent->to_email);
        $this->assertSame(['cc@example.test'], $resent->cc_emails);
    }

    public function test_resend_is_only_for_approved_requests(): void
    {
        Http::fake();
        $request = $this->makeRequest();

        $this->expectException(AccommodationException::class);
        $this->expectExceptionMessage('Only approved requests can be sent.');

        $this->service->resend($request);
    }

    public function test_a_missing_attachment_file_fails_the_email_without_calling_graph(): void
    {
        Http::fake();
        $request = $this->makeRequest([], [UploadedFile::fake()->create('voucher.pdf', 50, 'application/pdf')]);
        Storage::disk('local')->deleteDirectory('accommodation/' . $request->id);

        $approved = $this->service->approve($request, self::APPROVER);

        $this->assertSame('approved', $approved->status);
        $this->assertSame('failed', $approved->email_status);
        $this->assertStringContainsString('voucher.pdf', $approved->email_error);
        Http::assertNothingSent();
    }

    // ── email content ─────────────────────────────────────────────────────────

    public function test_email_body_escapes_what_users_typed(): void
    {
        $request = $this->makeRequest([
            'location' => 'Bandung <script>alert(1)</script>',
            'notes'    => '<img src=x onerror=alert(1)> line one' . "\n" . 'line two',
        ]);

        $body = AccommodationMailer::body($request->fresh(['items.employee.basicData', 'requester.basicData', 'project', 'attachments']));

        $this->assertStringNotContainsString('<script>', $body);
        $this->assertStringNotContainsString('<img', $body);
        $this->assertStringContainsString('&lt;script&gt;', $body);
        $this->assertStringContainsString('Budi Santoso', $body);
        $this->assertStringContainsString('Project Alpha', $body);
    }

    public function test_email_text_has_no_dash_characters_beyond_a_hyphen(): void
    {
        $request = $this->makeRequest(['notes' => 'Late arrival']);
        $request->loadMissing(['items.employee.basicData', 'requester.basicData', 'project', 'attachments']);

        $text = AccommodationMailer::subject($request) . AccommodationMailer::body($request);

        $this->assertStringNotContainsString("\u{2014}", $text);
        $this->assertStringNotContainsString("\u{2013}", $text);
    }

    // ── who gets notified ─────────────────────────────────────────────────────

    public function test_approvers_are_the_holders_of_the_approve_slug(): void
    {
        $this->assertEquals([self::APPROVER], $this->service->approvers()->pluck('employee_id')->all());
    }

    public function test_approvers_fall_back_to_the_administrator_when_nobody_else_holds_the_slug(): void
    {
        DB::table('role_menu')->where('role_id', 2)->delete();

        $ids = $this->service->approvers()->pluck('employee_id')->all();

        $this->assertSame([99], $ids);
    }

    // ── type, request number, draft ───────────────────────────────────────────

    public function test_request_numbers_are_sequential_from_3000001(): void
    {
        $first  = $this->makeRequest(['check_in' => '2026-12-10', 'check_out' => '2026-12-11']);
        $second = $this->makeRequest(['check_in' => '2026-12-20', 'check_out' => '2026-12-21'], [], false);

        $this->assertSame(3000001, $first->request_number);
        $this->assertSame(3000002, $second->request_number);
    }

    public function test_a_deleted_draft_never_hands_its_number_to_another_request(): void
    {
        $draft = $this->makeRequest([], [], false);
        $this->service->delete($draft, self::REQUESTER);

        $next = $this->makeRequest();

        $this->assertSame(3000002, $next->request_number);
    }

    public function test_a_support_request_needs_an_open_ticket(): void
    {
        $ok = $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null]);
        $this->assertSame('support', $ok->type);
        $this->assertNull($ok->delivery_project_id);
        $this->assertSame('#TKT-0001', $ok->requestFor());

        foreach ([[null, 'ticket was not found'], [999, 'ticket was not found'], [self::CLOSED_TICKET, 'closed or cancelled']] as [$ticket, $message]) {
            try {
                $this->makeRequest(['type' => 'support', 'ticket_id' => $ticket, 'delivery_project_id' => null, 'check_in' => '2026-12-20', 'check_out' => '2026-12-21']);
                $this->fail('Expected the ticket to be refused.');
            } catch (AccommodationException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    public function test_a_project_request_ignores_a_ticket_and_the_type_is_required(): void
    {
        $request = $this->makeRequest(['ticket_id' => self::TICKET]);
        $this->assertNull($request->ticket_id, 'a project request keeps no ticket');

        $this->expectException(AccommodationException::class);
        $this->expectExceptionMessage('Choose a type');
        $this->makeRequest(['type' => '', 'check_in' => '2026-12-20', 'check_out' => '2026-12-21']);
    }

    public function test_description_is_required(): void
    {
        $this->expectException(AccommodationException::class);
        $this->expectExceptionMessage('Description is required');

        $this->makeRequest(['description' => '   ']);
    }

    public function test_a_draft_does_not_count_for_overlap_until_it_is_submitted(): void
    {
        $approvedFirst = $this->makeRequest(['check_in' => '2026-12-10', 'check_out' => '2026-12-14']);

        // Saving a draft over the same nights is allowed...
        $draft = $this->makeRequest(['check_in' => '2026-12-12', 'check_out' => '2026-12-15'], [], false);
        $this->assertSame('draft', $draft->status);

        // ...but submitting it is checked against the request that holds those nights.
        try {
            $this->service->submit($draft, self::REQUESTER);
            $this->fail('Expected the overlap to be caught on submit.');
        } catch (AccommodationException $e) {
            $this->assertStringContainsString('overlaps', $e->getMessage());
        }
        $this->assertSame('draft', $draft->fresh()->status);

        $this->service->reject($approvedFirst, self::APPROVER, 'No');
        $this->assertSame('submitted', $this->service->submit($draft, self::REQUESTER)->status);
    }

    public function test_a_draft_can_be_edited_with_attachments_added_and_removed(): void
    {
        $draft = $this->makeRequest([], [UploadedFile::fake()->create('old.pdf', 20, 'application/pdf')], false);
        $old   = $draft->attachments()->first();

        $updated = $this->service->update(
            $draft,
            self::REQUESTER,
            $this->bodyWith(['location' => 'Surabaya', 'description' => 'Go live']),
            [UploadedFile::fake()->create('new.pdf', 20, 'application/pdf')],
            [$old->id]
        );

        $this->assertSame('Surabaya', $updated->items[0]->destination);
        $this->assertSame(['new.pdf'], $updated->attachments()->pluck('original_name')->all());
        Storage::disk('local')->assertMissing($old->path);
    }

    public function test_attachment_limits_count_the_files_you_keep(): void
    {
        $draft = $this->makeRequest([], array_map(fn ($i) => UploadedFile::fake()->create("f{$i}.pdf", 10), range(1, 5)), false);

        $this->expectException(AccommodationException::class);
        $this->expectExceptionMessage('at most 5 files');

        $this->service->update($draft, self::REQUESTER, $this->body(), [UploadedFile::fake()->create('sixth.pdf', 10)], []);
    }

    public function test_only_the_owner_can_change_a_draft_and_only_while_it_is_a_draft(): void
    {
        $draft = $this->makeRequest([], [], false);

        foreach (['update', 'submit', 'delete'] as $action) {
            try {
                match ($action) {
                    'update' => $this->service->update($draft, self::APPROVER, $this->body()),
                    'submit' => $this->service->submit($draft, self::APPROVER),
                    'delete' => $this->service->delete($draft, self::APPROVER),
                };
                $this->fail("Expected {$action} by someone else to be refused.");
            } catch (AccommodationException $e) {
                $this->assertStringContainsString('person who made a draft', $e->getMessage(), $action);
            }
        }

        $submitted = $this->service->submit($draft, self::REQUESTER);
        foreach (['update', 'submit', 'delete'] as $action) {
            try {
                match ($action) {
                    'update' => $this->service->update($submitted, self::REQUESTER, $this->body()),
                    'submit' => $this->service->submit($submitted, self::REQUESTER),
                    'delete' => $this->service->delete($submitted, self::REQUESTER),
                };
                $this->fail("Expected {$action} on a submitted request to be refused.");
            } catch (AccommodationException $e) {
                $this->assertStringContainsString('Only a draft', $e->getMessage(), $action);
            }
        }
    }

    public function test_a_draft_cannot_be_approved_or_rejected(): void
    {
        $draft = $this->makeRequest([], [], false);

        $this->expectException(AccommodationException::class);
        $this->expectExceptionMessage('Only submitted requests');

        $this->service->approve($draft, self::APPROVER);
    }

    public function test_deleting_a_draft_removes_its_files(): void
    {
        $draft = $this->makeRequest([], [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], false);
        $path  = $draft->attachments()->value('path');

        $this->service->delete($draft, self::REQUESTER);

        $this->assertNull(AccommodationRequest::find($draft->id));
        Storage::disk('local')->assertMissing($path);
    }

    // ── controller: drafts and the list ───────────────────────────────────────

    public function test_store_saves_a_draft_by_default_and_tells_nobody(): void
    {
        $controller = app(AccommodationController::class);
        $this->actingAsEmployee(self::REQUESTER);

        $response = $controller->store(Request::create('/x', 'POST', $this->payload()));

        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame('draft', $response->getData()->data->status);
        $this->assertTrue($response->getData()->data->can_submit);
        $this->assertSame(0, DB::table('notifications')->count());

        $id = $response->getData()->data->id;
        $this->assertSame(200, $controller->submit($id)->getStatusCode());
        $this->assertSame(1, DB::table('notifications')->where('type', 'accommodation_submitted')->count());
    }

    public function test_a_draft_is_invisible_to_everyone_but_its_owner(): void
    {
        $draft      = $this->makeRequest([], [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], false);
        $fileId     = $draft->attachments()->value('id');
        $controller = app(AccommodationController::class);

        $this->actingAsEmployee(self::APPROVER); // can approve, still must not see it
        $this->assertSame([], collect($controller->index()->getData()->data)->pluck('id')->all());
        $this->assertSame(404, $controller->show($draft->id)->getStatusCode());
        $this->assertSame(404, $controller->attachment($draft->id, $fileId)->getStatusCode());
        $this->assertSame(422, $controller->approve($draft->id)->getStatusCode(), 'approving a draft is refused');

        $this->actingAsEmployee(self::REQUESTER);
        $this->assertSame([$draft->id], collect($controller->index()->getData()->data)->pluck('id')->all());
    }

    public function test_list_rows_carry_what_the_columns_show(): void
    {
        Http::fake(['*' => Http::response('', 202)]);
        $request    = $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null]);
        $controller = app(AccommodationController::class);

        $this->actingAsEmployee(self::APPROVER);
        $controller->approve($request->id);

        $row = $controller->index()->getData()->data[0];
        $this->assertSame('support', $row->type);
        $this->assertSame('#TKT-0001', $row->request_for);
        $this->assertSame('Kick off project', $row->description);
        $this->assertSame(3000001, $row->request_number);
        $this->assertSame('Rina Requester', $row->requester_name);
        $this->assertSame('Andi Approver', $row->approved_by_name);
        $this->assertSame('approved', $row->status);
    }

    public function test_ticket_search_needs_three_characters_and_hides_closed_tickets(): void
    {
        $controller = app(AccommodationController::class);
        $this->actingAsEmployee(self::REQUESTER);

        $search = fn (string $q) => collect($controller->tickets(Request::create('/x', 'GET', ['q' => $q]))->getData()->data)->pluck('number')->all();

        $this->assertSame([], $search('TK'), 'fewer than 3 characters returns nothing');
        $this->assertSame(['TKT-0001'], $search('TKT'), 'closed tickets are not offered');
        $this->assertSame([], $search('Printer'), 'search is by ticket number, not by ticket text');

        $this->actingAsEmployee(self::TRAVELER);
        $this->assertSame(403, $controller->tickets(Request::create('/x', 'GET', ['q' => 'TKT']))->getStatusCode());
    }

    // ── controller: who may do what ───────────────────────────────────────────

    public function test_only_a_holder_of_the_create_function_can_submit(): void
    {
        $controller = app(AccommodationController::class);
        $payload    = $this->payload();

        $this->actingAsEmployee(self::TRAVELER); // holds no role at all
        $this->assertSame(403, $controller->store(Request::create('/x', 'POST', $payload))->getStatusCode());
        $this->assertSame(403, $controller->options()->getStatusCode());

        $this->actingAsEmployee(self::REQUESTER);
        $response = $controller->store(Request::create('/x', 'POST', $payload + ['submit' => '1']));
        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame(1, AccommodationRequest::count());

        // The approver was told, the requester was not told about their own request.
        $this->assertSame(1, DB::table('notifications')->where('type', 'accommodation_submitted')->where('employee_id', self::APPROVER)->count());
        $this->assertSame(0, DB::table('notifications')->where('employee_id', self::REQUESTER)->count());
    }

    public function test_list_is_limited_to_own_requests_unless_you_can_approve(): void
    {
        $mine  = $this->makeRequest();
        $other = $this->service->create(self::APPROVER, $this->bodyWith([
            'employee_id' => self::APPROVER, 'location' => 'Medan',
            'check_in' => '2026-12-20', 'check_out' => '2026-12-22', 'to_email' => 'x@example.test',
        ]), [], true);
        $controller = app(AccommodationController::class);

        $this->actingAsEmployee(self::REQUESTER);
        $ids = collect($controller->index()->getData()->data)->pluck('id')->all();
        $this->assertSame([$mine->id], $ids);
        $this->assertSame(403, $controller->show($other->id)->getStatusCode(), 'someone else\'s request stays private');

        $this->actingAsEmployee(self::APPROVER);
        $ids = collect($controller->index()->getData()->data)->pluck('id')->sort()->values()->all();
        $this->assertSame([$mine->id, $other->id], $ids);
    }

    public function test_approve_and_reject_need_the_approve_function_and_a_reason(): void
    {
        Http::fake(['*' => Http::response('', 202)]);
        $request    = $this->makeRequest();
        $controller = app(AccommodationController::class);

        $this->actingAsEmployee(self::REQUESTER);
        $this->assertSame(403, $controller->approve($request->id)->getStatusCode());
        $this->assertSame(403, $controller->reject(Request::create('/x', 'POST', ['rejection_reason' => 'No']), $request->id)->getStatusCode());

        $this->actingAsEmployee(self::APPROVER);
        try {
            $controller->reject(Request::create('/x', 'POST', ['rejection_reason' => '']), $request->id);
            $this->fail('A reason is required.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('rejection_reason', $e->errors());
        }

        $response = $controller->approve($request->id);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('sent', $response->getData()->data->email_status);
        $this->assertSame(1, DB::table('notifications')->where('type', 'accommodation_approved')->where('employee_id', self::REQUESTER)->count());
    }

    public function test_approving_when_graph_fails_still_answers_success_and_says_the_email_failed(): void
    {
        Http::fake(['*' => Http::response(['error' => ['code' => 'ErrorInvalidRecipients', 'message' => 'bad']], 400)]);
        $request    = $this->makeRequest();
        $controller = app(AccommodationController::class);

        $this->actingAsEmployee(self::APPROVER);
        $response = $controller->approve($request->id);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('could not be sent', $response->getData()->message);
        $this->assertTrue($response->getData()->data->can_resend);
    }

    public function test_resend_is_for_the_requester_or_an_approver_only(): void
    {
        Http::fakeSequence()->push('', 500)->push('', 202);
        $request    = $this->makeRequest();
        $controller = app(AccommodationController::class);

        $this->actingAsEmployee(self::APPROVER);
        $controller->approve($request->id); // email fails

        $this->actingAsEmployee(self::TRAVELER);
        $this->assertSame(403, $controller->resend(Request::create('/x', 'POST'), $request->id)->getStatusCode());

        $this->actingAsEmployee(self::REQUESTER);
        $this->assertSame(200, $controller->resend(Request::create('/x', 'POST'), $request->id)->getStatusCode());
    }

    public function test_attachment_download_is_for_the_requester_and_approvers_only(): void
    {
        $request = $this->makeRequest([], [UploadedFile::fake()->create('voucher.pdf', 20, 'application/pdf')]);
        $fileId  = $request->attachments()->value('id');
        $controller = app(AccommodationController::class);

        $this->actingAsEmployee(self::TRAVELER);
        $this->assertSame(403, $controller->attachment($request->id, $fileId)->getStatusCode());

        $this->actingAsEmployee(self::REQUESTER);
        $this->assertSame(200, $controller->attachment($request->id, $fileId)->getStatusCode());

        $this->assertSame(404, $controller->attachment($request->id, 9999)->getStatusCode());
    }

    // ── employee rows ─────────────────────────────────────────────────────────

    public function test_a_request_holds_several_rows_for_several_employees_and_types(): void
    {
        $request = $this->service->create(self::REQUESTER, $this->bodyWith([
            'items' => [
                $this->row(['accommodation_type' => 'plane', 'leave_from' => 'Jogja', 'destination' => 'Surabaya', 'start_date' => '2026-12-10', 'finish_date' => '2026-12-10']),
                $this->row(['accommodation_type' => 'train', 'leave_from' => 'Surabaya', 'destination' => 'Jogja', 'start_date' => '2026-12-12', 'finish_date' => '2026-12-12', 'notes' => 'kereta sancaka jam 7']),
                $this->row(['employee_id' => self::APPROVER, 'accommodation_type' => 'hotel']),
            ],
        ]), [], true);

        $items = $request->items;
        $this->assertSame(['plane', 'train', 'hotel'], $items->pluck('accommodation_type')->all());
        $this->assertSame('Jogja', $items[0]->leave_from);
        $this->assertSame('kereta sancaka jam 7', $items[1]->notes);
        $this->assertNull($items[2]->leave_from, 'a hotel has no leave from');
        $this->assertSame(self::APPROVER, $items[2]->employee_id);
    }

    public function test_plane_and_train_need_leave_from_and_may_finish_on_the_start_day(): void
    {
        foreach (['plane', 'train'] as $type) {
            try {
                $this->makeRequest(['items' => [$this->row(['accommodation_type' => $type, 'leave_from' => '  '])]]);
                $this->fail("Expected {$type} without leave from to be refused.");
            } catch (AccommodationException $e) {
                $this->assertStringContainsString('Row 1: leave from is required for plane and train', $e->getMessage());
            }
        }

        $ok = $this->makeRequest(['items' => [$this->row(['accommodation_type' => 'plane', 'leave_from' => 'Jogja', 'start_date' => '2026-12-10', 'finish_date' => '2026-12-10'])]]);
        $this->assertSame('plane', $ok->items[0]->accommodation_type);
    }

    public function test_a_plane_finish_date_cannot_be_before_the_start_date(): void
    {
        $this->expectException(AccommodationException::class);
        $this->expectExceptionMessage('Row 1: finish date cannot be before start date.');

        $this->makeRequest(['items' => [$this->row(['accommodation_type' => 'plane', 'leave_from' => 'Jogja', 'start_date' => '2026-12-10', 'finish_date' => '2026-12-09'])]]);
    }

    public function test_a_row_needs_a_destination_a_known_type_and_an_active_employee(): void
    {
        foreach ([
            [['destination' => ' '], 'Row 1: destination is required.'],
            [['accommodation_type' => 'boat'], 'Row 1: choose plane, train or hotel.'],
            [['employee_id' => 9999], 'Row 1: the selected employee was not found or is not active.'],
        ] as [$override, $message]) {
            try {
                $this->makeRequest(['items' => [$this->row($override)]]);
                $this->fail("Expected: {$message}");
            } catch (AccommodationException $e) {
                $this->assertSame($message, $e->getMessage());
            }
        }
    }

    public function test_the_error_names_the_row_that_is_wrong(): void
    {
        $this->expectException(AccommodationException::class);
        $this->expectExceptionMessage('Row 2: destination is required.');

        $this->makeRequest(['items' => [$this->row(), $this->row(['destination' => ''])]]);
    }

    public function test_at_least_one_row_and_at_most_thirty(): void
    {
        try {
            $this->makeRequest(['items' => []]);
            $this->fail('A request needs a row.');
        } catch (AccommodationException $e) {
            $this->assertSame('Add at least one employee row.', $e->getMessage());
        }

        $this->expectException(AccommodationException::class);
        $this->expectExceptionMessage('at most 30 rows');

        $this->makeRequest(['items' => array_fill(0, 31, $this->row())]);
    }

    public function test_only_hotel_rows_are_checked_for_overlap(): void
    {
        $this->makeRequest(['items' => [$this->row(['accommodation_type' => 'plane', 'leave_from' => 'Jogja', 'start_date' => '2026-12-10', 'finish_date' => '2026-12-10'])]]);

        // Same employee, same day, another plane, and a hotel that day: none of it clashes with a plane.
        $second = $this->makeRequest(['items' => [
            $this->row(['accommodation_type' => 'plane', 'leave_from' => 'Jogja', 'start_date' => '2026-12-10', 'finish_date' => '2026-12-10']),
            $this->row(['start_date' => '2026-12-10', 'finish_date' => '2026-12-12']),
        ]]);

        $this->assertSame(2, $second->items->count());
    }

    public function test_two_hotel_rows_of_one_employee_cannot_overlap_inside_one_request(): void
    {
        $this->expectException(AccommodationException::class);
        $this->expectExceptionMessage('Two hotel rows of the same employee overlap');

        $this->makeRequest(['items' => [
            $this->row(['start_date' => '2026-12-10', 'finish_date' => '2026-12-13']),
            $this->row(['start_date' => '2026-12-12', 'finish_date' => '2026-12-15']),
        ]]);
    }

    public function test_hotel_rows_of_different_employees_may_share_nights(): void
    {
        $request = $this->makeRequest(['items' => [
            $this->row(),
            $this->row(['employee_id' => self::APPROVER]),
        ]]);

        $this->assertSame(2, $request->items->count());
    }

    public function test_a_hotel_row_in_another_request_blocks_the_same_employee_only(): void
    {
        $this->makeRequest(['items' => [$this->row(['start_date' => '2026-12-10', 'finish_date' => '2026-12-14'])]]);

        // A different employee on the same nights is fine.
        $this->makeRequest(['items' => [$this->row(['employee_id' => self::APPROVER, 'start_date' => '2026-12-10', 'finish_date' => '2026-12-14'])]]);

        $this->expectException(AccommodationException::class);
        $this->expectExceptionMessage('overlaps');

        $this->makeRequest(['items' => [
            $this->row(['employee_id' => self::APPROVER, 'accommodation_type' => 'plane', 'leave_from' => 'X', 'start_date' => '2026-12-20', 'finish_date' => '2026-12-20']),
            $this->row(['start_date' => '2026-12-13', 'finish_date' => '2026-12-16']),
        ]]);
    }

    public function test_editing_a_draft_replaces_its_rows(): void
    {
        $draft = $this->makeRequest(['items' => [$this->row(), $this->row(['destination' => 'Medan'])]], [], false);
        $this->assertSame(2, $draft->items()->count());

        $updated = $this->service->update($draft, self::REQUESTER, $this->bodyWith(['items' => [$this->row(['destination' => 'Solo'])]]));

        $this->assertSame(['Solo'], $updated->items->pluck('destination')->all());
        $this->assertSame(1, DB::table('accommodation_items')->where('accommodation_request_id', $draft->id)->count());
    }

    public function test_submitting_a_draft_checks_its_rows_again(): void
    {
        $draft = $this->makeRequest([], [], false);
        $this->makeRequest(['employee_id' => self::TRAVELER, 'check_in' => '2026-12-11', 'check_out' => '2026-12-13']);

        $this->expectException(AccommodationException::class);
        $this->expectExceptionMessage('overlaps');

        $this->service->submit($draft, self::REQUESTER);
    }

    public function test_bcc_is_cleaned_and_kept_apart_from_to_and_cc(): void
    {
        $request = $this->makeRequest([
            'cc_emails'  => ['cc@example.test'],
            'bcc_emails' => ['B1@Example.test', 'b1@example.test', 'cc@example.test', 'to@example.test'],
        ]);

        $this->assertSame(['b1@example.test'], $request->bcc_emails);

        $this->expectException(AccommodationException::class);
        $this->expectExceptionMessage('not a valid BCC email address');
        $this->makeRequest(['bcc_emails' => ['nope'], 'check_in' => '2026-12-20', 'check_out' => '2026-12-21']);
    }

    public function test_resend_can_correct_bcc_too(): void
    {
        Http::fakeSequence()->push('', 500)->push('', 202);
        $request = $this->makeRequest(['bcc_emails' => ['old@example.test']]);
        $this->service->approve($request, self::APPROVER);

        $resent = $this->service->resend($request->fresh(), null, null, ['new@example.test']);

        $this->assertSame(['new@example.test'], $resent->bcc_emails);
        $this->assertSame('sent', $resent->email_status);
    }

    public function test_the_email_lists_every_row(): void
    {
        $request = $this->makeRequest(['items' => [
            $this->row(['accommodation_type' => 'train', 'leave_from' => 'Jogja', 'destination' => 'Surabaya', 'start_date' => '2026-12-10', 'finish_date' => '2026-12-10', 'notes' => 'kereta sancaka jam 7']),
            $this->row(['employee_id' => self::APPROVER]),
        ]]);

        $body = AccommodationMailer::body($request);

        foreach (['Budi Santoso', 'Andi Approver', 'Train', 'Hotel', 'Jogja', 'Surabaya', 'Bandung', 'kereta sancaka jam 7', 'Leave from', 'Finish date'] as $needle) {
            $this->assertStringContainsString($needle, $body);
        }
    }

    public function test_list_and_page_data_carry_the_rows_and_names(): void
    {
        $request = $this->makeRequest(['items' => [
            $this->row(['accommodation_type' => 'plane', 'leave_from' => 'Jogja', 'start_date' => '2026-12-10', 'finish_date' => '2026-12-10']),
            $this->row(['employee_id' => self::APPROVER]),
        ]]);

        $this->actingAsEmployee(self::REQUESTER);
        $data = app(AccommodationController::class)->show($request->id)->getData(true)['data'];

        $this->assertSame(['Budi Santoso', 'Andi Approver'], $data['employee_names']);
        $this->assertSame(['plane', 'hotel'], array_column($data['items'], 'accommodation_type'));
        $this->assertNull($data['items'][0]['nights']);
        $this->assertSame(2, $data['items'][1]['nights']);
    }

    public function test_the_controller_requires_rows_and_checks_each_field(): void
    {
        $this->actingAsEmployee(self::REQUESTER);
        $controller = app(AccommodationController::class);

        foreach ([
            ['items' => []],
            ['items' => [['employee_id' => self::TRAVELER, 'accommodation_type' => 'boat', 'start_date' => '2026-12-10', 'finish_date' => '2026-12-12', 'destination' => 'X']]],
            ['items' => [['employee_id' => self::TRAVELER, 'accommodation_type' => 'hotel', 'start_date' => '10/12/2026', 'finish_date' => '2026-12-12', 'destination' => 'X']]],
            ['items' => [['employee_id' => self::TRAVELER, 'accommodation_type' => 'hotel', 'start_date' => '2026-12-10', 'finish_date' => '2026-12-12']]],
        ] as $bad) {
            try {
                $controller->store(Request::create('/x', 'POST', array_merge($this->payload(), $bad)));
                $this->fail('Expected a validation error.');
            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }

        $response = $controller->store(Request::create('/x', 'POST', $this->payload()));
        $this->assertSame(201, $response->getStatusCode());
        $this->assertCount(1, $response->getData(true)['data']['items']);
    }

    // ── conversation ──────────────────────────────────────────────────────────

    private function messagesOf(int $requestId, int $as): array
    {
        $this->actingAsEmployee($as);

        return app(AccommodationController::class)->messages($requestId)->getData(true)['data'];
    }

    public function test_the_conversation_records_what_happened_as_events(): void
    {
        Http::fake(['*' => Http::response('', 202)]);
        $request = $this->makeRequest(); // submitted right away
        $this->actingAsEmployee(self::APPROVER);
        app(AccommodationController::class)->approve($request->id);

        $items = $this->messagesOf($request->id, self::REQUESTER);

        $this->assertSame(['event', 'event', 'event'], array_column($items, 'kind'));
        $this->assertStringContainsString('submitted the request', $items[0]['body']);
        $this->assertSame('Rina Requester', $items[0]['sender_name']);
        $this->assertStringContainsString('approved the request', $items[1]['body']);
        $this->assertSame('Andi Approver', $items[1]['sender_name']);
        $this->assertStringContainsString('Email sent to to@example.test', $items[2]['body']);
        $this->assertNull($items[2]['sender_name'], 'a system event has no person');
    }

    public function test_a_rejection_and_a_failed_email_are_in_the_conversation(): void
    {
        $rejected = $this->makeRequest();
        $this->actingAsEmployee(self::APPROVER);
        app(AccommodationController::class)->reject(Request::create('/x', 'POST', ['rejection_reason' => 'Dates clash']), $rejected->id);
        $this->assertStringContainsString('rejected the request. Reason: Dates clash', last($this->messagesOf($rejected->id, self::APPROVER))['body']);

        Http::fake(['*' => Http::response('', 500)]);
        $failed = $this->makeRequest(['check_in' => '2026-12-20', 'check_out' => '2026-12-22']);
        $this->actingAsEmployee(self::APPROVER);
        app(AccommodationController::class)->approve($failed->id);
        $this->assertStringContainsString('could not be sent', last($this->messagesOf($failed->id, self::APPROVER))['body']);
    }

    public function test_requester_and_approver_can_talk_and_each_sees_who_wrote(): void
    {
        $request    = $this->makeRequest();
        $controller = app(AccommodationController::class);

        $this->actingAsEmployee(self::REQUESTER);
        $this->assertSame(200, $controller->postMessage(Request::create('/x', 'POST', ['body' => '  Can the room be near the office?  ']), $request->id)->getStatusCode());

        $this->actingAsEmployee(self::APPROVER);
        $reply = $controller->postMessage(Request::create('/x', 'POST', ['body' => 'Yes, I will note it.']), $request->id)->getData(true)['data'];

        $texts = array_values(array_filter($reply, fn ($m) => $m['kind'] === 'message'));
        $this->assertSame(['Can the room be near the office?', 'Yes, I will note it.'], array_column($texts, 'body'), 'body is trimmed');
        $this->assertFalse($texts[0]['is_mine']);
        $this->assertTrue($texts[1]['is_mine']);

        $asRequester = array_values(array_filter($this->messagesOf($request->id, self::REQUESTER), fn ($m) => $m['kind'] === 'message'));
        $this->assertTrue($asRequester[0]['is_mine']);
        $this->assertSame('Andi Approver', $asRequester[1]['sender_name']);
    }

    public function test_a_message_notifies_the_other_side_only(): void
    {
        $request    = $this->makeRequest();
        $controller = app(AccommodationController::class);

        $this->actingAsEmployee(self::REQUESTER);
        $controller->postMessage(Request::create('/x', 'POST', ['body' => 'Hello approvers']), $request->id);
        $this->assertSame(1, DB::table('notifications')->where('type', 'accommodation_message')->where('employee_id', self::APPROVER)->count());
        $this->assertSame(0, DB::table('notifications')->where('type', 'accommodation_message')->where('employee_id', self::REQUESTER)->count());

        $this->actingAsEmployee(self::APPROVER);
        $controller->postMessage(Request::create('/x', 'POST', ['body' => 'Hello requester']), $request->id);
        $this->assertSame(1, DB::table('notifications')->where('type', 'accommodation_message')->where('employee_id', self::REQUESTER)->count());
        $this->assertSame(1, DB::table('notifications')->where('type', 'accommodation_message')->where('employee_id', self::APPROVER)->count());
    }

    public function test_nobody_else_can_read_or_write_the_conversation(): void
    {
        $request    = $this->makeRequest();
        $controller = app(AccommodationController::class);

        $this->actingAsEmployee(self::TRAVELER);
        $this->assertSame(403, $controller->messages($request->id)->getStatusCode());
        $this->assertSame(403, $controller->postMessage(Request::create('/x', 'POST', ['body' => 'Hi']), $request->id)->getStatusCode());
        $this->assertSame(0, DB::table('accommodation_messages')->where('kind', 'message')->count());
    }

    public function test_a_draft_has_no_conversation_even_for_its_maker_and_hidden_from_approvers(): void
    {
        $draft      = $this->makeRequest([], [], false);
        $controller = app(AccommodationController::class);

        $this->actingAsEmployee(self::REQUESTER);
        $response = $controller->postMessage(Request::create('/x', 'POST', ['body' => 'Hi']), $draft->id);
        $this->assertSame(422, $response->getStatusCode());
        $this->assertStringContainsString('Submit the request first', $response->getData()->message);

        $this->actingAsEmployee(self::APPROVER);
        $this->assertSame(404, $controller->messages($draft->id)->getStatusCode());
        $this->assertSame(404, $controller->postMessage(Request::create('/x', 'POST', ['body' => 'Hi']), $draft->id)->getStatusCode());
    }

    public function test_message_rules_empty_blank_and_too_long(): void
    {
        $request    = $this->makeRequest();
        $controller = app(AccommodationController::class);
        $this->actingAsEmployee(self::REQUESTER);

        foreach (['', '   '] as $body) {
            try {
                $controller->postMessage(Request::create('/x', 'POST', ['body' => $body]), $request->id);
                $this->fail('An empty message must be refused.');
            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->assertArrayHasKey('body', $e->errors());
            }
        }

        try {
            $controller->postMessage(Request::create('/x', 'POST', ['body' => str_repeat('a', AccommodationService::MAX_MESSAGE + 1)]), $request->id);
            $this->fail('A message above the limit must be refused.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('body', $e->errors());
        }

        $this->assertSame(200, $controller->postMessage(Request::create('/x', 'POST', ['body' => str_repeat('a', AccommodationService::MAX_MESSAGE)]), $request->id)->getStatusCode());
    }

    public function test_the_conversation_stays_open_after_the_decision(): void
    {
        Http::fake(['*' => Http::response('', 202)]);
        $request    = $this->makeRequest();
        $controller = app(AccommodationController::class);

        $this->actingAsEmployee(self::APPROVER);
        $controller->approve($request->id);

        $this->actingAsEmployee(self::REQUESTER);
        $this->assertSame(200, $controller->postMessage(Request::create('/x', 'POST', ['body' => 'Thanks, did the hotel confirm?']), $request->id)->getStatusCode());
    }

    public function test_deleting_a_draft_leaves_no_messages_behind(): void
    {
        $draft = $this->makeRequest([], [], false);
        DB::table('accommodation_messages')->insert([
            'accommodation_request_id' => $draft->id, 'sender_id' => self::REQUESTER, 'kind' => 'event', 'body' => 'x',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->service->delete($draft, self::REQUESTER);

        $this->assertSame(0, DB::table('accommodation_messages')->count());
    }

    public function test_the_request_page_opens_for_the_maker_and_approvers_only(): void
    {
        $request    = $this->makeRequest();
        $draft      = $this->makeRequest(['check_in' => '2026-12-20', 'check_out' => '2026-12-22'], [], false);
        $controller = app(AccommodationController::class);

        $this->actingAsEmployee(self::REQUESTER);
        $view = $controller->detail($request->id);
        $this->assertSame('accommodation.show', $view->name());
        $this->assertSame($request->id, $view->getData()['id']);
        $this->assertSame('accommodation.show', $controller->detail($draft->id)->name(), 'the maker opens their own draft');

        $this->actingAsEmployee(self::APPROVER);
        $this->assertSame('accommodation.show', $controller->detail($request->id)->name());
        $this->assertStatus(404, fn () => $controller->detail($draft->id));

        $this->actingAsEmployee(self::TRAVELER);
        $this->assertStatus(403, fn () => $controller->detail($request->id));
        $this->assertStatus(404, fn () => $controller->detail(99999));
    }

    private function assertStatus(int $status, callable $call): void
    {
        try {
            $call();
            $this->fail("Expected HTTP {$status}.");
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }

    public function test_notifications_link_to_the_request_page(): void
    {
        $request = $this->makeRequest();
        $this->actingAsEmployee(self::REQUESTER);
        app(AccommodationController::class)->postMessage(Request::create('/x', 'POST', ['body' => 'Hi']), $request->id);

        $this->assertSame(
            ['/accommodation/' . $request->id],
            DB::table('notifications')->whereIn('type', ['accommodation_submitted', 'accommodation_message'])->pluck('link')->unique()->values()->all()
        );
    }

    // ── helpers ───────────────────────────────────────────────────────────────

    /**
     * @param  array<string,mixed>  $overrides
     * @param  UploadedFile[]       $files
     */
    private function makeRequest(array $overrides = [], array $files = [], bool $submit = true): AccommodationRequest
    {
        return $this->service->create(self::REQUESTER, $this->bodyWith($overrides), $files, $submit);
    }

    /** One hotel row for Budi, 10 to 12 Dec in Bandung. */
    private function row(array $overrides = []): array
    {
        return array_merge([
            'employee_id'        => self::TRAVELER,
            'accommodation_type' => 'hotel',
            'start_date'         => '2026-12-10',
            'finish_date'        => '2026-12-12',
            'leave_from'         => null,
            'destination'        => 'Bandung',
            'notes'              => null,
        ], $overrides);
    }

    /** @return array<string,mixed> */
    private function body(): array
    {
        return [
            'type'                => 'project',
            'ticket_id'           => null,
            'delivery_project_id' => self::PROJECT,
            'description'         => 'Kick off project',
            'notes'               => null,
            'to_email'            => 'To@Example.test',
            'cc_emails'           => [],
            'bcc_emails'          => [],
            'items'               => [$this->row()],
        ];
    }

    /**
     * body() with overrides. For brevity a few single-row keys are accepted and applied to the
     * first row: employee_id, location (destination), check_in (start), check_out (finish).
     *
     * @param  array<string,mixed>  $overrides
     * @return array<string,mixed>
     */
    private function bodyWith(array $overrides = []): array
    {
        $body = $this->body();
        $map  = ['employee_id' => 'employee_id', 'location' => 'destination', 'check_in' => 'start_date', 'check_out' => 'finish_date'];
        foreach ($map as $old => $new) {
            if (array_key_exists($old, $overrides)) {
                $body['items'][0][$new] = $overrides[$old];
                unset($overrides[$old]);
            }
        }

        return array_merge($body, $overrides);
    }

    /** @return array<string,mixed> request body as the form sends it */
    private function payload(): array
    {
        return [
            'type' => 'project', 'delivery_project_id' => self::PROJECT,
            'description' => 'Kick off project', 'to_email' => 'to@example.test',
            'items' => [[
                'employee_id' => self::TRAVELER, 'accommodation_type' => 'hotel',
                'start_date' => '2026-12-10', 'finish_date' => '2026-12-12', 'destination' => 'Bandung',
            ]],
        ];
    }

    private function actingAsEmployee(int $id): void
    {
        $roles = DB::table('employee_role_assignment')->where('employee_id', $id)->pluck('role_id')->map(fn ($v) => (int) $v)->all();
        session(['user' => ['id' => $id, 'name' => "EMP{$id}", 'type' => 'employee', 'role' => ['id' => $roles[0] ?? 0], 'role_ids' => $roles]]);
    }

    private function seedData(): void
    {
        $now = now();
        foreach ([self::REQUESTER => 'Rina Requester', self::APPROVER => 'Andi Approver', self::TRAVELER => 'Budi Santoso', 99 => 'Ec Admin'] as $id => $name) {
            [$first, $last] = explode(' ', $name, 2);
            DB::table('employee')->insert(['employee_id' => $id, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('employee_basic_data')->insert([
                'employee_id' => $id, 'first_name' => $first, 'last_name' => $last, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // Role 1 = EC Administrator, role 2 = a role that was given the approve function.
        DB::table('employee_role')->insert([
            ['id' => 1, 'name' => 'EC Administrator', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 2, 'name' => 'HR GA', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 3, 'name' => 'Employee', 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('employee_role_assignment')->insert([
            ['employee_id' => 99, 'role_id' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['employee_id' => self::APPROVER, 'role_id' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['employee_id' => self::REQUESTER, 'role_id' => 3, 'created_at' => $now, 'updated_at' => $now],
        ]);

        // Menu Access: role 2 (HR GA) approves, role 3 (Employee) creates, both open the page.
        foreach ([1 => AccommodationService::APPROVE_SLUG, 2 => 'accommodation.create', 3 => 'accommodation'] as $id => $slug) {
            DB::table('menu')->insert(['id' => $id, 'name' => $slug, 'slug' => $slug, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach ([[1, 1], [2, 1], [3, 2], [2, 3], [3, 3]] as [$role, $menu]) {
            DB::table('role_menu')->insert(['role_id' => $role, 'menu_id' => $menu, 'can_view' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
        // Administrator holds every function too.
        foreach ([2, 3] as $menu) {
            DB::table('role_menu')->insert(['role_id' => 1, 'menu_id' => $menu, 'can_view' => true, 'created_at' => $now, 'updated_at' => $now]);
        }

        DB::table('ticket')->insert([
            ['ticket_id' => self::TICKET, 'ticket_number' => 'TKT-0001', 'description' => 'Printer is down', 'status' => 'open', 'created_at' => $now, 'updated_at' => $now],
            ['ticket_id' => self::CLOSED_TICKET, 'ticket_number' => 'TKT-0002', 'description' => 'Old issue', 'status' => 'closed', 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('delivery_projects')->insert([
            ['id' => self::PROJECT, 'name' => 'Project Alpha', 'is_closed' => false, 'category' => 'Active', 'created_at' => $now, 'updated_at' => $now],
            ['id' => self::CLOSED_PROJECT, 'name' => 'Project Old', 'is_closed' => true, 'category' => 'Closed', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    private function createTables(): void
    {
        foreach (['accommodation_messages', 'accommodation_items', 'accommodation_attachments', 'accommodation_requests', 'ticket', 'delivery_projects', 'notifications', 'role_menu', 'menu',
                  'employee_role_assignment', 'employee_basic_data', 'employee_role', 'employee'] as $t) {
            Schema::dropIfExists($t);
        }

        Schema::create('employee', function ($t) {
            $t->unsignedBigInteger('employee_id')->primary();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('employee_basic_data', function ($t) {
            $t->id('basic_data_id');
            $t->unsignedBigInteger('employee_id');
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
            $t->timestamps();
        });
        Schema::create('employee_role', function ($t) {
            $t->id();
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('employee_role_assignment', function ($t) {
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('role_id');
            $t->timestamps();
        });
        Schema::create('menu', function ($t) {
            $t->id();
            $t->unsignedBigInteger('parent_id')->nullable();
            $t->string('name');
            $t->string('slug');
            $t->integer('order_seq')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('role_menu', function ($t) {
            $t->id();
            $t->unsignedBigInteger('role_id');
            $t->unsignedBigInteger('menu_id');
            foreach (['can_view', 'can_create', 'can_edit', 'can_delete'] as $c) {
                $t->boolean($c)->default(false);
            }
            $t->timestamps();
        });
        Schema::create('notifications', function ($t) {
            $t->id();
            $t->unsignedBigInteger('employee_id');
            $t->string('type');
            $t->unsignedBigInteger('from_employee_id')->nullable();
            $t->string('from_name')->nullable();
            $t->text('preview')->nullable();
            $t->string('link')->nullable();
            $t->unsignedBigInteger('ticket_id')->nullable();
            $t->boolean('is_read')->default(false);
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
        Schema::create('delivery_projects', function ($t) {
            $t->id();
            $t->string('name');
            $t->boolean('is_closed')->default(false);
            $t->string('category')->nullable();
            $t->timestamps();
        });
        Schema::create('ticket', function ($t) {
            $t->id('ticket_id');
            $t->string('ticket_number')->nullable();
            $t->string('description')->nullable();
            $t->string('status')->default('open');
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('accommodation_requests', function ($t) {
            $t->id();
            $t->unsignedBigInteger('request_number')->unique();
            $t->unsignedBigInteger('requester_id');
            $t->string('type');
            $t->unsignedBigInteger('ticket_id')->nullable();
            $t->unsignedBigInteger('delivery_project_id')->nullable();
            $t->string('description', 200);
            $t->text('notes')->nullable();
            $t->string('to_email');
            $t->json('cc_emails')->nullable();
            $t->json('bcc_emails')->nullable();
            $t->string('status')->default('draft');
            $t->text('rejection_reason')->nullable();
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->string('email_status')->default('pending');
            $t->text('email_error')->nullable();
            $t->timestamp('email_sent_at')->nullable();
            $t->unsignedSmallInteger('email_attempts')->default(0);
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('accommodation_items', function ($t) {
            $t->id();
            $t->unsignedBigInteger('accommodation_request_id');
            $t->unsignedBigInteger('employee_id');
            $t->string('accommodation_type');
            $t->date('start_date');
            $t->date('finish_date');
            $t->string('leave_from', 200)->nullable();
            $t->string('destination', 200);
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('accommodation_messages', function ($t) {
            $t->id();
            $t->unsignedBigInteger('accommodation_request_id');
            $t->unsignedBigInteger('sender_id')->nullable();
            $t->string('kind')->default('message');
            $t->text('body');
            $t->timestamps();
        });
        Schema::create('accommodation_attachments', function ($t) {
            $t->id();
            $t->unsignedBigInteger('accommodation_request_id');
            $t->string('original_name');
            $t->string('path');
            $t->string('mime')->nullable();
            $t->unsignedBigInteger('size');
            $t->timestamps();
        });
    }
}
