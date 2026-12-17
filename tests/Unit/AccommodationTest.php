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
    private const OUTSIDER  = 13; // neither the maker, nor on a row, nor addressed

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
        // Emails go out at once here; in the app they go out after the response (one test below checks that).
        config(['services.accommodation.send_after_response' => false]);
        // Submitting emails the request at once, so every test starts with a Graph that accepts mail.
        Http::fake(['*' => Http::response('', 202)]);

        $this->service = app(AccommodationService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── create: dates ─────────────────────────────────────────────────────────

    public function test_create_stores_a_submitted_request_and_emails_it(): void
    {
        $request = $this->makeRequest(['cc_emails' => ['B@Example.test', 'b@example.test', 'to@example.test']]);

        $this->assertSame('submitted', $request->status);
        $this->assertSame('sent', $request->email_status);
        $this->assertSame(['to@example.test'], $request->to_emails);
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
        $this->service->cancel($first, self::REQUESTER, 'Wrong hotel');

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

    // ── submitting sends the email ────────────────────────────────────────────

    public function test_submitting_emails_the_recipients_with_a_decision_link(): void
    {
        $request = $this->makeRequest(
            ['cc_emails' => ['cc@example.test'], 'bcc_emails' => ['Hidden@Example.test', 'cc@example.test']],
            [UploadedFile::fake()->create('voucher.pdf', 50, 'application/pdf')]
        );

        $this->assertSame('submitted', $request->status);
        $this->assertSame('sent', $request->email_status);
        $this->assertNull($request->email_error);
        $this->assertNotNull($request->email_sent_at);
        $this->assertSame(1, $request->email_attempts);
        $this->assertEquals(now()->addDays(AccommodationService::DECISION_DAYS), $request->decision_expires_at);

        // One email for the person in To (with the buttons) and one copy for CC and BCC (without them).
        Http::assertSentCount(2);
        Http::assertSent(function (HttpRequest $http) {
            $message = $http['message'];
            $body    = $message['body']['content'];

            return str_ends_with($http->url(), '/users/sender@example.test/sendMail')
                && $http->hasHeader('Authorization', 'Bearer fake-token')
                && count($message['toRecipients']) === 1
                && $message['toRecipients'][0]['emailAddress']['address'] === 'to@example.test'
                && !isset($message['ccRecipients'])
                && !isset($message['bccRecipients'])
                && str_contains($body, 'Budi Santoso')
                && str_contains($body, '>Approve</a>')
                && str_contains($body, '>Reject</a>')
                && str_contains($body, '?choice=approve')
                && $message['attachments'][0]['name'] === 'voucher.pdf'
                && $message['attachments'][0]['@odata.type'] === '#microsoft.graph.fileAttachment'
                && $message['subject'] === '[Accommodation Request] RA-' . $this->firstNumber() . ' Kick off project';
        });
        Http::assertSent(function (HttpRequest $http) {
            $message = $http['message'];
            $body    = $message['body']['content'];

            return $message['toRecipients'][0]['emailAddress']['address'] === 'cc@example.test'
                && $message['bccRecipients'][0]['emailAddress']['address'] === 'hidden@example.test'
                && count($message['bccRecipients']) === 1
                && !str_contains($body, '/accommodation/reply/')
                && !str_contains($body, '>Approve</a>')
                && str_contains($body, 'This is a copy for your information')
                && str_contains($body, 'to@example.test will reply')
                && $message['attachments'][0]['name'] === 'voucher.pdf';
        });

        // Only the hash is kept; the real token lives in the email alone.
        $token = $this->tokenFromMail('to@example.test');
        $link  = DB::table('accommodation_reply_links')->where('accommodation_request_id', $request->id)->first();
        $this->assertSame(1, DB::table('accommodation_reply_links')->count(), 'one link for the one To address');
        $this->assertSame('to@example.test', $link->email);
        $this->assertSame(hash('sha256', $token), $link->token_hash);
        $this->assertNotSame($token, $link->token_hash);
    }

    public function test_saving_a_draft_sends_nothing_and_submitting_it_sends_the_email(): void
    {
        $draft = $this->makeRequest([], [], false);
        Http::assertNothingSent();
        $this->assertSame(0, DB::table('accommodation_reply_links')->count());

        $submitted = $this->service->submit($draft, self::REQUESTER);

        $this->assertSame('submitted', $submitted->status);
        $this->assertSame('sent', $submitted->email_status);
        Http::assertSentCount(1);
    }

    public function test_graph_failure_keeps_the_submission_and_marks_the_email_failed(): void
    {
        $this->freshHttp();
        Http::fake(['*' => Http::response(
            ['error' => ['code' => 'ErrorInvalidRecipients', 'message' => 'Recipient is not valid']],
            400
        )]);

        $request = $this->makeRequest();

        $this->assertSame('submitted', $request->status);
        $this->assertSame('failed', $request->email_status);
        $this->assertStringContainsString('ErrorInvalidRecipients', $request->email_error);
        $this->assertNull($request->email_sent_at);
        $this->assertSame(1, $request->email_attempts);
    }

    public function test_a_missing_attachment_file_fails_the_email_without_calling_graph(): void
    {
        $this->freshHttp();
        Http::fake();
        $draft = $this->makeRequest([], [UploadedFile::fake()->create('voucher.pdf', 50, 'application/pdf')], false);
        Storage::disk('local')->deleteDirectory('accommodation/' . $draft->id);

        $submitted = $this->service->submit($draft, self::REQUESTER);

        $this->assertSame('submitted', $submitted->status);
        $this->assertSame('failed', $submitted->email_status);
        $this->assertStringContainsString('voucher.pdf', $submitted->email_error);
        Http::assertNothingSent();
    }

    // ── the recipient decides from the link ───────────────────────────────────

    public function test_an_approve_link_decides_once_and_the_first_reply_is_final(): void
    {
        $request = $this->makeRequest();
        $token   = $this->tokenFromMail();

        $approved = $this->service->decideByLink($token, 'approve');

        $this->assertSame('approved', $approved->status);
        $this->assertSame('to@example.test', $approved->decided_by_name, 'known from the link, nothing typed');
        $this->assertSame('link', $approved->decided_via);
        $this->assertNull($approved->decided_by);
        $this->assertNotNull($approved->decided_at);
        $this->assertNull($approved->rejection_reason);

        $this->assertStringContainsString('to@example.test approved the request', DB::table('accommodation_messages')->where('kind', 'event')->where('body', 'like', '%approved the request%')->value('body'));
        $note = DB::table('notifications')->where('type', 'accommodation_approved')->where('employee_id', self::REQUESTER)->first();
        $this->assertNotNull($note, 'the requester is told');
        $this->assertStringContainsString('approved by to@example.test', $note->preview);

        foreach (['approve', 'reject'] as $second) {
            try {
                $this->service->decideByLink($token, $second, 'Late');
                $this->fail('Expected a second reply to be refused.');
            } catch (AccommodationException $e) {
                $this->assertSame('This request was already approved.', $e->getMessage());
            }
        }
        $this->assertSame('to@example.test', $request->fresh()->decided_by_name);
    }

    public function test_a_reject_link_needs_a_reason_and_frees_the_hotel_nights(): void
    {
        $this->makeRequest(['check_in' => '2026-12-10', 'check_out' => '2026-12-14']);
        $token = $this->tokenFromMail();

        try {
            $this->service->decideByLink($token, 'reject', '   ');
            $this->fail('A reason is required.');
        } catch (AccommodationException $e) {
            $this->assertStringContainsString('reason', $e->getMessage());
        }

        $rejected = $this->service->decideByLink($token, 'reject', 'Fully booked that week');

        $this->assertSame('rejected', $rejected->status);
        $this->assertSame('Fully booked that week', $rejected->rejection_reason);
        $this->assertSame('link', $rejected->decided_via);
        $this->assertSame(1, DB::table('notifications')->where('type', 'accommodation_rejected')->where('employee_id', self::REQUESTER)->count());

        // The nights are free again.
        $this->assertSame('submitted', $this->makeRequest(['check_in' => '2026-12-10', 'check_out' => '2026-12-14'])->status);
    }

    public function test_a_reply_needs_a_valid_choice(): void
    {
        $this->makeRequest();
        $token = $this->tokenFromMail();

        foreach (['maybe', '', 'Approve'] as $choice) {
            try {
                $this->service->decideByLink($token, $choice);
                $this->fail("Expected [{$choice}] to be refused.");
            } catch (AccommodationException $e) {
                $this->assertSame('Choose Approve or Reject.', $e->getMessage());
            }
        }
        $this->assertSame('submitted', AccommodationRequest::first()->status);
    }

    public function test_every_to_address_has_its_own_link_and_the_first_reply_wins(): void
    {
        $request = $this->makeRequest(['to_emails' => ['one@example.test', 'two@example.test']]);

        $this->assertSame(2, DB::table('accommodation_reply_links')->count());
        $one = $this->tokenFromMail('one@example.test');
        $two = $this->tokenFromMail('two@example.test');
        $this->assertNotSame($one, $two);

        $decided = $this->service->decideByLink($two, 'reject', 'Not this week');
        $this->assertSame('two@example.test', $decided->decided_by_name, 'who clicked is who the link was sent to');

        try {
            $this->service->decideByLink($one, 'approve');
            $this->fail('The other link must show the final result.');
        } catch (AccommodationException $e) {
            $this->assertSame('This request was already rejected.', $e->getMessage());
        }
        $this->assertSame('two@example.test', $request->fresh()->decided_by_name);
    }

    public function test_an_expired_link_cannot_decide_until_the_email_is_sent_again(): void
    {
        $request = $this->makeRequest();
        $token   = $this->tokenFromMail();

        Carbon::setTestNow(now()->addDays(AccommodationService::DECISION_DAYS)->addMinute());
        try {
            $this->service->decideByLink($token, 'approve');
            $this->fail('Expected the expired link to be refused.');
        } catch (AccommodationException $e) {
            $this->assertStringContainsString('expired', $e->getMessage());
        }
        $this->assertSame('submitted', $request->fresh()->status);
        $this->assertTrue($this->service->linkExpired($request->fresh()));

        Cache::put('password_setup.ms_graph_token', 'fake-token', 600); // the cached token aged with the clock
        // Sending again makes a fresh link; the old one stays dead.
        $resent = $this->service->resend($request->fresh());
        $this->assertSame('sent', $resent->email_status);
        $this->assertSame(2, $resent->email_attempts);
        $this->assertFalse($this->service->linkExpired($resent));
        try {
            $this->service->decideByLink($token, 'approve');
            $this->fail('Expected the replaced link to be refused.');
        } catch (AccommodationException $e) {
            $this->assertSame('This link is not valid.', $e->getMessage());
        }
        $this->assertSame('approved', $this->service->decideByLink($this->tokenFromMail(), 'approve')->status);
    }

    public function test_unknown_or_short_tokens_are_not_valid(): void
    {
        $this->makeRequest();

        $this->assertNull($this->service->linkByToken('short'));
        $this->assertNull($this->service->linkByToken(str_repeat('a', 48)));
        $this->expectException(AccommodationException::class);
        $this->expectExceptionMessage('This link is not valid.');
        $this->service->decideByLink(str_repeat('a', 48), 'approve');
    }

    // ── cancelling ────────────────────────────────────────────────────────────

    public function test_a_request_waiting_for_a_reply_can_be_cancelled_and_the_link_then_says_so(): void
    {
        $request = $this->makeRequest();
        $token   = $this->tokenFromMail();

        try {
            $this->service->cancel($request, self::REQUESTER, '  ');
            $this->fail('A reason is required.');
        } catch (AccommodationException $e) {
            $this->assertStringContainsString('reason', $e->getMessage());
        }

        $cancelled = $this->service->cancel($request, self::REQUESTER, 'Trip postponed');

        $this->assertSame('cancelled', $cancelled->status, 'a cancel is its own status, not a rejection');
        $this->assertSame('staff', $cancelled->decided_via);
        $this->assertSame(self::REQUESTER, (int) $cancelled->decided_by);
        $this->assertSame('Trip postponed', $cancelled->rejection_reason);
        $this->assertSame(0, DB::table('notifications')->where('employee_id', self::REQUESTER)->count(), 'you are not told about your own action');

        try {
            $this->service->decideByLink($token, 'approve');
            $this->fail('Expected the link of a cancelled request to be refused.');
        } catch (AccommodationException $e) {
            $this->assertSame('This request was cancelled by the requester.', $e->getMessage());
        }

        try {
            $this->service->cancel($cancelled, self::REQUESTER, 'Again');
            $this->fail('Expected cancelling a decided request to be refused.');
        } catch (AccommodationException $e) {
            $this->assertStringContainsString('waiting for a reply', $e->getMessage());
        }
    }

    public function test_cancelling_by_someone_else_tells_the_maker(): void
    {
        $request = $this->makeRequest();

        $this->service->cancel($request, self::APPROVER, 'Duplicate of another request');

        $note = DB::table('notifications')->where('type', 'accommodation_cancelled')->where('employee_id', self::REQUESTER)->first();
        $this->assertNotNull($note);
        $this->assertSame(0, DB::table('notifications')->where('type', 'accommodation_rejected')->count(), 'a cancel is not announced as a rejection');
        $this->assertStringContainsString('cancelled by Andi Approver', $note->preview);
    }

    public function test_cancelling_by_the_maker_tells_everyone_else_involved(): void
    {
        DB::table('auth_users')->insert(['employee_id' => self::TRAVELER, 'email' => 'traveler@example.test']);
        $request = $this->makeRequest();

        $this->service->cancel($request, self::REQUESTER, 'The trip is off');

        $told = DB::table('notifications')->where('type', 'accommodation_cancelled')->pluck('employee_id')->map(fn ($id) => (int) $id)->all();
        $this->assertContains(self::TRAVELER, $told, 'the person on the row');
        $this->assertContains(50, $told, 'the approver in To (owner of to@example.test)');
        $this->assertNotContains(self::REQUESTER, $told, 'not the maker who cancelled');
    }

    public function test_the_decide_endpoint_refuses_a_person_on_a_row_even_as_a_manager_or_addressee(): void
    {
        DB::table('auth_users')->insert(['employee_id' => self::TRAVELER, 'email' => 'traveler@example.test']);
        $this->shadowApprover('traveler@example.test');
        DB::table('employee_role_assignment')->insert(['employee_id' => self::TRAVELER, 'role_id' => 2, 'created_at' => now(), 'updated_at' => now()]);
        $request = $this->makeRequest(['to_emails' => ['traveler@example.test', 'to@example.test']]);

        $this->actingAsEmployee(self::TRAVELER);
        $response = app(AccommodationController::class)->decide(Request::create('/x', 'POST', ['decision' => 'approve']), $request->id);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertStringContainsString('for you', $response->getData()->message);
        $this->assertSame('submitted', $request->fresh()->status);

        try {
            $this->service->decideInApp($request->fresh(), self::TRAVELER, false, 'approve');
            $this->fail('an addressee on a row approved their own trip');
        } catch (AccommodationException $e) {
            $this->assertStringContainsString('for you', $e->getMessage());
        }
    }

    public function test_a_draft_cannot_be_cancelled(): void
    {
        $draft = $this->makeRequest([], [], false);

        $this->expectException(AccommodationException::class);
        $this->expectExceptionMessage('waiting for a reply');

        $this->service->cancel($draft, self::REQUESTER, 'No');
    }

    // ── sending the email again ───────────────────────────────────────────────

    public function test_resend_after_a_failure_sends_with_a_new_link_and_can_be_repeated_but_not_while_sending(): void
    {
        $this->freshHttp();
        Http::fakeSequence()
            ->push(['error' => ['code' => 'ServiceUnavailable', 'message' => 'Try later']], 503)
            ->push(['error' => ['code' => 'ServiceUnavailable', 'message' => 'Try later']], 503) // the mailer retries a 503 once
            ->push('', 202);

        $request = $this->makeRequest();
        $this->assertSame('failed', $request->email_status);
        $oldHash = DB::table('accommodation_reply_links')->where('accommodation_request_id', $request->id)->value('token_hash');

        $resent = $this->service->resend($request);
        $this->assertSame('sent', $resent->email_status);
        $this->assertNull($resent->email_error);
        $this->assertSame(2, $resent->email_attempts);
        $this->assertNotSame($oldHash, DB::table('accommodation_reply_links')->where('accommodation_request_id', $request->id)->value('token_hash'), 'a new link replaces the old one');
        $this->assertSame(1, DB::table('accommodation_reply_links')->count(), 'the old link is gone');

        // A live link can be replaced too: the earlier link stops working.
        $live = DB::table('accommodation_reply_links')->where('accommodation_request_id', $request->id)->value('token_hash');
        $this->freshHttp();
        Http::fakeSequence()->push('', 202);
        $again = $this->service->resend($resent);
        $this->assertSame('sent', $again->email_status);
        $this->assertSame(3, $again->email_attempts);
        $this->assertNotSame($live, DB::table('accommodation_reply_links')->where('accommodation_request_id', $request->id)->value('token_hash'));
        $this->assertSame(1, DB::table('accommodation_reply_links')->count());

        // While an email is going out, a second click is refused so nobody gets two.
        $again->update(['email_status' => 'pending']);
        try {
            $this->service->resend($again->fresh());
            $this->fail('Expected resending while sending to be refused.');
        } catch (AccommodationException $e) {
            $this->assertStringContainsString('being sent', $e->getMessage());
        }
    }

    public function test_resend_can_correct_the_recipient_after_a_failure(): void
    {
        $this->freshHttp();
        Http::fakeSequence()
            ->push(['error' => ['code' => 'ErrorInvalidRecipients', 'message' => 'bad']], 400)
            ->push('', 202)
            ->push('', 202)
            ->push('', 202);

        $request = $this->makeRequest(['cc_emails' => ['old-cc@example.test']]);
        $this->assertSame('failed', $request->email_status);

        $resent = $this->service->resend($request, ['Right@Example.test'], ['new-cc@example.test', 'right@example.test']);

        $this->assertSame('sent', $resent->email_status);
        $this->assertSame(['right@example.test'], $resent->to_emails);
        $this->assertSame(['new-cc@example.test'], $resent->cc_emails);

        Http::assertSent(fn (HttpRequest $http) => ($http['message']['toRecipients'][0]['emailAddress']['address'] ?? null) === 'right@example.test'
            && str_contains($http['message']['body']['content'], '/accommodation/reply/'));
        Http::assertSent(fn (HttpRequest $http) => ($http['message']['toRecipients'][0]['emailAddress']['address'] ?? null) === 'new-cc@example.test'
            && !str_contains($http['message']['body']['content'], '/accommodation/reply/'));
    }

    public function test_resend_keeps_the_addresses_when_none_are_given_and_refuses_a_bad_one(): void
    {
        $this->freshHttp();
        Http::fakeSequence()->push('', 500)->push('', 202);

        $request = $this->makeRequest(['cc_emails' => ['cc@example.test']]);

        try {
            $this->service->resend($request, ['not-an-email']);
            $this->fail('Expected an invalid address to be refused.');
        } catch (AccommodationException $e) {
            $this->assertStringContainsString('not a valid email', $e->getMessage());
        }
        $this->assertSame('failed', $request->fresh()->email_status, 'a refused resend leaves the request as it was');

        $resent = $this->service->resend($request);
        $this->assertSame(['to@example.test'], $resent->to_emails);
        $this->assertSame(['cc@example.test'], $resent->cc_emails);
    }

    public function test_a_delivered_decision_email_cannot_be_sent_again(): void
    {
        $request = $this->makeRequest();
        $this->service->decideByLink($this->tokenFromMail(), 'approve');

        $this->expectException(AccommodationException::class);
        $this->expectExceptionMessage('delivered');

        $this->service->resend($request->fresh());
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
        $this->assertStringNotContainsString('<img src=x', $body, 'what a user typed never becomes a tag');
        $this->assertStringNotContainsString('onerror=alert(1)>', $body);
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
        $this->assertContains(self::APPROVER, $this->service->approvers()->pluck('employee_id')->all());
        $this->assertNotContains(self::REQUESTER, $this->service->approvers()->pluck('employee_id')->all());
    }

    public function test_approvers_fall_back_to_the_administrator_when_nobody_else_holds_the_slug(): void
    {
        DB::table('role_menu')->where('role_id', 2)->delete();

        $ids = $this->service->approvers()->pluck('employee_id')->all();

        $this->assertSame([99], $ids);
    }

    // ── type, request number, draft ───────────────────────────────────────────

    /** First number of the current year in the YYXXXXX format. */
    private function firstNumber(): int
    {
        return ((int) now()->format('ym')) * 10000 + 1;
    }

    public function test_request_numbers_are_the_year_month_and_a_four_digit_sequence(): void
    {
        $first  = $this->makeRequest(['check_in' => '2026-12-10', 'check_out' => '2026-12-11']);
        $second = $this->makeRequest(['check_in' => '2026-12-20', 'check_out' => '2026-12-21'], [], false);

        $this->assertSame($this->firstNumber(), $first->request_number);
        $this->assertSame($this->firstNumber() + 1, $second->request_number);
        $this->assertMatchesRegularExpression('/^RA-\d{8}$/', $first->number());
        $this->assertSame('RA-' . now()->format('ym') . '0001', $first->number());
    }

    public function test_the_sequence_starts_again_each_month_and_stops_at_9999(): void
    {
        $this->makeRequest();

        Carbon::setTestNow(Carbon::create(2027, 1, 5, 9, 0));
        $next = $this->makeRequest(['check_in' => '2027-02-10', 'check_out' => '2027-02-11']);
        $this->assertSame(27010001, $next->request_number);

        Carbon::setTestNow(Carbon::create(2026, 12, 8, 9, 0));
        $this->assertSame(26120002, $this->makeRequest(['check_in' => '2026-12-20', 'check_out' => '2026-12-21'])->request_number);

        AccommodationRequest::query()->where('request_number', 26120002)->update(['request_number' => 26129999]);
        $this->expectException(AccommodationException::class);
        $this->makeRequest(['check_in' => '2026-12-24', 'check_out' => '2026-12-25']);
    }

    public function test_a_deleted_draft_never_hands_its_number_to_another_request(): void
    {
        $draft = $this->makeRequest([], [], false);
        $this->service->delete($draft, self::REQUESTER);

        $next = $this->makeRequest();

        $this->assertSame($this->firstNumber() + 1, $next->request_number);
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

        $this->service->cancel($approvedFirst, self::REQUESTER, 'No');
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
        Http::assertNothingSent();
        $submitted = $controller->submit($id);
        $this->assertSame(200, $submitted->getStatusCode());
        $this->assertSame('sent', $submitted->getData()->data->email_status);
        Http::assertSentCount(1);
        // Only the employee on the row is told it was shared with them; the maker is not notified of their own submit.
        // The addressee (an approver) is told it is waiting for them.
        $this->assertEqualsCanonicalizing(['accommodation_info', 'accommodation_submitted'], DB::table('notifications')->pluck('type')->all());
        $this->assertSame(self::TRAVELER, (int) DB::table('notifications')->where('type', 'accommodation_info')->value('employee_id'));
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
        $this->assertSame(422, $controller->cancel(Request::create('/x', 'POST', ['rejection_reason' => 'x']), $draft->id)->getStatusCode(), 'cancelling a draft is refused');

        $this->actingAsEmployee(self::REQUESTER);
        $this->assertSame([$draft->id], collect($controller->index()->getData()->data)->pluck('id')->all());
    }

    public function test_list_rows_carry_what_the_columns_show(): void
    {
        $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null]);
        $controller = app(AccommodationController::class);
        $this->service->decideByLink($this->tokenFromMail(), 'approve');

        $this->actingAsEmployee(self::APPROVER);

        $row = $controller->index()->getData()->data[0];
        $this->assertSame('support', $row->type);
        $this->assertSame('#TKT-0001', $row->request_for);
        $this->assertSame('Kick off project', $row->description);
        $this->assertSame('RA-' . $this->firstNumber(), $row->request_number);
        $this->assertSame('Rina Requester', $row->requester_name);
        $this->assertSame('to@example.test', $row->approved_by_name, 'the address the link was sent to');
        $this->assertSame('approved', $row->status);
    }

    public function test_a_support_row_carries_the_ticket_description_and_a_project_row_does_not(): void
    {
        $controller = app(AccommodationController::class);
        $support = $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null]);
        $this->actingAsEmployee(self::APPROVER);

        $row = collect($controller->index()->getData()->data)->firstWhere('id', $support->id);
        $this->assertSame('Printer is down', $row->ticket_description);
        $this->assertSame('Printer is down', $controller->show($support->id)->getData()->data->ticket_description, 'the request page gets it too');

        // HTML and line breaks are flattened to one plain line; the subject fills in when the description is empty.
        DB::table('ticket')->where('ticket_id', self::TICKET)->update(['description' => "<p>Printer&nbsp;is
<b>down</b></p>"]);
        $row = collect($controller->index()->getData()->data)->firstWhere('id', $support->id);
        $this->assertSame('Printer is down', $row->ticket_description);

        DB::table('ticket')->where('ticket_id', self::TICKET)->update(['description' => null]);
        $row = collect($controller->index()->getData()->data)->firstWhere('id', $support->id);
        $this->assertSame('Printer', $row->ticket_description);

        $support->forceFill(['type' => 'project', 'ticket_id' => null, 'delivery_project_id' => 1])->save();
        $row = collect($controller->index()->getData()->data)->firstWhere('id', $support->id);
        $this->assertNull($row->ticket_description);
    }

    public function test_the_ticket_list_is_the_consultants_own_open_tickets_and_can_be_typed_into(): void
    {
        $now = now();
        DB::table('ticket')->insert([
            ['ticket_id' => 7, 'ticket_number' => 'TKT-0007', 'subject' => 'VPN setup', 'description' => 'Remote access', 'status' => 'open', 'ticket_lead_id' => self::APPROVER, 'customer_id' => null, 'is_hidden' => false, 'created_at' => $now, 'updated_at' => $now],
            ['ticket_id' => 8, 'ticket_number' => 'TKT-0008', 'subject' => 'Report layout', 'description' => 'Hidden one', 'status' => 'open', 'ticket_lead_id' => self::REQUESTER, 'customer_id' => null, 'is_hidden' => true, 'created_at' => $now, 'updated_at' => $now],
            ['ticket_id' => 9, 'ticket_number' => 'TKT-0009', 'subject' => 'Member work', 'description' => 'As a member', 'status' => 'open', 'ticket_lead_id' => self::APPROVER, 'customer_id' => null, 'is_hidden' => false, 'created_at' => $now, 'updated_at' => $now],
            ['ticket_id' => 10, 'ticket_number' => 'TKT-0010', 'subject' => 'Allocated work', 'description' => 'Through mandays', 'status' => 'open', 'ticket_lead_id' => self::APPROVER, 'customer_id' => null, 'is_hidden' => false, 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('ticket_member')->insert([
            ['ticket_id' => 9, 'employee_id' => self::REQUESTER, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['ticket_id' => 7, 'employee_id' => self::REQUESTER, 'is_active' => false, 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('consultant_mandays')->insert(['id' => 1, 'ticket_id' => 10, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('consultant_mandays_detail')->insert(['consultant_mandays_id' => 1, 'employee_id' => self::REQUESTER, 'created_at' => $now, 'updated_at' => $now]);

        $controller = app(AccommodationController::class);
        $this->actingAsEmployee(self::REQUESTER);
        $list = fn (string $q = '') => collect($controller->tickets(Request::create('/x', 'GET', ['q' => $q]))->getData()->data);

        // Lead, active member and mandays allocation count. Closed, hidden and someone else's (or an inactive membership) do not.
        $this->assertSame(['TKT-0010', 'TKT-0009', 'TKT-0001'], $list()->pluck('number')->all(), 'no typing needed: the dropdown lists them, newest first');
        $this->assertSame('PT Maju', $list()->firstWhere('number', 'TKT-0001')->customer);
        $this->assertSame('Printer', $list()->firstWhere('number', 'TKT-0001')->description, 'the subject is shown when there is one');

        // Typing narrows the list by number, subject or description, from the first character.
        $this->assertSame(['TKT-0009'], $list('0009')->pluck('number')->all());
        $this->assertSame(['TKT-0010'], $list('allocated')->pluck('number')->all());
        $this->assertSame(['TKT-0009'], $list('as a member')->pluck('number')->all());
        $this->assertSame([], $list('VPN')->pluck('number')->all(), 'a ticket that is not yours stays out');

        $this->actingAsEmployee(self::TRAVELER);
        $this->assertSame(403, $controller->tickets(Request::create('/x', 'GET', ['q' => 'TKT']))->getStatusCode());
    }

    public function test_an_administrator_sees_every_open_ticket(): void
    {
        $now = now();
        DB::table('ticket')->insert([
            ['ticket_id' => 7, 'ticket_number' => 'TKT-0007', 'subject' => 'VPN setup', 'description' => null, 'status' => 'open', 'ticket_lead_id' => self::APPROVER, 'customer_id' => null, 'is_hidden' => false, 'created_at' => $now, 'updated_at' => $now],
            ['ticket_id' => 8, 'ticket_number' => 'TKT-0008', 'subject' => 'Hidden one', 'description' => null, 'status' => 'open', 'ticket_lead_id' => self::APPROVER, 'customer_id' => null, 'is_hidden' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
        $controller = app(AccommodationController::class);
        $this->actingAsEmployee(99);
        $response = $controller->tickets(Request::create('/x', 'GET'));
        $numbers  = collect($response->getData()->data)->pluck('number')->all();

        $this->assertSame(['TKT-0007', 'TKT-0001'], $numbers, 'nobody assigned them to the administrator, yet they are all listed; closed and hidden still are not');
        $this->assertTrue($response->getData()->meta->all, 'the page is told this is the full list');

        $typed = collect($controller->tickets(Request::create('/x', 'GET', ['q' => 'vpn']))->getData()->data)->pluck('number')->all();
        $this->assertSame(['TKT-0007'], $typed, 'typing narrows the full list too');

        $this->actingAsEmployee(self::REQUESTER);
        $this->assertFalse($controller->tickets(Request::create('/x', 'GET'))->getData()->meta->all, 'a consultant gets only their own');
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

        // The email went out at once; only the employee on the row is told, never the maker.
        Http::assertSentCount(1);
        $this->assertSame(0, DB::table('notifications')->where('employee_id', self::REQUESTER)->count());
    }

    public function test_list_is_limited_to_own_requests_unless_you_can_approve(): void
    {
        $mine  = $this->makeRequest();
        $other = $this->service->create(self::APPROVER, $this->bodyWith([
            'employee_id' => self::APPROVER, 'location' => 'Medan',
            'check_in' => '2026-12-20', 'check_out' => '2026-12-22', 'to_emails' => ['x@example.test'],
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

    public function test_cancel_is_for_the_maker_or_a_manager_and_needs_a_reason(): void
    {
        $first      = $this->makeRequest();
        $second     = $this->makeRequest(['check_in' => '2026-12-20', 'check_out' => '2026-12-22']);
        $controller = app(AccommodationController::class);
        $reason     = fn (string $text) => Request::create('/x', 'POST', ['rejection_reason' => $text]);

        $this->actingAsEmployee(self::TRAVELER);
        $this->assertSame(403, $controller->cancel($reason('No'), $first->id)->getStatusCode());

        $this->actingAsEmployee(self::APPROVER);
        try {
            $controller->cancel($reason(''), $first->id);
            $this->fail('A reason is required.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('rejection_reason', $e->errors());
        }
        $response = $controller->cancel($reason('Duplicate'), $first->id);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('cancelled', $response->getData()->data->status);
        $this->assertSame('staff', $response->getData()->data->decided_via);
        $this->assertSame(1, DB::table('notifications')->where('type', 'accommodation_cancelled')->where('employee_id', self::REQUESTER)->count());

        $this->actingAsEmployee(self::REQUESTER);
        $this->assertSame(200, $controller->cancel($reason('Postponed'), $second->id)->getStatusCode(), 'the maker can cancel');
        $this->assertSame(422, $controller->cancel($reason('Again'), $second->id)->getStatusCode(), 'a decided request cannot be cancelled again');
    }

    public function test_submitting_when_graph_fails_still_answers_success_and_says_the_email_failed(): void
    {
        $this->freshHttp();
        Http::fake(['*' => Http::response(['error' => ['code' => 'ErrorInvalidRecipients', 'message' => 'bad']], 400)]);
        $controller = app(AccommodationController::class);

        $this->actingAsEmployee(self::REQUESTER);
        $response = $controller->store(Request::create('/x', 'POST', $this->payload() + ['submit' => '1']));

        $this->assertSame(201, $response->getStatusCode());
        $this->assertStringContainsString('could not be sent', $response->getData()->message);
        $this->assertSame('submitted', $response->getData()->data->status);
        $this->assertTrue($response->getData()->data->can_resend);
        $this->assertTrue($response->getData()->data->can_cancel);
    }

    public function test_the_email_is_signed_by_whoever_sends_it(): void
    {
        $this->freshHttp();
        Http::fake(['*' => Http::response('', 202)]);
        $request = $this->makeRequest(); // sent for the maker

        Http::assertSent(fn (HttpRequest $http) => str_contains($http['message']['body']['content'], 'Regards,<br><strong>Rina Requester</strong>')
            && !str_contains($http['message']['body']['content'], '<strong>EcoSystem</strong>'));

        // A manager sending it again signs with their own name.
        $this->actingAsEmployee(self::APPROVER);
        $this->assertSame(200, app(AccommodationController::class)->resend(Request::create('/x', 'POST'), $request->id)->getStatusCode());
        Http::assertSent(fn (HttpRequest $http) => str_contains($http['message']['body']['content'], 'Regards,<br><strong>Andi Approver</strong>'));
    }

    public function test_resend_is_for_the_requester_or_a_manager_only(): void
    {
        $this->freshHttp();
        Http::fakeSequence()->push('', 500)->push('', 202);
        $request    = $this->makeRequest(); // the email fails
        $controller = app(AccommodationController::class);

        $this->actingAsEmployee(self::TRAVELER);
        $this->assertSame(403, $controller->resend(Request::create('/x', 'POST'), $request->id)->getStatusCode());

        $this->actingAsEmployee(self::REQUESTER);
        $this->assertSame(200, $controller->resend(Request::create('/x', 'POST'), $request->id)->getStatusCode());
    }

    public function test_the_page_data_says_when_the_link_expired_and_allows_sending_again(): void
    {
        $request    = $this->makeRequest();
        $controller = app(AccommodationController::class);
        $this->actingAsEmployee(self::REQUESTER);

        $now = $controller->show($request->id)->getData()->data;
        $this->assertFalse($now->link_expired);
        $this->assertTrue($now->can_resend, 'a live link can be replaced by sending again');
        $this->assertTrue($now->can_cancel);

        Carbon::setTestNow(now()->addDays(AccommodationService::DECISION_DAYS)->addMinute());
        $later = $controller->show($request->id)->getData()->data;
        $this->assertTrue($later->link_expired);
        $this->assertTrue($later->can_resend);
    }

    public function test_attachment_download_is_for_the_requester_and_approvers_only(): void
    {
        $request = $this->makeRequest([], [UploadedFile::fake()->create('voucher.pdf', 20, 'application/pdf')]);
        $fileId  = $request->attachments()->value('id');
        $controller = app(AccommodationController::class);

        $this->actingAsEmployee(self::OUTSIDER);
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
        $this->freshHttp();
        Http::fakeSequence()->push('', 500)->push('', 202)->push('', 202)->push('', 202);
        $request = $this->makeRequest(['bcc_emails' => ['old@example.test']]);

        $resent = $this->service->resend($request->fresh(), null, null, ['new@example.test']);

        $this->assertSame(['new@example.test'], $resent->bcc_emails);
        $this->assertSame('sent', $resent->email_status);
    }

    public function test_to_holds_several_addresses_that_are_cleaned(): void
    {
        $request = $this->makeRequest([
            'to_emails'  => ['A@Example.test', 'a@example.test', 'b@example.test'],
            'cc_emails'  => ['b@example.test', 'c@example.test'],
            'bcc_emails' => ['a@example.test', 'd@example.test'],
        ]);

        $this->assertSame(['a@example.test', 'b@example.test'], $request->to_emails);
        // An address already in To is not repeated in CC or BCC.
        $this->assertSame(['c@example.test'], $request->cc_emails);
        $this->assertSame(['d@example.test'], $request->bcc_emails);
    }

    public function test_to_needs_one_valid_address_and_at_most_ten(): void
    {
        foreach ([[], ['', ' '], ['nope']] as $bad) {
            try {
                $this->makeRequest(['to_emails' => $bad]);
                $this->fail('Expected To to be refused: ' . json_encode($bad));
            } catch (AccommodationException $e) {
                $this->assertMatchesRegularExpression('/at least one|not a valid/', $e->getMessage());
            }
        }

        $this->expectException(AccommodationException::class);
        $this->expectExceptionMessage('at most ' . AccommodationService::MAX_TO . ' To addresses');
        $this->makeRequest(['to_emails' => array_map(fn ($i) => "to{$i}@example.test", range(1, 11))]);
    }

    public function test_each_to_address_gets_its_own_email_and_link(): void
    {
        $this->makeRequest(['to_emails' => ['one@example.test', 'two@example.test']]);

        Http::assertSentCount(2);
        foreach (['one@example.test', 'two@example.test'] as $address) {
            Http::assertSent(fn (HttpRequest $http) => collect($http['message']['toRecipients'])->pluck('emailAddress.address')->all() === [$address]
                && str_contains($http['message']['body']['content'], 'only for ' . $address));
        }
    }

    public function test_a_failed_copy_marks_the_email_failed_and_names_who_missed_it(): void
    {
        $this->freshHttp();
        Http::fakeSequence()->push('', 202)->push(['error' => ['code' => 'ErrorInvalidRecipients', 'message' => 'bad cc']], 400);

        $request = $this->makeRequest(['cc_emails' => ['cc@example.test']]);

        $this->assertSame('failed', $request->email_status);
        $this->assertStringContainsString('Not sent to the CC and BCC copy', $request->email_error);
    }

    public function test_resend_can_replace_the_to_list_but_not_empty_it(): void
    {
        $this->freshHttp();
        Http::fakeSequence()->push('', 500)->push('', 202);
        $request = $this->makeRequest();

        try {
            $this->service->resend($request->fresh(), []);
            $this->fail('Expected an empty To list to be refused.');
        } catch (AccommodationException $e) {
            $this->assertStringContainsString('at least one', $e->getMessage());
        }

        $resent = $this->service->resend($request->fresh(), ['x@example.test', 'y@example.test']);
        $this->assertSame(['x@example.test', 'y@example.test'], $resent->to_emails);
    }

    public function test_the_email_lists_every_row(): void
    {
        $request = $this->makeRequest(['items' => [
            $this->row(['accommodation_type' => 'train', 'leave_from' => 'Jogja', 'destination' => 'Surabaya', 'start_date' => '2026-12-10', 'finish_date' => '2026-12-10', 'notes' => 'kereta sancaka jam 7']),
            $this->row(['employee_id' => self::APPROVER]),
        ]]);

        $body = AccommodationMailer::body($request);

        foreach (['Budi Santoso', 'Andi Approver', 'Train', 'Hotel', 'Jogja', 'Surabaya', 'Bandung', 'kereta sancaka jam 7', 'Jogja &rarr; Surabaya', ' night', '10 Dec 2026'] as $needle) {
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
        $request = $this->makeRequest(); // submitted right away: the email goes out with it
        $this->service->decideByLink($this->tokenFromMail(), 'approve');

        $items = $this->messagesOf($request->id, self::REQUESTER);

        $this->assertSame(['event', 'event', 'event', 'event'], array_column($items, 'kind'));
        $this->assertStringContainsString('submitted the request', $items[0]['body']);
        $this->assertSame('Rina Requester', $items[0]['sender_name']);
        $this->assertStringContainsString('Email sent to to@example.test. Waiting for a reply', $items[1]['body']);
        $this->assertNull($items[1]['sender_name'], 'a system event has no person');
        $this->assertStringContainsString('to@example.test approved the request from the email link', $items[2]['body']);
        $this->assertNull($items[2]['sender_name'], 'the recipient has no account, the address is in the text');
        $this->assertStringContainsString('Decision email (approved) sent to', $items[3]['body']);
    }

    public function test_a_rejection_and_a_failed_email_are_in_the_conversation(): void
    {
        $rejected = $this->makeRequest();
        $this->service->decideByLink($this->tokenFromMail(), 'reject', 'Dates clash');
        $this->assertStringContainsString('to@example.test rejected the request from the email link. Reason: Dates clash', $this->messagesOf($rejected->id, self::APPROVER)[2]['body']);

        $cancelled = $this->makeRequest(['check_in' => '2026-12-30', 'check_out' => '2026-12-31']);
        $this->service->cancel($cancelled, self::REQUESTER, 'Trip moved');
        $last = $this->messagesOf($cancelled->id, self::APPROVER)[2];
        $this->assertStringContainsString('cancelled the request. Reason: Trip moved', $last['body']);
        $this->assertSame('Rina Requester', $last['sender_name']);

        $this->freshHttp();
        Http::fake(['*' => Http::response('', 500)]);
        $failed = $this->makeRequest(['check_in' => '2026-12-20', 'check_out' => '2026-12-22']);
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

    public function test_a_formatted_message_is_cleaned_and_keeps_a_plain_text_copy(): void
    {
        $request    = $this->makeRequest();
        $controller = app(AccommodationController::class);
        $this->actingAsEmployee(self::REQUESTER);

        $html = '<p>Hello <strong>team</strong> &amp; guests</p><script>alert(1)</script>'
            . '<p><img src="data:image/png;base64,AAAA" alt="x"></p><p onclick="steal()">Second <a href="javascript:alert(2)">line</a></p><ul><li>one</li><li>two</li></ul>';
        $response = $controller->postMessage(Request::create('/x', 'POST', ['body_html' => $html]), $request->id);
        $this->assertSame(200, $response->getStatusCode());

        $row = DB::table('accommodation_messages')->where('kind', 'message')->first();
        $this->assertStringContainsString('<strong>team</strong>', $row->body_html);
        $this->assertStringNotContainsString('<script', $row->body_html);
        $this->assertStringNotContainsString('onclick', $row->body_html);
        $this->assertStringNotContainsString('javascript:', $row->body_html);
        $this->assertStringNotContainsString('<img', $row->body_html, 'pictures are dropped from a chat message');
        $this->assertSame("Hello team & guests\nSecond line\none\ntwo", $row->body, 'plain copy for notifications');

        $shown = array_values(array_filter($response->getData(true)['data'], fn ($m) => $m['kind'] === 'message'))[0];
        $this->assertSame($row->body_html, $shown['body_html']);
        $this->assertNull(array_values(array_filter($response->getData(true)['data'], fn ($m) => $m['kind'] === 'event'))[0]['body_html'], 'system lines stay plain');
    }

    public function test_a_plain_message_has_no_html_and_an_empty_editor_is_refused(): void
    {
        $request    = $this->makeRequest();
        $controller = app(AccommodationController::class);
        $this->actingAsEmployee(self::REQUESTER);

        $controller->postMessage(Request::create('/x', 'POST', ['body' => 'Plain <b>text</b>']), $request->id);
        $row = DB::table('accommodation_messages')->where('kind', 'message')->first();
        $this->assertNull($row->body_html);
        $this->assertSame('Plain <b>text</b>', $row->body, 'plain text is stored as typed and escaped when shown');

        foreach (['<p><br></p>', '<p>   </p>', '<p></p>'] as $empty) {
            $refused = $controller->postMessage(Request::create('/x', 'POST', ['body_html' => $empty]), $request->id);
            $this->assertSame(422, $refused->getStatusCode(), $empty);
            $this->assertSame('Write a message first.', $refused->getData()->message);
        }
        $this->assertSame(1, DB::table('accommodation_messages')->where('kind', 'message')->count());
    }

    public function test_the_length_limit_counts_the_text_not_the_tags(): void
    {
        $request    = $this->makeRequest();
        $controller = app(AccommodationController::class);
        $this->actingAsEmployee(self::REQUESTER);

        $fits = '<p><strong>' . str_repeat('a', AccommodationService::MAX_MESSAGE) . '</strong></p>';
        $this->assertSame(200, $controller->postMessage(Request::create('/x', 'POST', ['body_html' => $fits]), $request->id)->getStatusCode());

        $tooLong = '<p>' . str_repeat('a', AccommodationService::MAX_MESSAGE + 1) . '</p>';
        $refused = $controller->postMessage(Request::create('/x', 'POST', ['body_html' => $tooLong]), $request->id);
        $this->assertSame(422, $refused->getStatusCode());
        $this->assertStringContainsString('at most', $refused->getData()->message);
    }

    public function test_the_notification_of_a_formatted_message_shows_text_without_tags(): void
    {
        $request    = $this->makeRequest();
        $controller = app(AccommodationController::class);
        $this->actingAsEmployee(self::REQUESTER);

        $controller->postMessage(Request::create('/x', 'POST', ['body_html' => '<p>Need a <em>window</em> seat</p>']), $request->id);
        $preview = DB::table('notifications')->where('type', 'accommodation_message')->value('preview');
        $this->assertStringContainsString('Need a window seat', $preview);
        $this->assertStringNotContainsString('<', $preview);
    }

    // ── internal notes, Send via Email, reply, edit and delete (like a ticket) ─────────────────

    private function postAs(int $as, int $requestId, array $payload): \Illuminate\Http\JsonResponse
    {
        $this->actingAsEmployee($as);

        return app(AccommodationController::class)->postMessage(Request::create('/x', 'POST', $payload), $requestId);
    }

    private function chat(array $messages): array
    {
        return array_values(array_filter($messages, fn ($m) => $m['kind'] !== 'event'));
    }

    public function test_the_conversation_shows_the_email_that_was_sent_without_any_link(): void
    {
        $request = $this->makeRequest(['cc_emails' => ['cc@example.test']]);
        $this->actingAsEmployee(self::REQUESTER);

        $data = app(AccommodationController::class)->messages($request->id)->getData(true)['data'];
        $withEmail = array_values(array_filter($data, fn ($m) => !empty($m['email'])));

        $this->assertCount(1, $withEmail);
        $email = $withEmail[0]['email'];
        $this->assertStringStartsWith('Email sent to', $withEmail[0]['body']);
        $this->assertSame(['cc@example.test'], $email['cc']);
        $this->assertStringContainsString('Budi Santoso', $email['html']);
        $this->assertStringNotContainsString('/accommodation/reply/', $email['html']);
        $this->assertStringNotContainsString('>Approve</a>', $email['html']);
        $this->assertStringNotContainsString('?choice=', $email['html']);
    }

    public function test_the_conversation_also_shows_the_decision_email_as_a_bubble(): void
    {
        $request = $this->makeRequest(['cc_emails' => ['cc@example.test']]);
        $this->freshHttp();
        Http::fake(['*' => Http::response('', 202)]);
        $this->service->decideInApp($request->fresh(), self::APPROVER, true, 'approve');
        $this->actingAsEmployee(self::REQUESTER);

        $data  = app(AccommodationController::class)->messages($request->id)->getData(true)['data'];
        $mails = array_values(array_filter($data, fn ($m) => !empty($m['email'])));

        $this->assertCount(2, $mails, 'the request email and the decision email');
        $decision = $mails[1];
        $this->assertStringStartsWith('Decision email (approved)', $decision['body']);
        $this->assertStringContainsString('Approved', $decision['email']['html']);
        $this->assertStringContainsString('Budi Santoso', $decision['email']['html'], 'the itinerary is in it too');
        $this->assertStringNotContainsString('/accommodation/reply/', $decision['email']['html']);
        $this->assertStringStartsWith('Re: ', $decision['email']['subject']);
        $this->assertContains('cc@example.test', $decision['email']['cc'], 'the original CC is copied');
        $this->assertNotEmpty($decision['email']['to']);
        $this->assertFalse($decision['email']['is_mine'], 'the approver sent it, not the maker');
    }

    public function test_an_internal_note_stays_in_the_app_and_tells_the_other_side(): void
    {
        $request = $this->makeRequest();
        $this->freshHttp();
        Http::fake();

        $response = $this->postAs(self::REQUESTER, $request->id, ['type' => 'note', 'body_html' => '<p>Ask the <strong>agent</strong> first</p>']);
        $this->assertSame(200, $response->getStatusCode());
        Http::assertNothingSent();

        $row = DB::table('accommodation_messages')->where('kind', 'note')->first();
        $this->assertSame('Ask the agent first', $row->body);
        $this->assertNull($row->recipients);

        $note = $this->chat($response->getData(true)['data'])[0];
        $this->assertSame('note', $note['kind']);
        $this->assertTrue($note['is_mine']);

        $preview = DB::table('notifications')->where('type', 'accommodation_message')->where('employee_id', self::APPROVER)->value('preview');
        $this->assertStringContainsString('added an internal note on accommodation', $preview);
    }

    public function test_send_via_email_mails_to_cc_and_bcc_and_keeps_who_got_it(): void
    {
        $request = $this->makeRequest([
            'to_emails'  => ['to@example.test', 'agent@example.test', 'second@example.test'],
            'cc_emails'  => ['boss@example.test'],
            'bcc_emails' => ['audit@example.test'],
        ]);
        $this->freshHttp();
        Http::fake(['*' => Http::response('', 202)]);

        $response = $this->postAs(self::REQUESTER, $request->id, [
            'type'       => 'email',
            'body_html'  => '<p>Please book the <em>early</em> flight</p>',
            'to_emails'  => ['Agent@Example.test', 'second@example.test'],
            'cc_emails'  => ['boss@example.test', 'agent@example.test'],
            'bcc_emails' => ['audit@example.test'],
        ]);
        $this->assertSame(200, $response->getStatusCode());

        Http::assertSentCount(1);
        Http::assertSent(function (HttpRequest $http) {
            $m = $http['message'];

            return str_starts_with($m['subject'], 'Re: [Accommodation Request]')
                && array_column(array_column($m['toRecipients'], 'emailAddress'), 'address') === ['agent@example.test', 'second@example.test']
                && array_column(array_column($m['ccRecipients'], 'emailAddress'), 'address') === ['boss@example.test']
                && array_column(array_column($m['bccRecipients'], 'emailAddress'), 'address') === ['audit@example.test']
                && str_contains($m['body']['content'], 'early')
                && !str_contains($m['body']['content'], 'Approve');
        });

        $row = DB::table('accommodation_messages')->where('kind', 'message')->first();
        $this->assertSame(['to' => ['agent@example.test', 'second@example.test'], 'cc' => ['boss@example.test'], 'bcc' => ['audit@example.test']], json_decode($row->recipients, true));
        $this->assertSame(['to@example.test', 'agent@example.test', 'second@example.test'], $request->fresh()->to_emails, 'the request keeps its own addresses');

        $shown = $this->chat($response->getData(true)['data'])[0];
        $this->assertSame(['agent@example.test', 'second@example.test'], $shown['recipients']['to']);
        $this->assertFalse($shown['can_edit'], 'an email that went out cannot be edited');
        $this->assertFalse($shown['can_delete']);
    }

    public function test_send_via_email_works_after_the_decision_and_defaults_to_the_request_addresses(): void
    {
        $request = $this->makeRequest();
        $token   = $this->tokenFromMail('to@example.test');
        $this->service->decideByLink($token, 'approve');

        $this->freshHttp();
        Http::fake(['*' => Http::response('', 202)]);
        $this->assertSame(200, $this->postAs(self::REQUESTER, $request->id, ['type' => 'email', 'body' => 'Thank you'])->getStatusCode());
        Http::assertSent(fn (HttpRequest $http) => ($http['message']['toRecipients'][0]['emailAddress']['address'] ?? null) === 'to@example.test');
    }

    public function test_a_failed_email_adds_no_message_and_bad_addresses_are_refused(): void
    {
        $request = $this->makeRequest();
        $this->freshHttp();
        Http::fake(['*' => Http::response(['error' => ['code' => 'ServiceUnavailable', 'message' => 'Try later']], 503)]);

        $failed = $this->postAs(self::REQUESTER, $request->id, ['type' => 'email', 'body' => 'Hello']);
        $this->assertSame(422, $failed->getStatusCode());
        $this->assertStringContainsString('the message was not added', $failed->getData()->message);
        $this->assertSame(0, DB::table('accommodation_messages')->where('kind', 'message')->count());

        $this->freshHttp();
        Http::fake();
        foreach ([['to_emails' => []], ['to_emails' => ['not-an-email']], ['to_emails' => ['a@example.test'], 'cc_emails' => ['bad']]] as $bad) {
            $this->assertSame(422, $this->postAs(self::REQUESTER, $request->id, ['type' => 'email', 'body' => 'Hello'] + $bad)->getStatusCode());
        }
        Http::assertNothingSent();
    }

    public function test_a_message_can_reply_to_another_and_the_quote_survives_a_delete(): void
    {
        $request = $this->makeRequest();
        $first   = $this->chat($this->postAs(self::REQUESTER, $request->id, ['type' => 'note', 'body' => 'Original idea'])->getData(true)['data'])[0];

        $reply = $this->postAs(self::APPROVER, $request->id, ['type' => 'note', 'body' => 'Agreed', 'reply_to_id' => $first['id']]);
        $second = $this->chat($reply->getData(true)['data'])[1];
        $this->assertSame($first['id'], $second['reply_to']['id']);
        $this->assertSame('Original idea', $second['reply_to']['text']);

        $this->actingAsEmployee(self::REQUESTER);
        app(AccommodationController::class)->deleteMessage($request->id, $first['id']);
        $after = $this->chat($this->messagesOf($request->id, self::APPROVER));
        $this->assertSame('This note was deleted.', $after[1]['reply_to']['text'], 'a reply still shows what it quoted, without the content');

        $this->assertSame(422, $this->postAs(self::APPROVER, $request->id, ['type' => 'note', 'body' => 'x', 'reply_to_id' => $first['id']])->getStatusCode(), 'cannot reply to a deleted note');
        $this->assertSame(422, $this->postAs(self::APPROVER, $request->id, ['type' => 'note', 'body' => 'x', 'reply_to_id' => 99999])->getStatusCode(), 'unknown message');

        $other = $this->makeRequest(['items' => [$this->row(['accommodation_type' => 'plane', 'leave_from' => 'Jogja', 'start_date' => '2026-12-20', 'finish_date' => '2026-12-20'])]]);
        $foreign = $this->chat($this->postAs(self::REQUESTER, $other->id, ['type' => 'note', 'body' => 'Elsewhere'])->getData(true)['data'])[0];
        $this->assertSame(422, $this->postAs(self::REQUESTER, $request->id, ['type' => 'note', 'body' => 'x', 'reply_to_id' => $foreign['id']])->getStatusCode(), 'a message of another request');
    }

    public function test_you_can_edit_your_own_note_for_ten_minutes_only(): void
    {
        $request    = $this->makeRequest();
        $controller = app(AccommodationController::class);
        $note       = $this->chat($this->postAs(self::REQUESTER, $request->id, ['type' => 'note', 'body' => 'Draft wording'])->getData(true)['data'])[0];
        $this->assertTrue($note['can_edit']);

        $this->actingAsEmployee(self::APPROVER);
        $this->assertSame(403, $controller->editMessage(Request::create('/x', 'POST', ['body' => 'Hijack']), $request->id, $note['id'])->getStatusCode(), 'not yours, even for a manager');

        $this->actingAsEmployee(self::REQUESTER);
        $done = $controller->editMessage(Request::create('/x', 'POST', ['body_html' => '<p>Final <script>x()</script><b>wording</b></p>']), $request->id, $note['id']);
        $this->assertSame(200, $done->getStatusCode());
        $edited = $this->chat($done->getData(true)['data'])[0];
        $this->assertSame('Final wording', $edited['body']);
        $this->assertStringNotContainsString('script', $edited['body_html']);
        $this->assertTrue($edited['edited']);

        $this->assertSame(422, $controller->editMessage(Request::create('/x', 'POST', ['body' => '  ']), $request->id, $note['id'])->getStatusCode());

        Carbon::setTestNow(now()->addMinutes(AccommodationService::NOTE_EDIT_MINUTES)->addSecond());
        $late = $controller->editMessage(Request::create('/x', 'POST', ['body' => 'Too late']), $request->id, $note['id']);
        $this->assertSame(403, $late->getStatusCode());
        $this->assertStringContainsString('within 10 minutes', $late->getData()->message);
        $this->assertFalse($this->chat($this->messagesOf($request->id, self::REQUESTER))[0]['can_edit']);
    }

    public function test_an_emailed_message_cannot_be_edited_or_deleted(): void
    {
        $request    = $this->makeRequest();
        $this->freshHttp();
        Http::fake(['*' => Http::response('', 202)]);
        $sent       = $this->chat($this->postAs(self::REQUESTER, $request->id, ['type' => 'email', 'body' => 'Sent out'])->getData(true)['data'])[0];
        $controller = app(AccommodationController::class);

        $this->assertSame(404, $controller->editMessage(Request::create('/x', 'POST', ['body' => 'Change']), $request->id, $sent['id'])->getStatusCode());
        $this->assertSame(404, $controller->deleteMessage($request->id, $sent['id'])->getStatusCode());
        $this->assertSame(0, DB::table('accommodation_messages')->where('is_deleted', true)->count());
    }

    public function test_who_may_delete_a_note(): void
    {
        $request    = $this->makeRequest();
        $controller = app(AccommodationController::class);

        $mine = $this->chat($this->postAs(self::REQUESTER, $request->id, ['type' => 'note', 'body' => 'Requester note'])->getData(true)['data'])[0];
        $theirs = $this->chat($this->postAs(self::APPROVER, $request->id, ['type' => 'note', 'body' => 'Manager note'])->getData(true)['data'])[1];

        // A maker who is not a manager cannot remove someone else's note.
        $this->actingAsEmployee(self::REQUESTER);
        $this->assertSame(403, $controller->deleteMessage($request->id, $theirs['id'])->getStatusCode());

        // Own note within ten minutes: deleted, the content is gone from what the page receives.
        $done = $controller->deleteMessage($request->id, $mine['id']);
        $this->assertSame(200, $done->getStatusCode());
        $gone = $this->chat($done->getData(true)['data'])[0];
        $this->assertTrue($gone['is_deleted']);
        $this->assertSame('', $gone['body']);
        $this->assertNull($gone['body_html']);
        $this->assertSame(422, $controller->deleteMessage($request->id, $mine['id'])->getStatusCode(), 'already deleted');

        // After ten minutes the author is too late, a manager is not.
        $again = $this->chat($this->postAs(self::REQUESTER, $request->id, ['type' => 'note', 'body' => 'Another'])->getData(true)['data']);
        $late  = end($again);
        Carbon::setTestNow(now()->addMinutes(AccommodationService::NOTE_EDIT_MINUTES)->addSecond());
        $this->actingAsEmployee(self::REQUESTER);
        $this->assertSame(403, $controller->deleteMessage($request->id, $late['id'])->getStatusCode());
        $this->assertFalse($this->chat($this->messagesOf($request->id, self::REQUESTER))[2]['can_delete']);

        $this->actingAsEmployee(self::APPROVER);
        $this->assertTrue($this->chat($this->messagesOf($request->id, self::APPROVER))[2]['can_delete'], 'a manager sees the delete button for every note');
        $this->assertSame(200, $controller->deleteMessage($request->id, $late['id'])->getStatusCode());
    }

    public function test_notes_follow_the_same_access_as_the_conversation(): void
    {
        $request    = $this->makeRequest();
        $controller = app(AccommodationController::class);
        $note       = $this->chat($this->postAs(self::REQUESTER, $request->id, ['type' => 'note', 'body' => 'Private'])->getData(true)['data'])[0];

        $this->actingAsEmployee(self::OUTSIDER);
        $this->assertSame(403, $this->postAs(self::OUTSIDER, $request->id, ['type' => 'note', 'body' => 'Hi'])->getStatusCode());
        $this->assertSame(403, $controller->editMessage(Request::create('/x', 'POST', ['body' => 'x']), $request->id, $note['id'])->getStatusCode());
        $this->assertSame(403, $controller->deleteMessage($request->id, $note['id'])->getStatusCode());

        $draft = $this->makeRequest([], [], false);
        $this->assertSame(422, $this->postAs(self::REQUESTER, $draft->id, ['type' => 'note', 'body' => 'Too early'])->getStatusCode());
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

        $this->actingAsEmployee(self::OUTSIDER);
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
            $refused = $controller->postMessage(Request::create('/x', 'POST', ['body' => $body]), $request->id);
            $this->assertSame(422, $refused->getStatusCode(), 'An empty message must be refused.');
            $this->assertSame('Write a message first.', $refused->getData()->message);
        }
        $this->assertSame(422, $controller->postMessage(Request::create('/x', 'POST', []), $request->id)->getStatusCode(), 'no body at all');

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
        $request    = $this->makeRequest();
        $controller = app(AccommodationController::class);
        $this->service->decideByLink($this->tokenFromMail(), 'approve');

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

    // ── who sees a request and who decides it from the web ────────────────────

    private function listedFor(int $employeeId): array
    {
        $this->actingAsEmployee($employeeId);

        return collect(app(AccommodationController::class)->index()->getData(true)['data'])->pluck('id')->all();
    }

    public function test_a_ticket_lists_only_its_support_requests_that_the_viewer_may_open(): void
    {
        DB::table('auth_users')->insert(['employee_id' => self::OUTSIDER, 'email' => 'Olga@Example.test']);
        $this->shadowApprover('Olga@Example.test');
        $controller = app(AccommodationController::class);
        $byTicket   = function (int $employeeId, int $ticketId = self::TICKET) use ($controller) {
            $this->actingAsEmployee($employeeId);
            $response = $controller->byTicket($ticketId);
            $this->assertSame(200, $response->getStatusCode());

            return collect($response->getData(true)['data'])->pluck('id')->all();
        };

        $first  = $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null]);
        $second = $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null, 'items' => [$this->row(['start_date' => '2026-12-20', 'finish_date' => '2026-12-21'])]]);
        $draft  = $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null, 'items' => [$this->row(['start_date' => '2026-12-25', 'finish_date' => '2026-12-26'])]], [], false);
        $project = $this->makeRequest(['items' => [$this->row(['start_date' => '2026-12-28', 'finish_date' => '2026-12-29'])]]);

        $this->assertSame([$draft->id, $second->id, $first->id], $byTicket(self::REQUESTER), 'newest first; the maker sees the draft');
        $this->assertSame([$second->id, $first->id], $byTicket(self::APPROVER), 'a manager sees every request that was submitted');
        $this->assertSame([$second->id, $first->id], $byTicket(self::TRAVELER), 'so does someone on a row, but not the draft');
        $this->assertSame([], $byTicket(self::OUTSIDER), 'someone with no part in it sees nothing');
        $this->assertSame([], $byTicket(self::REQUESTER, self::CLOSED_TICKET), 'another ticket has none');
        $this->assertNotContains($project->id, $byTicket(self::REQUESTER), 'a project request never belongs to a ticket');

        $this->actingAsEmployee(self::REQUESTER);
        $row = $controller->byTicket(self::TICKET)->getData(true)['data'][0];
        foreach (['id', 'request_number', 'description', 'status', 'created_date', 'requester_name', 'items', 'to_emails', 'cc_emails', 'decided_by_name', 'email_status', 'notes'] as $key) {
            $this->assertArrayHasKey($key, $row, "the window on the ticket page needs {$key}");
        }
        $this->assertSame('Bandung', $row['items'][0]['destination']);
    }

    public function test_the_ticket_shortcut_only_offers_a_new_request_the_form_would_accept(): void
    {
        $controller = app(AccommodationController::class);
        $canCreate  = function (int $employeeId, int $ticketId) use ($controller): bool {
            $this->actingAsEmployee($employeeId);

            return (bool) $controller->byTicket($ticketId)->getData(true)['meta']['can_create'];
        };

        $this->assertTrue($canCreate(self::REQUESTER, self::TICKET), 'the lead of an open ticket may');
        $this->assertTrue($canCreate(99, self::TICKET), 'an administrator may for any open ticket');
        $this->assertFalse($canCreate(self::APPROVER, self::TICKET), 'someone who can only approve has no create function');
        $this->assertFalse($canCreate(self::REQUESTER, self::CLOSED_TICKET), 'not for a closed ticket');
        $this->assertFalse($canCreate(self::TRAVELER, self::TICKET), 'not without the create function');

        DB::table('ticket')->where('ticket_id', self::TICKET)->update(['ticket_lead_id' => self::TRAVELER]);
        $this->assertFalse($canCreate(self::REQUESTER, self::TICKET), 'not for a ticket that is not theirs');
        $this->assertTrue($canCreate(99, self::TICKET), 'an administrator still may');
        DB::table('ticket')->where('ticket_id', self::TICKET)->update(['is_hidden' => true]);
        $this->assertFalse($canCreate(99, self::TICKET), 'not for a hidden ticket');
    }

    public function test_the_ticket_picker_can_be_asked_for_one_ticket(): void
    {
        $controller = app(AccommodationController::class);
        $this->actingAsEmployee(self::REQUESTER);
        $ids = fn (array $query) => collect($controller->tickets(Request::create('/x', 'GET', $query))->getData(true)['data'])->pluck('id')->all();

        $this->assertSame([self::TICKET], $ids(['id' => self::TICKET]));
        $this->assertSame([], $ids(['id' => self::CLOSED_TICKET]), 'a closed ticket is never offered');
        $this->assertSame([], $ids(['id' => 99999]));
        $this->assertSame([self::TICKET], $ids(['id' => 'abc']), 'a bad id is ignored, the normal list applies');
    }

    public function test_the_list_shows_what_you_made_what_you_travel_on_and_what_is_addressed_to_you(): void
    {
        DB::table('auth_users')->insert(['employee_id' => self::OUTSIDER, 'email' => 'Olga@Example.test']);
        $this->shadowApprover('Olga@Example.test');
        $mine      = $this->makeRequest(); // the traveler is on its row
        $addressed = $this->makeRequest(['to_emails' => ['olga@example.test'], 'items' => [$this->row(['start_date' => '2026-12-20', 'finish_date' => '2026-12-21'])]]);
        $other     = $this->makeRequest(['to_emails' => ['nobody@example.test'], 'items' => [$this->row(['employee_id' => self::APPROVER, 'start_date' => '2026-12-25', 'finish_date' => '2026-12-26'])]]);
        $draft     = $this->makeRequest(['items' => [$this->row(['start_date' => '2026-12-28', 'finish_date' => '2026-12-29'])]], [], false);

        $this->assertEqualsCanonicalizing([$mine->id, $addressed->id, $other->id, $draft->id], $this->listedFor(self::REQUESTER), 'the maker sees everything they made, drafts included');
        $this->assertEqualsCanonicalizing([$mine->id, $addressed->id], $this->listedFor(self::TRAVELER), 'a member sees the requests with their name on a row, never a draft');
        $this->assertSame([$addressed->id], $this->listedFor(self::OUTSIDER), 'the address matches whatever the case');
        $this->assertEqualsCanonicalizing([$mine->id, $addressed->id, $other->id], $this->listedFor(self::APPROVER), 'a manager sees every submitted request, and is also on the third row');
        $this->assertEqualsCanonicalizing([$mine->id, $addressed->id, $other->id], $this->listedFor(99), 'an administrator always sees all, but not drafts');
    }

    public function test_a_member_and_an_addressee_can_open_the_request_and_nobody_else(): void
    {
        DB::table('employee_address')->insert(['employee_id' => self::OUTSIDER, 'email_work' => 'olga.work@example.test']);
        $this->shadowApprover('olga.work@example.test');
        $request    = $this->makeRequest(['to_emails' => ['olga.work@example.test']], [UploadedFile::fake()->create('voucher.pdf', 20, 'application/pdf')]);
        $fileId     = $request->attachments()->value('id');
        $controller = app(AccommodationController::class);

        foreach ([self::TRAVELER, self::OUTSIDER] as $who) {
            $this->actingAsEmployee($who);
            $this->assertSame(200, $controller->show($request->id)->getStatusCode());
            $this->assertSame(200, $controller->messages($request->id)->getStatusCode());
            $this->assertSame(200, $controller->attachment($request->id, $fileId)->getStatusCode());
        }

        $this->actingAsEmployee(self::APPROVER); // a manager, not on a row, not addressed
        $this->assertSame(200, $controller->show($request->id)->getStatusCode());

        DB::table('employee_address')->delete();
        $this->actingAsEmployee(self::OUTSIDER);
        $this->assertSame(403, $controller->show($request->id)->getStatusCode(), 'the address is no longer theirs');
    }

    public function test_people_on_the_rows_are_copied_in_cc_with_their_work_email(): void
    {
        DB::table('employee_address')->insert([
            ['employee_id' => self::TRAVELER, 'email_work' => 'Budi.Work@Example.test', 'email_personal' => 'budi.home@example.test', 'is_primary' => true],
            ['employee_id' => self::APPROVER, 'email_work' => 'andi@example.test', 'email_personal' => null, 'is_primary' => true],
            ['employee_id' => self::REQUESTER, 'email_work' => 'rina@example.test', 'email_personal' => null, 'is_primary' => true],
        ]);
        DB::table('auth_users')->insert(['employee_id' => self::OUTSIDER, 'email' => 'olga.login@example.test']); // no work email: the login one is used
        $this->shadowApprover('olga.login@example.test');

        $request = $this->makeRequest([
            'to_emails'  => ['andi@example.test'], // already addressed, so not copied again
            'cc_emails'  => ['manual@example.test'],
            'items'      => [
                $this->row(['employee_id' => self::TRAVELER]),
                $this->row(['employee_id' => self::APPROVER, 'start_date' => '2026-12-14', 'finish_date' => '2026-12-15']),
                $this->row(['employee_id' => self::REQUESTER, 'start_date' => '2026-12-16', 'finish_date' => '2026-12-17']),
                $this->row(['employee_id' => self::OUTSIDER, 'start_date' => '2026-12-18', 'finish_date' => '2026-12-19']),
            ],
        ]);

        $this->assertSame(['manual@example.test', 'budi.work@example.test', 'olga.login@example.test'], $request->cc_emails, 'the maker and the address already in To are left out');
    }

    public function test_a_member_already_in_bcc_stays_there_and_cc_never_passes_its_limit(): void
    {
        DB::table('employee_address')->insert([
            ['employee_id' => self::TRAVELER, 'email_work' => 'budi@example.test', 'is_primary' => true],
            ['employee_id' => self::APPROVER, 'email_work' => 'andi@example.test', 'is_primary' => true],
        ]);
        $request = $this->makeRequest([
            'bcc_emails' => ['budi@example.test'],
            'items'      => [$this->row(['employee_id' => self::TRAVELER]), $this->row(['employee_id' => self::APPROVER, 'start_date' => '2026-12-14', 'finish_date' => '2026-12-15'])],
        ]);
        $this->assertSame(['andi@example.test'], $request->cc_emails);
        $this->assertSame(['budi@example.test'], $request->bcc_emails);

        $full = array_map(fn ($i) => "c{$i}@example.test", range(1, AccommodationService::MAX_CC));
        $second = $this->makeRequest(['cc_emails' => $full, 'items' => [$this->row(['start_date' => '2026-12-20', 'finish_date' => '2026-12-21'])]]);
        $this->assertCount(AccommodationService::MAX_CC, $second->cc_emails);
        $this->assertNotContains('budi@example.test', $second->cc_emails);
    }

    public function test_a_draft_gets_the_copies_when_it_is_saved_and_the_options_carry_the_work_email(): void
    {
        DB::table('employee_address')->insert(['employee_id' => self::TRAVELER, 'email_work' => 'budi@example.test', 'is_primary' => true]);
        $draft = $this->makeRequest([], [], false);
        $this->assertSame(['budi@example.test'], $draft->cc_emails);

        $this->actingAsEmployee(self::REQUESTER);
        $options = app(AccommodationController::class)->options()->getData(true)['data'];
        $this->assertSame(self::REQUESTER, $options['me_id']);
        $traveller = collect($options['employees'])->firstWhere('id', self::TRAVELER);
        $this->assertSame('budi@example.test', $traveller['work_email']);
        $this->assertNull(collect($options['employees'])->firstWhere('id', self::APPROVER)['work_email']);
    }

    public function test_cc_and_bcc_addressees_see_the_request_but_cannot_decide(): void
    {
        DB::table('auth_users')->insert([
            ['employee_id' => self::OUTSIDER, 'email' => 'olga@example.test'],
            ['employee_id' => 14, 'email' => 'copy@example.test'],
        ]);
        DB::table('employee')->insert(['employee_id' => 14, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $request    = $this->makeRequest(['to_emails' => ['to@example.test'], 'cc_emails' => ['Olga@example.test'], 'bcc_emails' => ['copy@example.test']]);
        $controller = app(AccommodationController::class);

        foreach ([self::OUTSIDER, 14] as $who) {
            $this->assertSame([$request->id], $this->listedFor($who));
            $this->actingAsEmployee($who);
            $this->assertSame(200, $controller->show($request->id)->getStatusCode());
            $this->assertFalse($controller->show($request->id)->getData(true)['data']['can_decide']);
            $this->assertSame(403, $controller->decide(Request::create('/x', 'POST', ['decision' => 'approve']), $request->id)->getStatusCode());
        }
    }

    public function test_everyone_involved_is_notified_when_it_is_submitted_discussed_and_decided(): void
    {
        DB::table('auth_users')->insert([
            ['employee_id' => self::OUTSIDER, 'email' => 'olga@example.test'],
            ['employee_id' => 14, 'email' => 'copy@example.test'],
        ]);
        $this->shadowApprover('olga@example.test');
        DB::table('employee')->insert(['employee_id' => 14, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $request = $this->makeRequest(['to_emails' => ['olga@example.test'], 'cc_emails' => ['copy@example.test']]);
        $types   = fn (string $type, int $who) => DB::table('notifications')->where('type', $type)->where('employee_id', $who)->count();

        // Submitted: the addressee is asked to decide, the traveller (on a row) and the CC are told, the maker is not.
        $this->assertSame(1, $types('accommodation_submitted', self::OUTSIDER));
        $this->assertSame(1, $types('accommodation_info', self::TRAVELER));
        $this->assertSame(1, $types('accommodation_info', 14));
        $this->assertSame(0, DB::table('notifications')->where('employee_id', self::REQUESTER)->whereIn('type', ['accommodation_submitted', 'accommodation_info'])->count());

        // A message from the maker reaches everyone else, including managers, but not the writer.
        $this->postAs(self::REQUESTER, $request->id, ['type' => 'note', 'body' => 'Please check the dates']);
        foreach ([self::TRAVELER, self::OUTSIDER, 14, self::APPROVER] as $who) {
            $this->assertSame(1, $types('accommodation_message', $who), "employee {$who}");
        }
        $this->assertSame(0, $types('accommodation_message', self::REQUESTER));

        // A message from the traveller reaches the maker and the others, not the traveller.
        $this->postAs(self::TRAVELER, $request->id, ['type' => 'note', 'body' => 'Dates are fine']);
        $this->assertSame(1, $types('accommodation_message', self::REQUESTER));
        $this->assertSame(0, $types('accommodation_message', self::TRAVELER) - 1);

        // The decision tells the maker and the others, not the person who decided.
        $this->actingAsEmployee(self::OUTSIDER);
        app(AccommodationController::class)->decide(Request::create('/x', 'POST', ['decision' => 'approve']), $request->id);
        $this->assertSame(1, $types('accommodation_approved', self::REQUESTER));
        $this->assertSame(1, $types('accommodation_approved', self::TRAVELER));
        $this->assertSame(1, $types('accommodation_approved', 14));
        $this->assertSame(0, $types('accommodation_approved', self::OUTSIDER));
        $maker = DB::table('notifications')->where('type', 'accommodation_approved')->where('employee_id', self::REQUESTER)->value('preview');
        $other = DB::table('notifications')->where('type', 'accommodation_approved')->where('employee_id', self::TRAVELER)->value('preview');
        $this->assertStringStartsWith('Your accommodation request', $maker);
        $this->assertStringStartsWith('Accommodation request', $other);
    }

    public function test_the_addressee_can_approve_from_the_web_and_the_email_link_then_stops(): void
    {
        $this->freshHttp();
        Http::fake(['*' => Http::response('', 202)]);
        DB::table('auth_users')->insert(['employee_id' => self::OUTSIDER, 'email' => 'olga@example.test']);
        $this->shadowApprover('olga@example.test');
        $request    = $this->makeRequest(['to_emails' => ['olga@example.test']]);
        $token      = $this->tokenFromMail('olga@example.test');
        $controller = app(AccommodationController::class);

        $this->actingAsEmployee(self::OUTSIDER);
        $this->assertTrue($controller->show($request->id)->getData(true)['data']['can_decide']);

        $response = $controller->decide(Request::create('/x', 'POST', ['decision' => 'approve']), $request->id);
        $this->assertSame(200, $response->getStatusCode());
        $data = $response->getData(true)['data'];
        $this->assertSame('approved', $data['status']);
        $this->assertSame('Olga Outsider', $data['approved_by_name']);
        $this->assertSame('web', $data['decided_via']);
        $this->assertFalse($data['can_decide']);

        $event = DB::table('accommodation_messages')->where('kind', 'event')->where('body', 'approved the request.')->first();
        $this->assertSame(self::OUTSIDER, (int) $event->sender_id);
        $note = DB::table('notifications')->where('type', 'accommodation_approved')->where('employee_id', self::REQUESTER)->first();
        $this->assertStringContainsString('approved by Olga Outsider', $note->preview);

        // The email link only shows the result now, and the first decision stays.
        $this->expectException(AccommodationException::class);
        $this->service->decideByLink($token, 'reject', 'too late');
    }

    public function test_a_decision_emails_the_maker_and_everyone_involved_with_a_fixed_template(): void
    {
        $this->freshHttp();
        Http::fake(['*' => Http::response('', 202)]);
        DB::table('auth_users')->insert([
            ['employee_id' => self::REQUESTER, 'email' => 'rina@example.test'],
            ['employee_id' => self::TRAVELER, 'email' => 'budi@example.test'],
            ['employee_id' => self::OUTSIDER, 'email' => 'olga@example.test'],
        ]);
        $this->shadowApprover('olga@example.test');
        $request = $this->makeRequest(['to_emails' => ['olga@example.test'], 'cc_emails' => ['cc@example.test'], 'bcc_emails' => ['hidden@example.test']]);
        Http::fake(['*' => Http::response('', 202)]); // count only what follows

        $this->actingAsEmployee(self::OUTSIDER);
        app(AccommodationController::class)->decide(Request::create('/x', 'POST', ['decision' => 'approve']), $request->id);

        Http::assertSentCount(1);
        Http::assertSent(function (HttpRequest $http) {
            $m    = $http['message'];
            $body = $m['body']['content'];
            $addr = fn (string $key) => collect($m[$key] ?? [])->pluck('emailAddress.address')->sort()->values()->all();

            return str_starts_with($m['subject'], 'Re: [Accommodation Request] RA-') && !str_contains($m['subject'], 'Approved')
                && $addr('toRecipients') === ['budi@example.test', 'rina@example.test']
                && $addr('ccRecipients') === ['cc@example.test', 'olga@example.test']
                && $addr('bccRecipients') === ['hidden@example.test']
                && str_contains($body, 'Approved')
                && str_contains($body, 'By Olga Outsider')
                && str_contains($body, 'Regards,<br><strong>Olga Outsider</strong>')
                && !str_contains($body, '>Approve</a>')
                && !str_contains($body, '/accommodation/reply/');
        });
        $this->assertStringContainsString('Decision email (approved) sent to', DB::table('accommodation_messages')->where('kind', 'event')->orderByDesc('id')->value('body'));
    }

    public function test_a_rejection_and_a_cancellation_email_say_why_and_a_failed_email_keeps_the_decision(): void
    {
        $this->freshHttp();
        Http::fake(['*' => Http::response('', 202)]);
        DB::table('auth_users')->insert(['employee_id' => self::REQUESTER, 'email' => 'rina@example.test']);
        $this->shadowApprover('rina@example.test');
        $rejected = $this->makeRequest();
        $this->actingAsEmployee(self::APPROVER);
        app(AccommodationController::class)->decide(Request::create('/x', 'POST', ['decision' => 'reject', 'rejection_reason' => 'No budget left']), $rejected->id);
        Http::assertSent(fn (HttpRequest $http) => str_starts_with($http['message']['subject'], 'Re: [Accommodation Request]') && str_contains($http['message']['body']['content'], 'Rejected')
            && str_contains($http['message']['body']['content'], 'Reason:')
            && str_contains($http['message']['body']['content'], 'No budget left'));

        $cancelled = $this->makeRequest(['check_in' => '2026-12-30', 'check_out' => '2026-12-31']);
        $this->service->cancel($cancelled, self::REQUESTER, 'Trip moved');
        Http::assertSent(fn (HttpRequest $http) => str_starts_with($http['message']['subject'], 'Re: [Accommodation Request]') && str_contains($http['message']['body']['content'], 'Cancelled')
            && str_contains($http['message']['body']['content'], 'Trip moved'));

        // The decision stands even when the email is refused, and the conversation says so.
        $this->freshHttp();
        Http::fakeSequence()->push('', 202)->push('', 500);
        $third = $this->makeRequest(['check_in' => '2026-12-10', 'check_out' => '2026-12-12']);
        $this->actingAsEmployee(self::APPROVER);
        $response = app(AccommodationController::class)->decide(Request::create('/x', 'POST', ['decision' => 'approve']), $third->id);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('approved', DB::table('accommodation_requests')->where('id', $third->id)->value('status'));
        $this->assertStringContainsString('The decision email could not be sent', DB::table('accommodation_messages')->where('kind', 'event')->orderByDesc('id')->value('body'));
    }

    public function test_a_web_rejection_needs_a_reason_and_the_first_decision_is_final(): void
    {
        $request    = $this->makeRequest();
        $controller = app(AccommodationController::class);

        $this->actingAsEmployee(self::APPROVER); // a manager
        $this->assertSame(422, $controller->decide(Request::create('/x', 'POST', ['decision' => 'reject']), $request->id)->getStatusCode());

        $rejected = $controller->decide(Request::create('/x', 'POST', ['decision' => 'reject', 'rejection_reason' => 'No budget']), $request->id);
        $this->assertSame(200, $rejected->getStatusCode());
        $this->assertSame('rejected', $rejected->getData(true)['data']['status']);
        $this->assertSame('No budget', $rejected->getData(true)['data']['rejection_reason']);
        $this->assertNull($rejected->getData(true)['data']['approved_by_name']);

        $again = $controller->decide(Request::create('/x', 'POST', ['decision' => 'approve']), $request->id);
        $this->assertSame(422, $again->getStatusCode());
        $this->assertSame('rejected', DB::table('accommodation_requests')->where('id', $request->id)->value('status'));
    }

    public function test_only_the_addressee_or_a_manager_decides_and_never_the_maker(): void
    {
        $request    = $this->makeRequest();
        $controller = app(AccommodationController::class);
        $approve    = fn () => $controller->decide(Request::create('/x', 'POST', ['decision' => 'approve']), $request->id);

        $this->actingAsEmployee(self::TRAVELER); // on a row, but not addressed and not a manager
        $this->assertFalse($controller->show($request->id)->getData(true)['data']['can_decide']);
        $this->assertSame(403, $approve()->getStatusCode());

        $this->actingAsEmployee(self::OUTSIDER); // cannot even open it
        $this->assertSame(403, $approve()->getStatusCode());

        $this->actingAsEmployee(self::REQUESTER);
        $this->assertFalse($controller->show($request->id)->getData(true)['data']['can_decide']);
        $this->assertSame(403, $approve()->getStatusCode());
        $this->assertSame('submitted', DB::table('accommodation_requests')->where('id', $request->id)->value('status'));

        // A manager who made the request cannot approve it either.
        $own = $this->service->create(99, $this->bodyWith(['items' => [$this->row(['start_date' => '2026-12-20', 'finish_date' => '2026-12-21'])]]), [], true);
        $this->actingAsEmployee(99);
        $this->assertSame(403, $controller->decide(Request::create('/x', 'POST', ['decision' => 'approve']), $own->id)->getStatusCode());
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

        $this->actingAsEmployee(self::OUTSIDER);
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
    // ── Email safety: portal copy, links, replies, bounces, reminders ─────────

    public function test_every_email_is_marked_as_quoted_text_so_no_portal_copies_it_into_a_ticket_chat(): void
    {
        $request = $this->makeRequest(['cc_emails' => ['cc@example.test']]);
        $this->service->decideInApp($request->fresh(), self::APPROVER, true, 'approve');

        $mails = collect(Http::recorded()->all())->map(fn ($pair) => $pair[0]['message'] ?? null)->filter();
        $this->assertGreaterThanOrEqual(3, $mails->count(), 'the request, its copy and the decision email');
        foreach ($mails as $mail) {
            $content = $mail['body']['content'];
            $this->assertStringStartsWith('<div class="' . AccommodationMailer::NOT_FOR_COPYING . '">', $content);
            $this->assertSame('', trim(strip_tags(app(\App\Http\Controllers\EmailController::class)->extractReplyBodyPublic($content))),
                'nothing is left once quoted text is taken away');
        }
    }

    public function test_a_resend_that_fails_keeps_the_link_already_sent_working(): void
    {
        $request = $this->makeRequest();
        $old = $this->tokenFromMail();

        $this->freshHttp();
        Http::fake(['*' => Http::response(['error' => ['code' => 'ErrorInternal', 'message' => 'no']], 500)]);
        $this->assertSame('failed', $this->service->resend($request->fresh())->email_status);
        $this->assertNotNull($this->service->linkByToken($old), 'the approver still holds a working link');

        $this->freshHttp();
        Http::fake(['*' => Http::response('', 202)]);
        $this->assertSame('sent', $this->service->resend($request->fresh())->email_status);
        $this->assertNull($this->service->linkByToken($old), 'replaced once the new email is on its way');
        $this->assertNotNull($this->service->linkByToken($this->tokenFromMail()));
        $this->assertSame(1, DB::table('accommodation_reply_links')->count());
    }

    public function test_an_address_taken_off_to_loses_its_link_even_when_the_new_email_fails(): void
    {
        $request = $this->makeRequest();
        $old = $this->tokenFromMail();
        $this->shadowApprover('new@example.test');
        $this->freshHttp();
        Http::fake(['*' => Http::response('', 500)]);

        $this->service->resend($request->fresh(), ['new@example.test']);

        $this->assertNull($this->service->linkByToken($old), 'a wrong recipient must not keep a link');
    }

    public function test_the_maker_gets_a_copy_of_the_request_email_without_buttons(): void
    {
        DB::table('auth_users')->insert(['employee_id' => self::REQUESTER, 'email' => 'rina@example.test']);
        $this->makeRequest();

        $copy = collect(Http::recorded()->all())->map(fn ($pair) => $pair[0]['message'] ?? null)->filter()
            ->first(fn ($m) => $m['toRecipients'][0]['emailAddress']['address'] === 'rina@example.test');
        $this->assertNotNull($copy);
        $this->assertStringNotContainsString('/accommodation/reply/', $copy['body']['content']);
        $this->assertStringContainsString('copy for your information', $copy['body']['content']);
    }

    public function test_a_reply_is_matched_by_the_subject_or_by_the_email_it_answers_when_nothing_is_quoted(): void
    {
        $request = $this->makeRequest();
        DB::table('auth_users')->insert(['employee_id' => self::REQUESTER, 'email' => 'rina@example.test']);
        $plain = '<p>Fine by me</p>';

        $this->assertNull($this->service->recordEmailReply($plain, 'rina@example.test', 'Rina', $plain, '<r0@example.test>'));
        $bySubject = $this->service->recordEmailReply($plain, 'rina@example.test', 'Rina', $plain, '<r1@example.test>', 'RE: ' . AccommodationMailer::subject($request));
        $this->assertSame($request->id, $bySubject?->id);

        DB::table('accommodation_mail_ids')->insert(['accommodation_request_id' => $request->id, 'message_id' => '<sent-1@example.test>', 'kind' => 'request']);
        $byId = $this->service->recordEmailReply($plain, 'rina@example.test', 'Rina', $plain, '<r2@example.test>', 'RE: a ticket subject', ['<sent-1@example.test>']);
        $this->assertSame($request->id, $byId?->id);
        $this->assertTrue($this->service->answersStaffMail('<sent-1@example.test>'));
        $this->assertFalse($this->service->answersStaffMail('<something-else@example.test>'));

        // Our own email landing in the mailbox is not a reply.
        $this->assertNull($this->service->recordEmailReply($plain, 'sender@example.test', 'Us', $plain, '<r3@example.test>', AccommodationMailer::subject($request)));
    }

    public function test_a_bounce_that_names_an_address_resends_to_that_address_only(): void
    {
        $this->shadowApprover('two@example.test');
        $request = $this->makeRequest(['to_emails' => ['to@example.test', 'two@example.test']]);
        $keptHash = DB::table('accommodation_reply_links')->where('email', 'to@example.test')->value('token_hash');

        $this->service->markEmailBounced('<p>Your message to two@example.test could not be delivered.</p><p>To: two@example.test</p>',
            'Undeliverable: ' . AccommodationMailer::subject($request));

        $request->refresh();
        $this->assertSame('failed', $request->email_status);
        $this->assertStringContainsString('two@example.test', $request->email_error);

        $this->freshHttp();
        Http::fake(['*' => Http::response('', 202)]);
        $this->service->resend($request);

        $to = collect(Http::recorded()->all())->map(fn ($pair) => $pair[0]['message']['toRecipients'][0]['emailAddress']['address'] ?? null)->filter()->values()->all();
        $this->assertSame(['two@example.test'], $to);
        $this->assertSame($keptHash, DB::table('accommodation_reply_links')->where('email', 'to@example.test')->value('token_hash'), 'the good link is untouched');
    }

    public function test_a_bounced_chat_email_does_not_fail_the_request(): void
    {
        $request = $this->makeRequest();
        DB::table('accommodation_mail_ids')->insert(['accommodation_request_id' => $request->id, 'message_id' => '<chat-1@example.test>', 'kind' => 'chat']);

        $this->service->markEmailBounced('<p>Your message to to@example.test could not be delivered.</p>', 'Undeliverable', '<chat-1@example.test>');

        $this->assertSame('sent', $request->fresh()->email_status);
        $this->assertTrue(DB::table('accommodation_messages')->where('body', 'like', 'A chat email could not be delivered%')->exists());
    }

    public function test_approvers_are_reminded_once_after_three_days_and_once_before_the_link_expires(): void
    {
        $request = $this->makeRequest();
        $first = $this->tokenFromMail();
        $reminders = function (): array {
            Cache::put('password_setup.ms_graph_token', 'fake-token', 600); // the clock moves by days in this test
            $this->freshHttp();
            Http::fake(['*' => Http::response('', 202)]);
            $count = $this->service->remindWaiting();
            $subjects = collect(Http::recorded()->all())->map(fn ($pair) => $pair[0]['message']['subject'] ?? null)->filter()->values()->all();

            return [$count, $subjects];
        };

        $this->assertSame(0, $reminders()[0], 'too early');

        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00', 'Asia/Jakarta'));
        [$count, $subjects] = $reminders();
        $this->assertSame(1, $count);
        $this->assertStringStartsWith('Re: ', $subjects[0]);
        $this->assertNotNull($this->service->linkByToken($this->tokenFromMail()));
        $this->assertNotNull($this->service->linkByToken($first), 'the first link keeps working');
        $this->assertSame(0, $reminders()[0], 'only once');

        Carbon::setTestNow(Carbon::parse('2026-12-20 08:00:00', 'Asia/Jakarta')); // links end on 21 Dec 10:00
        $this->assertSame(1, $reminders()[0]);
        $this->assertSame(0, $reminders()[0]);

        Carbon::setTestNow(Carbon::parse('2026-12-23 08:00:00', 'Asia/Jakarta'));
        $this->assertSame(0, $reminders()[0], 'an expired link is left to the maker');
    }

    public function test_the_reminder_command_runs_and_is_scheduled_daily(): void
    {
        $this->artisan('accommodation:remind')->expectsOutput('Reminders sent: 0')->assertExitCode(0);
        $this->assertStringContainsString("Schedule::command('accommodation:remind')", file_get_contents(base_path('routes/console.php')));
    }

    public function test_in_the_app_the_email_goes_out_after_the_response(): void
    {
        config(['services.accommodation.send_after_response' => true]);
        $this->freshHttp();
        Http::fake(['*' => Http::response('', 202)]);

        $request = $this->makeRequest();

        $this->assertSame('pending', $request->email_status);
        Http::assertNothingSent();

        app()->terminate();

        $this->assertSame('sent', $request->fresh()->email_status);
        Http::assertSentCount(1);
    }

    public function test_a_colleagues_reply_in_the_ticket_conversation_stays_off_the_customer_chat(): void
    {
        config(['services.microsoft_graph.sender_email' => 'support@example.test']);
        Schema::create('customer_contact', function ($t) {
            $t->id();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('email_work')->nullable();
            $t->string('email_personal')->nullable();
        });
        // What the customer lookup of the inbox reads.
        Schema::table('customer', function ($t) {
            $t->string('type')->nullable();
            $t->string('domain')->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedBigInteger('parent_customer_id')->nullable();
        });
        Schema::table('auth_users', fn ($t) => $t->unsignedBigInteger('customer_id')->nullable());
        $this->giveTicketAnEmailThread();
        $this->fakeTicketThreadGraph();
        $request = $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null]);
        $this->assertTrue(DB::table('accommodation_mail_ids')->where('message_id', '<new@example.test>')->exists(), 'the Message-ID of the email is kept');

        $mail = [
            'id' => 'M9', 'subject' => 'RE: [JARVIES] #26070113 : Posting error',
            'from' => ['emailAddress' => ['address' => 'to@example.test', 'name' => 'Approver']],
            'ccRecipients' => [['emailAddress' => ['address' => 'finance@example.test', 'name' => 'Finance']]],
            'body' => ['contentType' => 'html', 'content' => '<p>The budget is too high</p>'],
            'internetMessageId' => '<reply-9@example.test>', 'conversationId' => 'CONV-1', 'hasAttachments' => false,
            'sentDateTime' => now()->toIso8601String(), 'receivedDateTime' => now()->toIso8601String(),
            'internetMessageHeaders' => [['name' => 'In-Reply-To', 'value' => '<new@example.test>']],
        ];
        Cache::put('graph.app_token.' . hash('sha256', '||'), 'fake-token', 600);
        $this->freshHttp();
        Http::fake(function ($http) use ($mail) {
            if ($http->method() === 'GET' && str_contains($http->url(), '/mailFolders/inbox/messages')) {
                return Http::response(['value' => [$mail]], 200);
            }

            return Http::response('', 200);
        });

        app(\App\Http\Controllers\EmailController::class)->processInbox(new \Illuminate\Http\Request());

        $saved = DB::table('ticket_message')->where('email_message_id', '<reply-9@example.test>')->first();
        $this->assertNotNull($saved, 'staff still see it on the ticket');
        $this->assertSame(1, (int) $saved->is_internal_note);
        $this->assertSame(1, DB::table('accommodation_messages')->where('email_message_id', '<reply-9@example.test>')->count());
    }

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

    public function test_to_takes_only_people_who_can_approve_while_cc_and_bcc_stay_open(): void
    {
        foreach (['someone@outside.test', 'olga@example.test'] as $address) {
            DB::table('auth_users')->updateOrInsert(['employee_id' => self::OUTSIDER], ['email' => 'olga@example.test']);
            try {
                $this->makeRequest(['to_emails' => ['to@example.test', $address]]);
                $this->fail("{$address} was accepted in To");
            } catch (AccommodationException $e) {
                $this->assertStringContainsString('To must be people who can approve', $e->getMessage());
                $this->assertStringContainsString($address, $e->getMessage());
            }
        }

        // The same people are fine in CC and BCC.
        $ok = $this->makeRequest(['to_emails' => ['to@example.test'], 'cc_emails' => ['someone@outside.test'], 'bcc_emails' => ['olga@example.test']]);
        $this->assertSame('submitted', $ok->status);

        // A draft is held to the same rule when it is submitted, and so is a changed To on resend; an unchanged one is left alone.
        $legacy = $this->makeRequest(['check_in' => '2026-12-20', 'check_out' => '2026-12-21']);
        $legacy->update(['to_emails' => ['old-outside@example.test']]);
        $this->service->resend($legacy->fresh());
        try {
            $this->service->resend($legacy->fresh(), ['another-outside@example.test']);
            $this->fail('a changed To with an outside address was accepted');
        } catch (AccommodationException $e) {
            $this->assertStringContainsString('To must be people who can approve', $e->getMessage());
        }
    }

    public function test_an_outside_address_that_is_not_on_the_request_cannot_be_emailed_from_the_chat(): void
    {
        $request = $this->makeRequest();
        $this->freshHttp();
        Http::fake(['*' => Http::response('', 202)]);

        $response = $this->postAs(self::REQUESTER, $request->id, ['type' => 'email', 'body' => 'Hi', 'to_emails' => ['stranger@elsewhere.test']]);
        $this->assertSame(422, $response->getStatusCode());
        Http::assertNothingSent();
    }

    public function test_a_person_on_a_row_cannot_decide_their_own_trip_and_an_approved_request_can_be_cancelled(): void
    {
        DB::table('auth_users')->insert(['employee_id' => self::TRAVELER, 'email' => 'traveler@example.test']);
        $this->shadowApprover('traveler@example.test');
        $request = $this->makeRequest(['to_emails' => ['traveler@example.test', 'to@example.test']]);
        $this->assertFalse($this->service->canDecide($request->fresh(), self::TRAVELER, false));

        $token = $this->tokenFromMail('traveler@example.test');
        try {
            $this->service->decideByLink($token, 'approve');
            $this->fail('the person the trip is for approved it');
        } catch (AccommodationException $e) {
            $this->assertStringContainsString('for you', $e->getMessage());
        }

        $this->service->decideByLink($this->tokenFromMail('to@example.test'), 'approve');
        $approved = $request->fresh();
        $this->assertSame('approved', $approved->status);

        $cancelled = $this->service->cancel($approved, self::REQUESTER, 'The trip is off');
        $this->assertSame('cancelled', $cancelled->status);
    }

    public function test_resend_after_a_half_failed_send_goes_only_to_the_addresses_that_did_not_get_it(): void
    {
        $this->freshHttp();
        Http::fakeSequence()
            ->push('', 202)                                                                        // first address gets it
            ->push(['error' => ['code' => 'ErrorInvalidRecipients', 'message' => 'bad']], 400)   // second does not
            ->push('', 202);                                                                       // the resend
        $request = $this->makeRequest(['to_emails' => ['one@example.test', 'two@example.test']]);
        $this->assertSame('failed', $request->email_status);
        $this->assertSame(['one@example.test'], $request->email_sent_to);
        $keptHash = DB::table('accommodation_reply_links')->where('email', 'one@example.test')->value('token_hash');

        $resent = $this->service->resend($request);
        $this->assertSame('sent', $resent->email_status);
        $this->assertSame($keptHash, DB::table('accommodation_reply_links')->where('email', 'one@example.test')->value('token_hash'), 'the link of the address that already got the email stays valid');
        Http::assertSentCount(3);
    }

    public function test_a_bounce_report_marks_the_request_as_failed_and_a_stranger_cannot_use_a_reference(): void
    {
        $request = $this->makeRequest();
        $this->assertSame('sent', $request->email_status);

        $this->assertNull($this->service->markEmailBounced('Nothing about us here'));
        $this->assertNotNull($this->service->markEmailBounced('Undeliverable: [Accommodation Request] ACC-' . $request->request_number));
        $this->assertSame('failed', $request->fresh()->email_status);
    }

    public function test_the_decision_link_is_built_from_the_configured_app_url_and_not_from_the_host_header(): void
    {
        config(['app.url' => 'https://eco.example.test']);
        $this->makeRequest();
        $this->tokenFromMail();
        $found = false;
        foreach (Http::recorded() as $pair) {
            $found = $found || str_contains((string) ($pair[0]['message']['body']['content'] ?? ''), 'https://eco.example.test/accommodation/reply/');
        }
        $this->assertTrue($found);
    }

    public function test_the_maker_cannot_decide_their_own_request_from_a_link_sent_to_their_own_address(): void
    {
        DB::table('auth_users')->insert(['employee_id' => self::REQUESTER, 'email' => 'maker@example.test']);
        $this->shadowApprover('maker@example.test');
        $request = $this->makeRequest(['to_emails' => ['maker@example.test']]);
        $token   = $this->tokenFromMail();

        // The web page already refuses the maker; the link must not be a way around that.
        try {
            $result = $this->service->decideByLink($token, 'approve');
            $this->fail('the maker approved their own request from the email link, status ' . $result->status);
        } catch (AccommodationException $e) {
            $this->assertStringContainsString('own request', $e->getMessage());
        }
        $this->assertSame('submitted', $request->fresh()->status);
    }
    // ── Ticket note, email replies, subject, copy ────────────────────────────────

    private function ticketNotes(): \Illuminate\Support\Collection
    {
        return DB::table('ticket_message')->where('ticket_id', self::TICKET)->where('is_internal_note', true)->orderBy('id')->get();
    }

    public function test_the_emails_of_a_support_request_show_in_the_ticket_chat_for_staff_only(): void
    {
        $request = $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null, 'cc_emails' => ['boss@example.test']]);
        $this->assertStringContainsString('Email: sent to to@example.test (CC boss@example.test).', $this->ticketNotes()->last()->message);
        // Without an email conversation the email still shows in the ticket as an email entry, just without Message-ID.
        $standalone = $this->ticketNotes()->last();
        $this->assertSame('email', $standalone->channel);
        $this->assertNull($standalone->email_message_id);
        $this->assertSame(['boss@example.test'], json_decode($standalone->cc_emails, true));
        $this->assertStringContainsString('has submitted', (string) $standalone->message_html, 'the email itself is the bubble');
        $this->assertStringNotContainsString('Open the request', (string) $standalone->message_html, 'no extra lines above the email');

        // Sending it again leaves its own note.
        $this->service->resend($request->fresh(), null, null, null, self::REQUESTER);
        $this->assertStringContainsString('the email was sent again by Rina Requester', $this->ticketNotes()->last()->message);
        $this->assertStringContainsString('Email: sent to to@example.test', $this->ticketNotes()->last()->message);

        // A message sent by email from the request shows with the words that were sent.
        $this->freshHttp();
        Http::fake(['*' => Http::response('', 202)]);
        $this->service->postEmailMessage($request->fresh(), self::REQUESTER, 'Rina Requester', "Please book the early flight\nThank you", null, null, null, null);
        $last = $this->ticketNotes()->last();
        $this->assertStringContainsString('email from Rina Requester to to@example.test', $last->message);
        $this->assertStringContainsString('Please book the early flight', $last->message);
        $this->assertStringContainsString('Thank you', $last->message);

        $this->assertSame(0, DB::table('ticket_message')->where('ticket_id', self::TICKET)->where('is_internal_note', false)->count(), 'never a customer-visible message');
        $this->assertSame(3, $this->ticketNotes()->count());

        // An email that fails leaves no note and a project request never touches a ticket.
        $before = $this->ticketNotes()->count();
        $project = $this->makeRequest(['check_in' => '2026-12-28', 'check_out' => '2026-12-29']);
        $this->service->postEmailMessage($project, self::REQUESTER, 'Rina Requester', 'Hello', null, null, null, null);
        $this->assertSame($before, $this->ticketNotes()->count());
    }

    public function test_a_support_request_leaves_an_internal_note_on_its_ticket_when_submitted_and_at_each_decision(): void
    {
        $first = $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null, 'description' => 'Site visit']);
        $notes = $this->ticketNotes();
        $this->assertCount(1, $notes);
        $this->assertStringContainsString("{$first->number()} submitted by Rina Requester", $notes[0]->message);
        $this->assertStringContainsString('Description: Site visit', $notes[0]->message);
        $this->assertStringContainsString('Rows: 1', $notes[0]->message);
        $this->assertStringContainsString('Status: Submitted', $notes[0]->message);
        $this->assertStringContainsString($first->request_number, $notes[0]->message_html, 'the bubble is the email as sent');
        $this->assertSame('employee', $notes[0]->sender_type);
        $this->assertSame(self::REQUESTER, (int) $notes[0]->sender_id);

        $this->service->decideInApp($first, self::APPROVER, true, 'approve');
        $this->assertStringContainsString('approved by Andi Approver', $this->ticketNotes()->last()->message);
        $this->assertStringContainsString('Status: Approved', $this->ticketNotes()->last()->message);

        $second = $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null,
            'check_in' => '2026-12-20', 'check_out' => '2026-12-22']);
        $this->service->decideInApp($second, self::APPROVER, true, 'reject', 'No budget');
        $this->assertStringContainsString('rejected by Andi Approver', $this->ticketNotes()->last()->message);
        $this->assertStringContainsString('Reason: No budget', $this->ticketNotes()->last()->message);

        $third = $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null,
            'check_in' => '2026-12-25', 'check_out' => '2026-12-27']);
        $this->service->cancel($third, self::REQUESTER, 'Trip postponed');
        $this->assertStringContainsString('cancelled by Rina Requester', $this->ticketNotes()->last()->message);
        $this->assertStringContainsString('Status: Cancelled', $this->ticketNotes()->last()->message);

        $this->assertCount(6, $this->ticketNotes(), '3 submitted, then approved, rejected and cancelled');
        $this->assertSame(0, DB::table('ticket_message')->where('ticket_id', self::TICKET)->where('is_internal_note', false)->count(), 'never a customer-visible message');
    }

    public function test_a_decision_from_the_email_link_leaves_a_system_note_and_a_project_request_leaves_none(): void
    {
        $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null]);
        $this->service->decideByLink($this->tokenFromMail(), 'approve');
        $last = $this->ticketNotes()->last();
        $this->assertStringContainsString('Status: Approved', $last->message);

        $before = DB::table('ticket_message')->count();
        $this->makeRequest(['check_in' => '2026-12-28', 'check_out' => '2026-12-29']);
        $this->assertSame($before, DB::table('ticket_message')->count(), 'a project request has no ticket');
    }

    public function test_a_failing_ticket_note_never_undoes_the_request(): void
    {
        Schema::drop('ticket_message');
        $request = $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null]);
        $this->assertSame('submitted', $request->status);
    }

    public function test_a_separate_email_of_a_support_request_is_named_after_its_ticket(): void
    {
        Cache::put('graph.app_token.' . hash('sha256', '||'), 'fake-token', 600);
        $this->freshHttp();
        Http::fake(['*' => Http::response('', 202)]);

        $request = $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null]);
        $subject = 'Accommodation Ticket - TKT-0001 - Printer is down - ' . $request->number();
        $this->assertSame($subject, AccommodationMailer::subject($request));
        Http::assertSent(fn (HttpRequest $http) => str_contains($http->url(), '/sendMail')
            && $http['message']['subject'] === $subject);

        $this->service->cancel($request, self::REQUESTER, 'Postponed');
        Http::assertSent(fn (HttpRequest $http) => ($http['message']['subject'] ?? '') === 'Re: ' . $subject);
    }

    public function test_every_accommodation_email_carries_its_reference(): void
    {
        $request = $this->makeRequest();
        $this->assertSame($request->number(), AccommodationMailer::reference($request));
        $this->assertStringContainsString($request->number(), AccommodationMailer::body($request));
        $this->assertStringContainsString($request->number(), AccommodationMailer::body($request, null, null, null, false, null, ['label' => 'Approved', 'tone' => 'ok', 'by' => 'X', 'at' => 'now', 'reason' => null]));
    }

    private function replyMail(AccommodationRequest $request, string $from = 'olga@example.test', string $written = '<p>Hotel is fully booked</p>', ?string $id = '<reply-1@example.test>'): ?AccommodationRequest
    {
        $raw = $written . '<hr><p>From: support</p><p>Accommodation Request ' . $request->number() . '</p><p>Reference: ACC-' . $request->request_number . '</p>';

        return $this->service->recordEmailReply($raw, $from, 'Olga O.', $written, $id);
    }

    public function test_an_email_reply_from_someone_on_the_request_enters_its_conversation(): void
    {
        DB::table('auth_users')->insert(['employee_id' => self::OUTSIDER, 'email' => 'olga@example.test']);
        $this->shadowApprover('olga@example.test');
        $request = $this->makeRequest(['to_emails' => ['olga@example.test']]);

        $this->assertNotNull($this->replyMail($request));

        $message = DB::table('accommodation_messages')->where('email_message_id', '<reply-1@example.test>')->first();
        $this->assertSame('message', $message->kind);
        $this->assertSame('Hotel is fully booked', $message->body);
        $this->assertSame('olga@example.test', $message->sender_email);
        $this->assertSame(self::OUTSIDER, (int) $message->sender_id, 'a known employee is shown by account');
        $this->assertSame(1, DB::table('notifications')->where('type', 'accommodation_message')->where('employee_id', self::REQUESTER)->count());
        $this->assertSame(0, DB::table('notifications')->where('type', 'accommodation_message')->where('employee_id', self::OUTSIDER)->count(), 'not the writer');

        // The page shows it with the sender's name.
        $this->actingAsEmployee(self::REQUESTER);
        $shown = collect(app(AccommodationController::class)->messages($request->id)->getData()->data)->firstWhere('id', $message->id);
        $this->assertSame('Hotel is fully booked', $shown->body);
        $this->assertSame('Olga Outsider', $shown->sender_name);
        $this->assertFalse($shown->is_mine);
    }

    public function test_an_email_reply_from_an_address_that_is_not_an_employee_keeps_the_name_on_the_email(): void
    {
        $request = $this->makeRequest(['cc_emails' => ['hotel@vendor.test']]); // an outside party on CC
        $this->assertNotNull($this->replyMail($request, 'hotel@vendor.test'));

        $this->actingAsEmployee(self::REQUESTER);
        $shown = collect(app(AccommodationController::class)->messages($request->id)->getData()->data)->last();
        $this->assertSame('Olga O.', $shown->sender_name);
    }

    public function test_an_email_reply_is_added_once_and_only_when_it_belongs_to_the_request(): void
    {
        DB::table('auth_users')->insert(['employee_id' => self::OUTSIDER, 'email' => 'olga@example.test']);
        $this->shadowApprover('olga@example.test');
        $request = $this->makeRequest(['to_emails' => ['olga@example.test']]);

        $this->replyMail($request);
        $this->replyMail($request); // the inbox is read again
        $this->assertSame(1, DB::table('accommodation_messages')->where('email_message_id', '<reply-1@example.test>')->count());

        $count = DB::table('accommodation_messages')->count();
        $this->assertNull($this->replyMail($request, 'stranger@evil.test', '<p>Spam</p>', '<s@x>'), 'a stranger who writes the reference is ignored');
        $this->assertNull($this->service->recordEmailReply('<p>No reference here</p>', 'olga@example.test', 'Olga', '<p>No reference here</p>', '<n@x>'));
        $this->assertNull($this->service->recordEmailReply('Hello ACC-9999999', 'olga@example.test', 'Olga', '<p>Hello</p>', '<u@x>'), 'unknown number');
        $this->assertNull($this->replyMail($request, 'olga@example.test', '<p> </p>', '<e@x>'), 'nothing written');
        $this->assertSame($count, DB::table('accommodation_messages')->count());
    }

    // ── decision email that failed or bounced, and replies through the relay ──

    public function test_a_bounced_decision_email_can_be_sent_again_and_the_decision_stands(): void
    {
        $request = $this->makeRequest();
        $this->service->decideByLink($this->tokenFromMail(), 'approve');
        $links = DB::table('accommodation_reply_links')->pluck('token_hash')->all();

        $this->assertNotNull($this->service->markEmailBounced('Undeliverable ACC-' . $request->request_number));
        $this->assertSame('failed', $request->fresh()->email_status);
        $this->actingAsEmployee(self::REQUESTER);
        $this->assertTrue(app(AccommodationController::class)->show($request->id)->getData()->data->can_resend);

        $this->freshHttp();
        Http::fake(['*' => Http::response('', 202)]);
        $response = app(AccommodationController::class)->resend(Request::create('/x', 'POST', []), $request->id);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('The decision email was sent again.', $response->getData()->message);
        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $http) => str_starts_with($http['message']['subject'], 'Re: ')
            && str_contains($http['message']['body']['content'], 'Approved')
            && !str_contains($http['message']['body']['content'], '/accommodation/reply/'));
        $after = $request->fresh();
        $this->assertSame('approved', $after->status);
        $this->assertSame('sent', $after->email_status);
        $this->assertNull($after->email_error);
        $this->assertSame($links, DB::table('accommodation_reply_links')->pluck('token_hash')->all(), 'no new decision links');
        $this->assertFalse($response->getData()->data->can_resend, 'delivered, so no second send');
    }

    public function test_a_decision_email_graph_refuses_is_marked_failed_and_can_be_sent_again(): void
    {
        $request = $this->makeRequest();
        $this->freshHttp();
        Http::fakeSequence()
            ->push(['error' => ['code' => 'ErrorInvalidRecipients', 'message' => 'bad']], 400)
            ->push('', 202);

        $this->service->cancel($request->fresh(), self::REQUESTER, 'The trip is off');

        $failed = $request->fresh();
        $this->assertSame('cancelled', $failed->status);
        $this->assertSame('failed', $failed->email_status);
        $this->assertStringContainsString('ErrorInvalidRecipients', $failed->email_error);
        $this->assertTrue($this->service->canResend($failed));

        $resent = $this->service->resend($failed, null, null, null, self::REQUESTER);

        $this->assertSame('sent', $resent->email_status);
        $this->assertSame('cancelled', $resent->status);
        $this->assertContains('sent the decision email again.', DB::table('accommodation_messages')->where('kind', 'event')->pluck('body')->all());
    }

    public function test_the_email_relay_puts_a_reply_in_the_conversation_without_the_quoted_decision_link(): void
    {
        config(['services.inbound_email.dedup' => false, 'services.inbound_email.mailboxes' => []]);
        DB::table('auth_users')->insert(['employee_id' => self::OUTSIDER, 'email' => 'olga@example.test']);
        $this->shadowApprover('olga@example.test');
        $request = $this->makeRequest(['to_emails' => ['olga@example.test']]);
        $link = 'https://eco.example.test/accommodation/reply/' . str_repeat('a', 48) . '?choice=approve';

        $response = app(\App\Http\Controllers\InboundEmailController::class)->store(
            Request::create('/api/inbound/email', 'POST', [
                'from_email'          => 'olga@example.test',
                'from_name'           => 'Olga',
                'subject'             => 'RE: Accommodation',
                'body_text'           => "Please move it to the 11th.\n\nFrom: support\nOpen this: {$link}\nReference: ACC-{$request->request_number}",
                'internet_message_id' => '<relay-1@example.test>',
            ]),
            app(\App\Services\StagingTicketService::class),
            app(\App\Http\Controllers\EmailController::class)
        );

        $this->assertSame('accommodation_reply', $response->getData()->status);
        $this->assertSame($request->number(), $response->getData()->request_number);
        $message = DB::table('accommodation_messages')->where('email_message_id', '<relay-1@example.test>')->first();
        $this->assertSame((int) $request->id, (int) $message->accommodation_request_id);
        $this->assertStringContainsString('Please move it to the 11th.', $message->body);
        $this->assertStringContainsString('[decision link removed]', $message->body);
        $this->assertStringNotContainsString('accommodation/reply', $message->body . $message->body_html);
    }

    public function test_decision_links_are_removed_also_when_a_mail_scanner_rewrote_them(): void
    {
        $safe = 'https://eur01.safelinks.protection.outlook.com/?url=https%3A%2F%2Feco.test%2Faccommodation%2Freply%2Fabc123&data=x';
        $out  = AccommodationService::withoutDecisionLinks('<p>Hi <a href="' . $safe . '">here</a> and https://eco.test/accommodation/12</p>');

        $this->assertStringNotContainsString('abc123', $out);
        $this->assertStringContainsString('https://eco.test/accommodation/12', $out, 'the link to the request page stays');
    }

    // ── approval note, internal note on the ticket, emails with the old number ──

    public function test_approving_can_carry_a_note_that_reaches_the_maker_the_email_and_the_history(): void
    {
        $request = $this->makeRequest();
        $this->freshHttp();
        Http::fake(['*' => Http::response('', 202)]);
        $this->actingAsEmployee(self::APPROVER);

        $response = app(AccommodationController::class)->decide(
            Request::create('/x', 'POST', ['decision' => 'approve', 'note' => '  Book the morning flight  ']), $request->id
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('Book the morning flight', $request->fresh()->approval_note);
        $this->assertNull($request->fresh()->rejection_reason);
        $this->assertSame('Book the morning flight', $response->getData()->data->approval_note);
        $this->assertStringContainsString('Note: Book the morning flight', DB::table('notifications')->where('type', 'accommodation_approved')->value('preview'));
        $this->assertContains('approved the request. Note: Book the morning flight', DB::table('accommodation_messages')->where('kind', 'event')->pluck('body')->all());
        Http::assertSent(fn (HttpRequest $http) => str_contains($http['message']['body']['content'], '<strong>Note:</strong> Book the morning flight'));

        // Cancelling later keeps the note: it belongs to the approval, not to the cancellation.
        $this->service->cancel($request->fresh(), self::REQUESTER, 'Trip is off');
        $this->assertSame('Book the morning flight', $request->fresh()->approval_note);
    }

    public function test_the_note_is_optional_limited_and_also_works_from_the_email_link(): void
    {
        $first = $this->makeRequest();
        $this->service->decideByLink($this->tokenFromMail(), 'approve');
        $this->assertNull($first->fresh()->approval_note);

        $second = $this->makeRequest(['check_in' => '2026-12-20', 'check_out' => '2026-12-21']);
        $token  = $this->tokenFromMail();
        try {
            $this->service->decideByLink($token, 'approve', str_repeat('a', 1001));
            $this->fail('a note over the limit was accepted');
        } catch (AccommodationException $e) {
            $this->assertStringContainsString('note can hold at most 1000', $e->getMessage());
        }
        $page = app(\App\Http\Controllers\AccommodationDecisionController::class);
        $page->decide(Request::create('/x', 'POST', ['decision' => 'approve', 'reason' => 'Use the city hotel']), $token);

        $this->assertSame('approved', $second->fresh()->status);
        $this->assertSame('Use the city hotel', $second->fresh()->approval_note);
        $this->assertNull($second->fresh()->rejection_reason);
    }

    public function test_an_internal_note_of_a_support_request_is_also_on_the_ticket_and_follows_edit_and_delete(): void
    {
        $request = $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null]);
        $before  = count($this->ticketNotes());

        $note = $this->service->postMessage($request->fresh(), self::REQUESTER, '', '<p>Hotel needs <strong>late</strong> check in</p>', 'note');

        $notes = $this->ticketNotes();
        $this->assertCount($before + 1, $notes);
        $copy = DB::table('ticket_message')->where('id', $note->fresh()->ticket_message_id)->first();
        $this->assertSame(self::TICKET, (int) $copy->ticket_id);
        $this->assertSame(1, (int) $copy->is_internal_note, 'staff only, never the customer');
        $this->assertSame(self::REQUESTER, (int) $copy->sender_id);
        $this->assertStringContainsString('Hotel needs late check in', $copy->message);
        $this->assertStringContainsString($request->number(), $copy->message);
        $this->assertStringContainsString('<strong>late</strong>', $copy->message_html);

        $this->service->editNote($request->fresh(), $note->id, self::REQUESTER, 'Hotel needs early check in', null);
        $edited = DB::table('ticket_message')->where('id', $copy->id)->first();
        $this->assertStringContainsString('early check in', $edited->message);
        $this->assertNotNull($edited->edited_at);

        $this->service->deleteNote($request->fresh(), $note->id, self::REQUESTER, false);
        $this->assertSame(1, (int) DB::table('ticket_message')->where('id', $copy->id)->value('is_deleted'));
    }

    public function test_a_chat_message_and_a_project_note_are_not_copied_to_a_ticket(): void
    {
        $support = $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null]);
        $before  = count($this->ticketNotes());
        $this->service->postMessage($support->fresh(), self::REQUESTER, 'Just chatting');
        $this->assertCount($before, $this->ticketNotes());

        $project = $this->makeRequest(['check_in' => '2026-12-20', 'check_out' => '2026-12-21']);
        $this->service->postMessage($project->fresh(), self::REQUESTER, 'Project note', null, 'note');
        $this->assertCount($before, $this->ticketNotes());
    }

    public function test_replies_and_bounces_for_emails_sent_with_the_old_number_still_find_the_request(): void
    {
        $request = $this->makeRequest();
        DB::table('accommodation_requests')->where('id', $request->id)->update(['legacy_number' => 2600007]);

        $this->assertSame($request->id, $this->service->markEmailBounced('Undeliverable ACC-2600007')?->id);
        $this->assertSame($request->id, $this->service->markEmailBounced('Undeliverable ' . $request->number())?->id);
        $this->assertNull($this->service->markEmailBounced('RA-2600007 is not a reference'));
    }

    public function test_old_numbers_are_renumbered_per_month_and_can_be_restored(): void
    {
        $make = fn (int $number, string $at) => DB::table('accommodation_requests')->insertGetId([
            'request_number' => $number, 'requester_id' => self::REQUESTER, 'type' => 'project', 'description' => 'x',
            'status' => 'draft', 'email_status' => 'pending', 'to_emails' => '["to@example.test"]', 'created_at' => $at, 'updated_at' => $at,
        ]);
        $a = $make(2600001, '2026-11-03 10:00:00');
        $b = $make(2600002, '2026-12-01 10:00:00');
        $c = $make(2600003, '2026-12-02 10:00:00');
        $number = fn (int $id) => (int) DB::table('accommodation_requests')->where('id', $id)->value('request_number');

        $migration = require database_path('migrations/2026_12_16_000003_renumber_accommodation_requests_to_ra_format.php');
        $migration->up();

        $this->assertSame([26110001, 26120001, 26120002], [$number($a), $number($b), $number($c)]);
        $this->assertSame(2600003, (int) DB::table('accommodation_requests')->where('id', $c)->value('legacy_number'));
        $migration->up(); // a second run changes nothing
        $this->assertSame(26120002, $number($c));

        $migration->down();
        $this->assertSame([2600001, 2600002, 2600003], [$number($a), $number($b), $number($c)]);
    }

    public function test_cancelling_an_approved_request_adds_a_bubble_and_leaves_the_approval_one_as_sent(): void
    {
        $request = $this->makeRequest();
        $this->actingAsEmployee(self::APPROVER);
        app(AccommodationController::class)->decide(Request::create('/x', 'POST', ['decision' => 'approve', 'note' => 'Morning flight']), $request->id);
        $this->service->cancel($request->fresh(), self::REQUESTER, 'Trip is off');

        $check = function (string $how) use ($request) {
            $this->actingAsEmployee(self::APPROVER);
            $bubbles = collect(app(AccommodationController::class)->messages($request->id)->getData()->data)
                ->filter(fn ($m) => $m->kind === 'event' && str_starts_with($m->body, 'Decision email ('))->values();

            $this->assertCount(2, $bubbles, $how);
            [$approved, $cancelled] = [$bubbles[0]->email, $bubbles[1]->email];
            $this->assertStringContainsString('>Approved</p>', $approved->html, $how);
            $this->assertStringContainsString('Morning flight', $approved->html, $how);
            $this->assertStringNotContainsString('Trip is off', $approved->html, $how);
            $this->assertSame('Andi Approver', $approved->sender_name, $how);
            $this->assertTrue($approved->is_mine, $how);
            $this->assertStringContainsString('>Cancelled</p>', $cancelled->html, $how);
            $this->assertStringContainsString('Trip is off', $cancelled->html, $how);
            $this->assertSame('Rina Requester', $cancelled->sender_name, $how);
            $this->assertFalse($cancelled->is_mine, $how);
        };
        $check('kept with the event');

        // Emails sent before the outcome was kept are worked out from the history.
        foreach (DB::table('accommodation_messages')->where('body', 'like', 'Decision email (%')->get() as $event) {
            $recipients = json_decode($event->recipients, true);
            unset($recipients['outcome']);
            DB::table('accommodation_messages')->where('id', $event->id)->update(['recipients' => json_encode($recipients)]);
        }
        $check('worked out from the history');
    }

    public function test_an_old_approval_from_the_email_link_is_also_worked_out_after_a_cancel(): void
    {
        $request = $this->makeRequest();
        $this->service->decideByLink($this->tokenFromMail(), 'approve');
        $this->service->cancel($request->fresh(), self::REQUESTER, 'Trip is off');
        DB::table('accommodation_messages')->where('body', 'like', 'Decision email (%')->update(['recipients' => null]);

        $event = \App\Models\AccommodationMessage::where('body', 'like', 'Decision email (approved)%')->firstOrFail();
        $sent  = $this->service->sentOutcome($request->fresh(), $event);

        $this->assertSame('Approved', $sent['label']);
        $this->assertSame('Approver 0', $sent['by'], 'the employee behind to@example.test');
        $this->assertNull($sent['reason']);
        $this->assertNull($sent['by_id']);
    }

    public function test_a_reply_to_a_draft_is_ignored(): void
    {
        DB::table('auth_users')->insert(['employee_id' => self::OUTSIDER, 'email' => 'olga@example.test']);
        $this->shadowApprover('olga@example.test');
        $draft = $this->makeRequest(['to_emails' => ['olga@example.test']], [], false);
        $this->assertNull($this->replyMail($draft));
    }

    public function test_the_inbox_poll_puts_a_reply_to_a_project_request_in_the_conversation_and_not_in_a_new_ticket(): void
    {
        DB::table('auth_users')->insert(['employee_id' => self::OUTSIDER, 'email' => 'olga@example.test']);
        $this->shadowApprover('olga@example.test');
        config(['services.microsoft_graph.sender_email' => 'support@example.test']);
        $request = $this->makeRequest(['to_emails' => ['olga@example.test']]);

        Cache::put('graph.app_token.' . hash('sha256', '||'), 'fake-token', 600);
        $this->freshHttp();
        $mail = [
            'id' => 'M1', 'subject' => 'RE: [Accommodation Request] ' . $request->number() . ' Kick off project',
            'from' => ['emailAddress' => ['address' => 'olga@example.test', 'name' => 'Olga']],
            'body' => ['contentType' => 'html', 'content' => '<p>Booked for 10 Dec</p><div>On Monday support wrote:<br>Reference: ACC-' . $request->request_number . '</div>'],
            'internetMessageId' => '<olga-1@example.test>', 'conversationId' => null, 'hasAttachments' => false,
            'sentDateTime' => now()->toIso8601String(), 'receivedDateTime' => now()->toIso8601String(),
            'internetMessageHeaders' => [],
        ];
        Http::fake(function ($http) use ($mail) {
            if ($http->method() === 'GET' && str_contains($http->url(), '/mailFolders/inbox/messages')) {
                return Http::response(['value' => [$mail]], 200);
            }

            return Http::response('', 200);
        });

        app(\App\Http\Controllers\EmailController::class)->processInbox(new \Illuminate\Http\Request());

        $this->assertSame(1, DB::table('accommodation_messages')->where('email_message_id', '<olga-1@example.test>')->count());
        Http::assertSent(fn (HttpRequest $http) => $http->method() === 'PATCH' && str_contains($http->url(), '/messages/M1') && $http['isRead'] === true);
    }

    public function test_a_rejected_or_cancelled_request_can_be_copied_by_its_maker_only(): void
    {
        $controller = app(AccommodationController::class);
        $rejected  = $this->makeRequest();
        $this->service->decideInApp($rejected, self::APPROVER, true, 'reject', 'No budget');
        $cancelled = $this->makeRequest(['check_in' => '2026-12-20', 'check_out' => '2026-12-22']);
        $this->service->cancel($cancelled, self::REQUESTER, 'Postponed');
        $open = $this->makeRequest(['check_in' => '2026-12-25', 'check_out' => '2026-12-27']);
        $approved = $this->makeRequest(['check_in' => '2027-01-05', 'check_out' => '2027-01-07']);
        $this->service->decideInApp($approved, self::APPROVER, true, 'approve');

        $this->actingAsEmployee(self::REQUESTER);
        $flags = collect($controller->index()->getData()->data)->mapWithKeys(fn ($r) => [$r->id => $r->can_copy]);
        $this->assertTrue($flags[$rejected->id]);
        $this->assertTrue($flags[$cancelled->id]);
        $this->assertFalse($flags[$open->id], 'still waiting for a decision');
        $this->assertFalse($flags[$approved->id], 'an approved request is kept as it is');

        $this->actingAsEmployee(self::APPROVER);
        $flags = collect($controller->index()->getData()->data)->mapWithKeys(fn ($r) => [$r->id => $r->can_copy]);
        $this->assertFalse($flags[$rejected->id], 'a manager did not make it, so a copy would not be theirs');
    }

    public function test_the_copy_button_and_form_are_wired(): void
    {
        $show = file_get_contents(public_path('js/accommodation-show.js'));
        $list = file_get_contents(public_path('js/accommodation.js'));
        $view = file_get_contents(resource_path('views/accommodation/show.blade.php'));

        $this->assertStringContainsString('id="adCopyBtn"', $view);
        $this->assertStringContainsString("accToggle('adCopyBtn', !!r?.can_copy)", $show);
        $this->assertStringContainsString("'adCopyBtn'", $show, 'disabled while another action runs');
        $this->assertStringContainsString('/accommodation?copy=', $show);
        $this->assertStringContainsString("params.get('copy')", $list);
        $this->assertMatchesRegularExpression('/async function copyAcc\(id\)[\s\S]*accEditing = null|async function copyAcc\(id\)[\s\S]*openAccModal\(\)/', $list);
    }

    // ── Support requests join the ticket's email conversation ────────────────────

    /** Fake Graph for the reply flow of the ticket's thread. Answers by URL, so the order of calls does not matter. */
    private function fakeTicketThreadGraph(int $sendStatus = 202): void
    {
        Cache::put('graph.app_token.' . hash('sha256', '||'), 'fake-token', 600);
        $this->freshHttp();
        Http::fake(function ($request) use ($sendStatus) {
            $url = $request->url();
            $get = $request->method() === 'GET';
            if (str_contains($url, '/sendMail')) {
                return Http::response('', 202);
            }
            if ($get && str_contains($url, '/mailFolders/SentItems/messages')) {
                return Http::response(['value' => [['id' => 'SENT1', 'internetMessageId' => '<new@example.test>', 'conversationId' => 'CONV-1']]], 200);
            }
            if ($get && str_contains($url, '/messages/DRAFT1')) {
                return Http::response(['internetMessageId' => '<new@example.test>', 'conversationId' => 'CONV-1'], 200);
            }
            if ($get && str_contains($url, '/messages')) {
                return Http::response(['value' => [['id' => 'ORIG1', 'conversationId' => 'CONV-1']]], 200);
            }
            if (str_contains($url, '/createReply')) {
                return Http::response(['id' => 'DRAFT1', 'conversationId' => 'CONV-1', 'subject' => 'RE: [JARVIES] #26070113 : Posting error'], 201);
            }
            if (str_contains($url, '/DRAFT1/send')) {
                return $sendStatus >= 400
                    ? Http::response(['error' => ['code' => 'ErrorInvalidRecipients', 'message' => 'bad']], $sendStatus)
                    : Http::response('', 202);
            }

            return Http::response([], 200);
        });
    }

    private function giveTicketAnEmailThread(): void
    {
        DB::table('ticket')->where('ticket_id', self::TICKET)->update(['email_thread_id' => 'CONV-1']);
        DB::table('ticket_message')->insert(['ticket_id' => self::TICKET, 'channel' => 'email', 'email_message_id' => '<orig@example.test>', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array<int,\Illuminate\Http\Client\Request> */
    private function recordedCalls(string $needle, ?string $method = null): array
    {
        return collect(Http::recorded()->all())
            ->map(fn ($pair) => $pair[0])
            ->filter(fn ($r) => str_contains($r->url(), $needle) && ($method === null || $r->method() === $method))
            ->values()
            ->all();
    }

    public function test_a_support_request_is_emailed_inside_the_tickets_email_conversation(): void
    {
        $this->giveTicketAnEmailThread();
        $this->fakeTicketThreadGraph();

        $request = $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null,
            'to_emails' => ['to@example.test'], 'cc_emails' => ['cc@example.test'], 'bcc_emails' => ['bcc@example.test']]);

        $this->assertSame('sent', $request->email_status, (string) $request->email_error);
        $this->assertSame([], $this->recordedCalls('/sendMail'), 'no separate email was started');
        $this->assertCount(2, $this->recordedCalls('/createReply'), 'one reply for the To address, one for the CC and BCC copy');
        foreach ($this->recordedCalls('/createReply') as $call) {
            $this->assertStringContainsString('/messages/ORIG1/createReply', $call->url(), 'a reply to the last email of the ticket');
        }

        $patches = $this->recordedCalls('/messages/DRAFT1', 'PATCH');
        $this->assertCount(2, $patches);
        foreach ($patches as $patch) {
            $this->assertArrayNotHasKey('subject', $patch->data(), 'the ticket subject stays, so Outlook keeps one conversation');
            $this->assertStringContainsString($request->request_number, $patch['body']['content']);
            $this->assertStringNotContainsString('<blockquote', $patch['body']['content'], 'nothing of the ticket conversation is quoted');
        }
        $this->assertSame('to@example.test', $patches[0]['toRecipients'][0]['emailAddress']['address']);
        $this->assertStringContainsString('/accommodation/reply/', $patches[0]['body']['content']);
        $this->assertSame('cc@example.test', $patches[1]['toRecipients'][0]['emailAddress']['address']);
        $this->assertSame('bcc@example.test', $patches[1]['bccRecipients'][0]['emailAddress']['address']);
        $this->assertStringNotContainsString('/accommodation/reply/', $patches[1]['body']['content'], 'the copy has no buttons');
        $this->assertCount(2, $this->recordedCalls('/DRAFT1/send'));
    }

    public function test_an_email_in_the_ticket_conversation_is_one_staff_only_entry_in_the_ticket_thread(): void
    {
        $this->giveTicketAnEmailThread();
        DB::table('ticket')->where('ticket_id', self::TICKET)->update(['email_thread_id' => 'CONV-OLD']);
        $this->fakeTicketThreadGraph();

        // Two To addresses mean two emails, but the ticket shows one entry: the request and its email are one thing.
        $request = $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null,
            'to_emails' => ['to@example.test', 'second@example.test'], 'cc_emails' => ['cc@example.test'], 'bcc_emails' => ['bcc@example.test']]);

        $this->assertCount(3, $this->recordedCalls('/DRAFT1/send'), 'one email per To address and one copy');
        $notes = $this->ticketNotes();
        $this->assertCount(1, $notes, 'one entry, not one per email and not a second note');
        $this->assertSame('email', $notes[0]->channel, 'it is an entry of the ticket email conversation');
        $this->assertSame('<new@example.test>', $notes[0]->email_message_id, 'so the next reply of the ticket continues from it');
        $this->assertSame(1, (int) $notes[0]->is_internal_note, 'staff only, the customer never sees it');
        $this->assertStringContainsString("{$request->number()} submitted by", $notes[0]->message);
        $this->assertStringContainsString('Email: sent to to@example.test, second@example.test (CC cc@example.test)', $notes[0]->message);
        $this->assertStringNotContainsString('bcc@example.test', (string) $notes[0]->message . $notes[0]->email_recipients, 'BCC is not written down');
        $this->assertStringNotContainsString('/accommodation/reply/', (string) $notes[0]->message_html, 'no decision link is kept');
        $this->assertStringContainsString($request->request_number, (string) $notes[0]->message_html);
        $this->assertStringContainsString('has submitted', (string) $notes[0]->message_html, 'the email as it was sent is in the bubble');
        $this->assertSame(['cc@example.test'], json_decode($notes[0]->cc_emails, true), 'To and CC show as To and CC');
        $this->assertSame(['to@example.test', 'second@example.test', 'cc@example.test'], json_decode($notes[0]->email_recipients, true));
        $this->assertSame('CONV-1', DB::table('ticket')->where('ticket_id', self::TICKET)->value('email_thread_id'), 'the ticket keeps pointing at the conversation');

        // The decision email joins the same conversation and is again one entry.
        $this->service->decideByLink($this->threadTokenFromPatches(), 'approve');
        $notes = $this->ticketNotes();
        $this->assertCount(2, $notes);
        $this->assertSame('email', $notes[1]->channel);
        $this->assertStringContainsString('Status: Approved', $notes[1]->message);
        $this->assertStringContainsString('Email: sent to', $notes[1]->message);
    }

    public function test_a_decision_email_sent_again_is_one_entry_in_the_ticket_thread(): void
    {
        $this->giveTicketAnEmailThread();
        $this->fakeTicketThreadGraph();
        $request = $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null]);
        $this->service->decideByLink($this->threadTokenFromPatches(), 'approve');
        $this->service->markEmailBounced('Undeliverable ACC-' . $request->request_number);
        $before = count($this->ticketNotes());

        $this->service->resend($request->fresh(), null, null, null, self::REQUESTER);

        $notes = $this->ticketNotes();
        $this->assertCount($before + 1, $notes);
        $entry = $notes[count($notes) - 1];
        $this->assertSame('email', $entry->channel);
        $this->assertSame(1, (int) $entry->is_internal_note);
        $this->assertStringContainsString('decision email was sent again by Rina Requester', $entry->message);
        $this->assertStringContainsString('Email: sent to', $entry->message);
    }

    public function test_a_resend_and_a_chat_email_in_the_ticket_conversation_are_single_entries_too(): void
    {
        $this->giveTicketAnEmailThread();
        $this->fakeTicketThreadGraph(400);
        $request = $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null]);
        $this->assertSame('failed', $request->email_status);

        $this->freshHttp();
        $this->fakeTicketThreadGraph();
        $this->service->resend($request->fresh(), null, null, null, self::REQUESTER);
        $last = $this->ticketNotes()->last();
        $this->assertSame('email', $last->channel);
        $this->assertStringContainsString('the email was sent again by Rina Requester', $last->message);

        $this->service->postEmailMessage($request->fresh(), self::REQUESTER, 'Rina Requester', 'Please book the early flight', null, null, null, null);
        $last = $this->ticketNotes()->last();
        $this->assertSame('email', $last->channel);
        $this->assertSame('<new@example.test>', $last->email_message_id);
        $this->assertStringContainsString('Please book the early flight', $last->message);
        $this->assertSame([], $this->recordedCalls('/sendMail'), 'no email started a conversation of its own');
        $this->assertSame(3, $this->ticketNotes()->count(), 'failed request note, resend, chat email: one entry each');
    }

    public function test_a_failed_email_in_the_thread_leaves_a_plain_note_and_no_email_entry(): void
    {
        $this->giveTicketAnEmailThread();
        $this->fakeTicketThreadGraph(400);

        $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null]);

        $notes = $this->ticketNotes();
        $this->assertCount(1, $notes);
        $this->assertSame('web', $notes[0]->channel);
        $this->assertNull($notes[0]->email_message_id);
        $this->assertStringContainsString('could not be sent', $notes[0]->message);
    }

    public function test_attachments_travel_with_the_reply_in_the_thread(): void
    {
        $this->giveTicketAnEmailThread();
        $this->fakeTicketThreadGraph();

        $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null],
            [UploadedFile::fake()->createWithContent('voucher.pdf', 'PDF voucher bytes')]);

        $all     = $this->recordedCalls('/messages/DRAFT1/attachments', 'POST');
        $files   = array_values(array_filter($all, fn ($a) => empty($a['isInline'])));
        $inline  = array_values(array_filter($all, fn ($a) => !empty($a['isInline'])));
        $this->assertCount(1, $files);
        $this->assertSame('voucher.pdf', $files[0]['name']);
        $this->assertSame(base64_encode('PDF voucher bytes'), $files[0]['contentBytes'], 'the file arrives byte for byte');

        // The kind icons travel as inline pictures the email points to by content id.
        $this->assertNotEmpty($inline);
        foreach ($inline as $icon) {
            $this->assertSame('image/png', $icon['contentType']);
            $this->assertStringStartsWith('acc-', $icon['contentId']);
        }
        $patches = $this->recordedCalls('/messages/DRAFT1', 'PATCH');
        $this->assertStringContainsString('cid:' . $inline[0]['contentId'], $patches[0]['body']['content']);
    }

    public function test_the_itinerary_shows_the_same_kind_icons_as_the_list_in_the_app_and_in_the_email(): void
    {
        $request = $this->makeRequest(['items' => [
            $this->row(['accommodation_type' => 'plane', 'leave_from' => 'Jogja', 'destination' => 'Jakarta']),
            $this->row(['accommodation_type' => 'train', 'leave_from' => 'Jakarta', 'destination' => 'Bandung']),
            $this->row(['accommodation_type' => 'hotel']),
        ]]);

        $app   = AccommodationMailer::body($request->fresh(), null, null, null, true);
        $email = AccommodationMailer::body($request->fresh());
        foreach (['plane', 'train', 'hotel'] as $kind) {
            $this->assertStringContainsString('src="/images/accommodation/' . $kind . '.png"', $app);
            $this->assertStringContainsString('src="cid:acc-' . $kind . '"', $email);
            $this->assertFileExists(public_path('images/accommodation/' . $kind . '.png'));
        }
        $this->assertSame(['plane', 'train', 'hotel'], array_map(fn ($a) => substr($a['name'], 0, -4), AccommodationMailer::iconAttachments($request->fresh())));
    }

    public function test_the_decision_and_chat_emails_of_a_support_request_stay_in_the_same_conversation(): void
    {
        $this->giveTicketAnEmailThread();
        $this->fakeTicketThreadGraph();
        $request = $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null]);
        $token   = $this->threadTokenFromPatches();

        $this->service->decideByLink($token, 'approve');

        $this->assertSame([], $this->recordedCalls('/sendMail'), 'the decision email did not start a new conversation either');
        $this->assertGreaterThanOrEqual(2, count($this->recordedCalls('/createReply')), 'the request email and the decision email');
        $this->assertSame('approved', $request->fresh()->status);
    }

    public function test_project_requests_and_tickets_without_an_email_thread_are_sent_on_their_own(): void
    {
        // A support ticket made in the app has no email conversation to join.
        $this->fakeTicketThreadGraph();
        $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null]);
        $this->assertCount(1, $this->recordedCalls('/sendMail'));
        $this->assertSame([], $this->recordedCalls('/createReply'));

        // A Project request never joins a ticket conversation.
        $this->giveTicketAnEmailThread();
        $this->fakeTicketThreadGraph();
        $this->makeRequest(['check_in' => '2026-12-20', 'check_out' => '2026-12-22']);
        $this->assertCount(1, $this->recordedCalls('/sendMail'));
        $this->assertSame([], $this->recordedCalls('/createReply'));
    }

    public function test_a_failed_send_in_the_thread_is_reported_and_can_be_sent_again(): void
    {
        $this->giveTicketAnEmailThread();
        $this->fakeTicketThreadGraph(400);

        $request = $this->makeRequest(['type' => 'support', 'ticket_id' => self::TICKET, 'delivery_project_id' => null]);

        $this->assertSame('submitted', $request->status, 'the request stays submitted');
        $this->assertSame('failed', $request->email_status);
        $this->assertNotEmpty($request->email_error);
    }

    private function threadTokenFromPatches(): string
    {
        foreach (array_reverse($this->recordedCalls('/messages/DRAFT1', 'PATCH')) as $patch) {
            if (preg_match('#/accommodation/reply/([A-Za-z0-9]{48})#', $patch['body']['content'], $m)) {
                return $m[1];
            }
        }
        $this->fail('no reply link in the threaded email');
    }
    // ── the public reply page ─────────────────────────────────────────────────

    public function test_the_reply_page_shows_the_request_and_changes_nothing_when_opened(): void
    {
        $request = $this->makeRequest(['notes' => 'Late arrival']);
        $token   = $this->tokenFromMail();
        $page    = app(\App\Http\Controllers\AccommodationDecisionController::class);

        $response = $page->show(Request::create('/x', 'GET', ['choice' => 'reject']), $token);
        $html     = $response->getContent();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('Accommodation request RA-' . $this->firstNumber(), $html);
        $this->assertStringContainsString('Budi Santoso', $html);
        $this->assertStringContainsString('Late arrival', $html);
        $this->assertStringContainsString('Your reply', $html);
        $this->assertMatchesRegularExpression('#Replying as</small><strong>to@example.test</strong>#', $html);
        $this->assertMatchesRegularExpression('/value="reject"[^>]*checked/', $html, 'the Reject button of the email preselects Reject');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        $this->assertStringContainsString('noindex', $response->headers->get('X-Robots-Tag'));
        $this->assertSame('submitted', $request->fresh()->status, 'opening the link decides nothing');
    }

    public function test_the_reply_page_tells_a_person_on_a_row_that_the_reply_is_not_for_them(): void
    {
        DB::table('auth_users')->insert(['employee_id' => self::TRAVELER, 'email' => 'traveler@example.test']);
        $this->shadowApprover('traveler@example.test');
        $this->makeRequest(['to_emails' => ['traveler@example.test', 'to@example.test']]);
        $token = $this->tokenFromMail('traveler@example.test');

        $html = app(\App\Http\Controllers\AccommodationDecisionController::class)->show(Request::create('/x', 'GET'), $token)->getContent();
        $this->assertStringContainsString('This reply is not for you', $html);
        $this->assertStringNotContainsString('Your reply', $html);
    }

    public function test_the_reply_page_decides_and_then_shows_the_result_to_later_visitors(): void
    {
        $request = $this->makeRequest();
        $token   = $this->tokenFromMail();
        $page    = app(\App\Http\Controllers\AccommodationDecisionController::class);

        $bad = $page->decide(Request::create('/x', 'POST', ['decision' => 'reject', 'reason' => '']), $token);
        $this->assertSame(422, $bad->getStatusCode());
        $this->assertStringContainsString('Write the reason for rejecting.', $bad->getContent());
        $this->assertStringContainsString('to@example.test', $bad->getContent(), 'the page says who is replying');
        $this->assertStringNotContainsString('name="name"', $bad->getContent(), 'nothing to type: the address is known');
        $this->assertSame('submitted', $request->fresh()->status);

        $done = $page->decide(Request::create('/x', 'POST', ['decision' => 'approve']), $token);
        $this->assertSame(200, $done->getStatusCode());
        $this->assertStringContainsString('approved', $done->getContent());
        $this->assertSame('approved', $request->fresh()->status);

        $later = $page->show(Request::create('/x', 'GET'), $token);
        $this->assertStringContainsString('This request was already approved.', $later->getContent());
        $this->assertStringContainsString('Replied by to@example.test', $later->getContent());
        $this->assertStringNotContainsString('id="replyForm"', $later->getContent(), 'no form once decided');

        $second = $page->decide(Request::create('/x', 'POST', ['decision' => 'reject', 'reason' => 'Late']), $token);
        $this->assertSame(422, $second->getStatusCode());
        $this->assertSame('approved', $request->fresh()->status, 'the first reply stays');
    }

    public function test_the_reply_page_treats_unknown_expired_and_cancelled_links_properly(): void
    {
        $page = app(\App\Http\Controllers\AccommodationDecisionController::class);

        $unknown = $page->show(Request::create('/x', 'GET'), str_repeat('z', 48));
        $this->assertSame(404, $unknown->getStatusCode());
        $this->assertStringContainsString('This link is not valid', $unknown->getContent());
        $this->assertSame(404, $page->decide(Request::create('/x', 'POST', ['decision' => 'approve']), str_repeat('z', 48))->getStatusCode());

        $request = $this->makeRequest();
        $token   = $this->tokenFromMail();
        Carbon::setTestNow(now()->addDays(AccommodationService::DECISION_DAYS)->addMinute());
        $expired = $page->show(Request::create('/x', 'GET'), $token);
        $this->assertStringContainsString('This link has expired', $expired->getContent());
        $this->assertStringNotContainsString('id="replyForm"', $expired->getContent());

        Carbon::setTestNow(Carbon::parse('2026-12-07 10:00:00', 'Asia/Jakarta'));
        $this->service->cancel($request, self::REQUESTER, 'Trip postponed');
        $this->assertStringContainsString('cancelled by the requester', $page->show(Request::create('/x', 'GET'), $token)->getContent());
    }

    public function test_the_reply_route_is_public_and_throttled_and_the_approve_routes_are_gone(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes());

        $reply = $routes->first(fn ($r) => $r->uri() === 'accommodation/reply/{token}' && in_array('GET', $r->methods(), true));
        $post  = $routes->first(fn ($r) => $r->uri() === 'accommodation/reply/{token}' && in_array('POST', $r->methods(), true));
        $this->assertNotNull($reply);
        $this->assertNotNull($post);
        foreach ([$reply, $post] as $route) {
            $this->assertNotContains(\App\Http\Middleware\CheckAuthToken::class, $route->gatherMiddleware(), 'recipients have no account');
            $this->assertNotEmpty(array_filter($route->gatherMiddleware(), fn ($m) => is_string($m) && str_starts_with($m, 'throttle:')));
        }

        $uris = $routes->map(fn ($r) => $r->uri())->all();
        $this->assertNotContains('api/accommodation-requests/{id}/approve', $uris);
        $this->assertNotContains('api/accommodation-requests/{id}/reject', $uris);
        $this->assertContains('api/accommodation-requests/{id}/cancel', $uris);
        $this->assertContains('api/accommodation-requests/{id}/decide', $uris);
    }

    /** A new Http factory, so a test can register its own fakes ahead of the default one from setUp. */
    /**
     * To only takes people who can approve. This gives an address that belongs to a plain employee an approver (HR GA role) with the
     * same address, so the employee themselves stays a non manager while the address passes the check.
     */
    private function shadowApprover(string $email): void
    {
        static $next = 70;
        $id = $next++;
        DB::table('employee')->insert(['employee_id' => $id, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('employee_basic_data')->insert(['employee_id' => $id, 'first_name' => 'Shadow', 'last_name' => (string) $id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('employee_role_assignment')->insert(['employee_id' => $id, 'role_id' => 2, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('auth_users')->insert(['employee_id' => $id, 'email' => $email]);
    }

    private function freshHttp(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
    }

    /**
     * The reply token in the last email that carries one (or the one sent to $address) through the fake Graph.
     */
    private function tokenFromMail(?string $address = null): string
    {
        foreach (array_reverse(Http::recorded()->all()) as $pair) {
            $message = $pair[0]['message'] ?? null;
            if (!$message) {
                continue;
            }
            $to = array_map(fn ($r) => $r['emailAddress']['address'], $message['toRecipients']);
            if ($address !== null && $to !== [strtolower($address)]) {
                continue;
            }
            if (preg_match('#/accommodation/reply/([A-Za-z0-9]{48})#', $message['body']['content'], $m)) {
                return $m[1];
            }
        }
        $this->fail('no email with a reply link was sent');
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
            'to_emails'           => ['To@Example.test'],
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
            'description' => 'Kick off project', 'to_emails' => ['to@example.test'],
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
        foreach ([self::REQUESTER => 'Rina Requester', self::APPROVER => 'Andi Approver', self::TRAVELER => 'Budi Santoso', self::OUTSIDER => 'Olga Outsider', 99 => 'Ec Admin'] as $id => $name) {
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
            ['employee_id' => self::OUTSIDER, 'role_id' => 3, 'created_at' => $now, 'updated_at' => $now],
        ]);

        // Addresses the tests put in To: each is a separate approver (role 2), because To only takes people who can approve.
        foreach (['to@example.test', 'a@example.test', 'b@example.test', 'one@example.test', 'two@example.test', 'agent@example.test', 'second@example.test', 'x@example.test', 'nobody@example.test', 'right@example.test', 'y@example.test'] as $n => $address) {
            $id = 50 + $n;
            DB::table('employee')->insert(['employee_id' => $id, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('employee_basic_data')->insert(['employee_id' => $id, 'first_name' => 'Approver', 'last_name' => (string) $n, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('employee_role_assignment')->insert(['employee_id' => $id, 'role_id' => 2, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('auth_users')->insert(['employee_id' => $id, 'email' => $address]);
        }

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
            ['ticket_id' => self::TICKET, 'ticket_number' => 'TKT-0001', 'subject' => 'Printer', 'description' => 'Printer is down', 'status' => 'open', 'ticket_lead_id' => self::REQUESTER, 'customer_id' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['ticket_id' => self::CLOSED_TICKET, 'ticket_number' => 'TKT-0002', 'subject' => null, 'description' => 'Old issue', 'status' => 'closed', 'ticket_lead_id' => self::REQUESTER, 'customer_id' => null, 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('customer')->insert(['customer_id' => 1, 'email' => 'c@example.test', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('customer_basic_data')->insert(['customer_id' => 1, 'name_1' => 'PT Maju', 'created_at' => $now, 'updated_at' => $now]);

        DB::table('delivery_projects')->insert([
            ['id' => self::PROJECT, 'name' => 'Project Alpha', 'is_closed' => false, 'category' => 'Active', 'created_at' => $now, 'updated_at' => $now],
            ['id' => self::CLOSED_PROJECT, 'name' => 'Project Old', 'is_closed' => true, 'category' => 'Closed', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    private function createTables(): void
    {
        foreach (['accommodation_messages', 'accommodation_items', 'accommodation_attachments', 'accommodation_requests', 'ticket_member', 'consultant_mandays_detail', 'consultant_mandays', 'customer_basic_data', 'customer', 'ticket', 'delivery_projects', 'notifications', 'role_menu', 'menu',
                  'employee_role_assignment', 'employee_basic_data', 'employee_role', 'employee', 'auth_users', 'employee_address'] as $t) {
            Schema::dropIfExists($t);
        }

        Schema::create('auth_users', function ($t) {
            $t->id();
            $t->unsignedBigInteger('employee_id')->nullable();
            $t->string('email')->nullable();
        });
        Schema::create('employee_address', function ($t) {
            $t->id();
            $t->unsignedBigInteger('address_id')->nullable();
            $t->unsignedBigInteger('employee_id');
            $t->string('email_work')->nullable();
            $t->string('email_personal')->nullable();
            $t->boolean('is_primary')->default(false);
        });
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
            $t->string('subject')->nullable();
            $t->string('description')->nullable();
            $t->string('email_thread_id', 500)->nullable();
            $t->string('status')->default('open');
            $t->unsignedBigInteger('ticket_lead_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->boolean('is_hidden')->default(false);
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('ticket_message', function ($t) {
            $t->id();
            $t->unsignedBigInteger('ticket_id');
            $t->string('channel')->nullable();
            $t->string('email_message_id', 500)->nullable();
            $t->text('email_recipients')->nullable();
            $t->text('cc_emails')->nullable();
            $t->string('sender_type')->nullable();
            $t->unsignedBigInteger('sender_id')->nullable();
            $t->string('sender_name')->nullable();
            $t->string('sender_email')->nullable();
            $t->text('message')->nullable();
            $t->text('message_html')->nullable();
            $t->boolean('is_internal_note')->default(false);
            $t->boolean('is_deleted')->default(false);
            $t->timestamp('edited_at')->nullable();
            $t->boolean('is_read_by_customer')->default(false);
            $t->boolean('is_read_by_agent')->default(false);
            $t->timestamps();
        });
        Schema::create('customer', function ($t) {
            $t->id('customer_id');
            $t->string('email')->nullable();
            $t->timestamps();
        });
        Schema::create('customer_basic_data', function ($t) {
            $t->id('basic_data_id');
            $t->unsignedBigInteger('customer_id');
            $t->string('name_1')->nullable();
            $t->timestamps();
        });
        Schema::create('ticket_member', function ($t) {
            $t->id('ticket_member_id');
            $t->unsignedBigInteger('ticket_id');
            $t->unsignedBigInteger('employee_id');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('consultant_mandays', function ($t) {
            $t->id();
            $t->unsignedBigInteger('ticket_id');
            $t->timestamps();
        });
        Schema::create('consultant_mandays_detail', function ($t) {
            $t->id();
            $t->unsignedBigInteger('consultant_mandays_id');
            $t->unsignedBigInteger('employee_id');
            $t->timestamps();
        });
        Schema::create('accommodation_requests', function ($t) {
            $t->id();
            $t->unsignedBigInteger('request_number')->unique();
            $t->unsignedBigInteger('legacy_number')->nullable();
            $t->text('approval_note')->nullable();
            $t->unsignedBigInteger('requester_id');
            $t->string('type');
            $t->unsignedBigInteger('ticket_id')->nullable();
            $t->unsignedBigInteger('delivery_project_id')->nullable();
            $t->string('description', 200);
            $t->text('notes')->nullable();
            $t->json('to_emails');
            $t->json('cc_emails')->nullable();
            $t->json('bcc_emails')->nullable();
            $t->string('status')->default('draft');
            $t->text('rejection_reason')->nullable();
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->string('decided_by_name', 150)->nullable();
            $t->string('decided_via', 10)->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->string('email_status')->default('pending');
            $t->text('email_error')->nullable();
            $t->json('email_sent_to')->nullable();
            $t->timestamp('email_sent_at')->nullable();
            $t->unsignedSmallInteger('email_attempts')->default(0);
            $t->timestamp('decision_expires_at')->nullable();
            $t->timestamp('reminder_sent_at')->nullable();
            $t->timestamp('expiry_reminder_sent_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('accommodation_reply_links', function ($t) {
            $t->id();
            $t->unsignedBigInteger('accommodation_request_id');
            $t->string('email', 190);
            $t->string('token_hash', 64)->unique();
            $t->timestamps();
        });
        Schema::create('accommodation_mail_ids', function ($t) {
            $t->id();
            $t->unsignedBigInteger('accommodation_request_id');
            $t->string('message_id', 255)->index();
            $t->string('kind', 20);
            $t->timestamps();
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
            $t->string('sender_name', 150)->nullable();
            $t->string('sender_email', 190)->nullable();
            $t->string('email_message_id', 255)->nullable();
            $t->string('kind')->default('message');
            $t->text('body');
            $t->text('body_html')->nullable();
            $t->timestamp('edited_at')->nullable();
            $t->boolean('is_deleted')->default(false);
            $t->json('recipients')->nullable();
            $t->unsignedBigInteger('reply_to_id')->nullable();
            $t->unsignedBigInteger('ticket_message_id')->nullable();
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
