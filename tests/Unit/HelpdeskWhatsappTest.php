<?php

namespace Tests\Unit;

use App\Http\Controllers\WhatsappSettingsController;
use App\Models\WhatsappOutbox;
use App\Services\Whatsapp\AccountExpiryReminder;
use App\Services\Whatsapp\CardRenderer;
use App\Services\Whatsapp\EmailCard;
use App\Services\Whatsapp\HelpdeskWhatsappService;
use App\Support\FonnteSettings;
use App\Support\IntendedUrl;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Pesan WhatsApp (Fonnte) ke grup helpdesk. Customer 1 = Sinergi (anaknya 2),
 * customer 9 = customer lain yang tidak boleh memicu pesan.
 */
class HelpdeskWhatsappTest extends TestCase
{
    private const GROUP = '120363000000000000@g.us';

    private HelpdeskWhatsappService $service;

    protected function setUp(): void
    {
        parent::setUp();

        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not available.');
        }
        // Tes ini drop & create tabel: jangan pernah jalan di database sungguhan.
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Runs only on the SQLite test database.');
        }

        Http::preventStrayRequests();
        config(['app.url' => 'https://eco.example.test']);

        $this->createTables();
        DB::table('customer')->insert([
            ['customer_id' => 1, 'parent_customer_id' => null],
            ['customer_id' => 2, 'parent_customer_id' => 1],
            ['customer_id' => 9, 'parent_customer_id' => null],
        ]);
        $this->configure();

        $this->service = app(HelpdeskWhatsappService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_new_validation_request_sends_the_template_with_a_direct_link_once(): void
    {
        $this->fakeAccepted();
        $this->staging(5, 1);

        $this->assertSame(1, $this->service->collect());
        $this->assertSame(1, $this->service->flush()['sent']);

        $this->assertSame(0, $this->service->collect());
        $this->service->flush();
        Http::assertSentCount(1);

        $row = WhatsappOutbox::first();
        $this->assertSame(WhatsappOutbox::SENT, $row->status);
        $this->assertSame(
            str_replace('{link}', 'https://eco.example.test/staging-tickets?open=5', FonnteSettings::DEFAULT_TEMPLATE),
            $row->message
        );
        Http::assertSent(fn ($request) => $request->url() === 'https://api.fonnte.com/send'
            && $request->hasHeader('Authorization', 'secret-token')
            && collect($request->data())->contains(fn ($part) => $part['name'] === 'target' && $part['contents'] === self::GROUP));
    }

    public function test_only_selected_customers_and_their_end_customers_count(): void
    {
        $this->staging(1, 9);                       // customer lain
        $this->staging(2, 2);                       // anak Sinergi
        $this->staging(3, 9, endCustomer: 2);       // end customer Sinergi
        $this->staging(4, 1, status: 'approved');   // sudah divalidasi

        $this->service->collect();

        $this->assertSame([2, 3], WhatsappOutbox::orderBy('source_id')->pluck('source_id')->all());
    }

    public function test_only_customer_email_replies_count(): void
    {
        $this->ticket(10, 1);
        $this->ticket(11, 9);
        $this->ticket(12, 1, deleted: true);
        DB::table('staging_tickets')->insert(['id' => 1, 'customer_id' => 1, 'status' => 'approved', 'ticket_id' => 10, 'email_message_id' => '<origin>']);

        $this->message(1, 10, messageId: '<origin>');          // email asal tiket
        $this->message(2, 10);                                  // balasan: dikirim
        $this->message(3, 10, channel: 'web');                  // balasan portal tanpa email
        $this->message(4, 10, sender: 'employee');              // balasan helpdesk
        $this->message(5, 10, internal: true);                  // internal note
        $this->message(6, 11);                                  // customer lain
        $this->message(7, 12);                                  // tiket terhapus

        $this->fakeAccepted();
        $this->service->collect();
        $this->service->flush();

        $this->assertSame([2], WhatsappOutbox::pluck('source_id')->all());
        $this->assertStringContainsString('https://eco.example.test/ticket/10', WhatsappOutbox::value('message'));
    }

    public function test_the_first_email_stays_silent_even_when_it_has_no_message_id(): void
    {
        // Email relay boleh tanpa Message-ID: staging dan pesan pertamanya sama-sama NULL.
        $this->ticket(10, 1);
        $this->ticket(11, 1);
        DB::table('staging_tickets')->insert([
            ['id' => 1, 'customer_id' => 1, 'status' => 'approved', 'ticket_id' => 10, 'email_message_id' => null],
            ['id' => 2, 'customer_id' => 1, 'status' => 'approved', 'ticket_id' => 11, 'email_message_id' => null],
        ]);

        $this->message(1, 10);                                   // email asal tiket
        DB::table('ticket_message')->where('id', 1)->update(['email_message_id' => null]);
        $this->message(2, 11, sender: 'employee');               // tiket tanpa pesan asal dari customer
        $this->message(3, 10);                                   // balasan dengan Message-ID
        $this->message(4, 10);                                   // balasan tanpa Message-ID
        DB::table('ticket_message')->where('id', 4)->update(['email_message_id' => null]);
        $this->message(5, 11);                                   // balasan di tiket kedua

        $this->service->collect();

        $this->assertSame([3, 4, 5], WhatsappOutbox::orderBy('source_id')->pluck('source_id')->all());
    }

    public function test_events_before_the_baseline_are_never_sent(): void
    {
        $this->configure(['baseline_staging_id' => 5]);
        $this->staging(5, 1);
        $this->staging(6, 1);

        $this->service->collect();

        $this->assertSame([6], WhatsappOutbox::pluck('source_id')->all());
    }

    public function test_nothing_happens_while_disabled(): void
    {
        $this->configure(['enabled' => false]);
        $this->staging(1, 1);

        $this->assertSame(0, $this->service->collect());
        $this->assertSame(0, $this->service->flush()['sent']);
        Http::assertNothingSent();
    }

    public function test_refused_message_is_retried_with_a_delay_then_marked_failed(): void
    {
        // "Status" dengan S besar, seperti sebagian respons gagal Fonnte.
        Http::fake(['api.fonnte.com/*' => Http::response(['Status' => false, 'reason' => 'token invalid'])]);
        Carbon::setTestNow('2026-12-05 09:00:00');
        $this->staging(1, 1);
        $this->service->collect();

        $this->service->flush();
        $this->service->flush(); // belum jatuh tempo

        $row = WhatsappOutbox::first();
        $this->assertSame([WhatsappOutbox::PENDING, 1, 'token invalid'], [$row->status, $row->attempts, $row->last_error]);
        Http::assertSentCount(1);

        foreach (range(1, 14) as $step) {
            Carbon::setTestNow(Carbon::parse('2026-12-05 09:00:00')->addHours($step * 13));
            $this->service->flush();
        }

        $row->refresh();
        $this->assertSame([WhatsappOutbox::FAILED, 15], [$row->status, $row->attempts]);
        Http::assertSentCount(15);
    }

    public function test_request_validated_before_sending_is_skipped(): void
    {
        $this->staging(1, 1);
        $this->service->collect();
        DB::table('staging_tickets')->where('id', 1)->update(['status' => 'approved']);

        $this->assertSame(1, $this->service->flush()['skipped']);
        Http::assertNothingSent();
    }

    public function test_each_group_receives_only_its_own_customers(): void
    {
        // Customer 9 punya grup sendiri; customer 20 tidak disebut di mana pun.
        $this->configure(['routes' => [
            $this->route('1@g.us', [1]),
            $this->route('2@g.us', [9]),
            $this->route('3@g.us', [1, 9], FonnteSettings::MODE_EXCEPT),
        ]]);
        $this->staging(1, 1);
        $this->staging(2, 2);                    // anak customer 1
        $this->staging(3, 9);
        $this->staging(4, 20);
        $this->staging(5, 20, endCustomer: 2);   // end customer milik customer 1
        $this->ticket(10, 20);
        $this->message(100, 10);
        $this->fakeAccepted();

        $this->service->collect();
        $this->assertSame(0, $this->service->collect(), 'a second scan must not queue anything again');

        $this->assertSame([
            '1@g.us' => [1, 2, 5],
            '2@g.us' => [3],
            '3@g.us' => [4, 100],
        ], $this->queuedPerGroup());

        $this->service->flush();
        Http::assertSent(fn ($request) => collect($request->data())->contains(fn ($part) => $part['name'] === 'target' && $part['contents'] === '2@g.us'));
        Http::assertSentCount(6);
    }

    public function test_one_event_goes_to_every_matching_group(): void
    {
        $this->configure(['routes' => [
            $this->route('1@g.us', [1]),
            $this->route('2@g.us', [], FonnteSettings::MODE_EXCEPT), // semua customer
        ]]);
        $this->staging(1, 1);

        $this->assertSame(2, $this->service->collect());
        $this->assertSame(['1@g.us' => [1], '2@g.us' => [1]], $this->queuedPerGroup());
    }

    public function test_message_waiting_for_a_removed_group_is_skipped(): void
    {
        $this->staging(1, 1);
        $this->service->collect();
        $this->configure(['routes' => [$this->route('2@g.us', [9])]]);

        $this->assertSame(1, $this->service->flush()['skipped']);
        Http::assertNothingSent();
    }

    public function test_settings_saved_with_a_single_group_are_read_as_one_route(): void
    {
        DB::table('app_configs')->where('key', FonnteSettings::KEY)->update(['value' => json_encode([
            'enabled' => true, 'token' => FonnteSettings::encryptToken('secret-token'),
            'group_id' => self::GROUP, 'group_name' => 'Helpdesk', 'customer_ids' => [1],
        ])]);

        $this->assertSame(
            [['group_id' => self::GROUP, 'group_name' => 'Helpdesk', 'mode' => 'only', 'customer_ids' => [1], 'send_validation' => true, 'send_reply' => true, 'message_template' => 'standard']],
            FonnteSettings::all()['routes']
        );
        $this->assertTrue(FonnteSettings::isReady());
    }

    public function test_ticket_number_placeholder_reads_the_number_from_the_email_title(): void
    {
        $this->configure(['template' => "Ada tiket baru dengan nomor : {ticket_number}
{link}"]);
        $this->staging(1, 1);
        DB::table('staging_tickets')->where('id', 1)->update([
            'description' => 'No Tiket Sinergi: [#35640] TEST EC: Pembuatan Reply',
            'body' => "Pembuatan material baru

35640:2955722",
        ]);
        $this->fakeAccepted();

        $this->service->collect();
        $this->service->flush();

        $this->assertSame("Ada tiket baru dengan nomor : 35640
https://eco.example.test/staging-tickets?open=1", WhatsappOutbox::value('message'));
    }

    public function test_ticket_number_is_read_from_a_ref_title_and_opens_the_freshdesk_ticket(): void
    {
        $this->sinergiCustomer();
        $this->configure(['template' => "Cek: {sinergi_link}"]);
        $this->staging(1, 1);
        DB::table('staging_tickets')->where('id', 1)->update(['description' => 'Tiket Berhasil Dibuat | Ref: 36904 - #PTBA #VIM Extend BP']);
        $this->fakeAccepted();

        $this->service->collect();
        $this->service->flush();

        $this->assertSame('Cek: https://sinergilestari.freshdesk.com/a/tickets/36904', WhatsappOutbox::value('message'));
        $this->assertSame('36904', \App\Services\Whatsapp\TicketNumberReader::read('Re: Ref: 36904 - x'));
        $this->assertNull(\App\Services\Whatsapp\TicketNumberReader::read('Ref: 12 pcs'));
    }

    public function test_ticket_number_placeholder_falls_back_to_the_email_text(): void
    {
        $this->configure(['template' => "Nomor: {ticket_number}
{link}"]);
        $this->staging(1, 1);
        DB::table('staging_tickets')->where('id', 1)->update([
            'description' => 'Tolong dicek',
            'email_body_html' => '<p>Dikirim 17:51 WIB</p><p>Pembuatan material baru</p><p>35640:2955722</p>',
        ]);
        $this->fakeAccepted();

        $this->service->collect();
        $this->service->flush();

        $this->assertSame("Nomor: 35640
https://eco.example.test/staging-tickets?open=1", WhatsappOutbox::value('message'));
    }

    public function test_the_ticket_number_line_is_dropped_when_the_email_has_no_number(): void
    {
        $this->configure(['template' => "Dear Tim
Nomor: {ticket_number}
{link}"]);
        $this->staging(1, 1);
        DB::table('staging_tickets')->where('id', 1)->update(['description' => 'Tolong dicek', 'body' => 'Rapat jam 17:51']);
        $this->fakeAccepted();

        $this->service->collect();
        $this->service->flush();

        $this->assertSame("Dear Tim
https://eco.example.test/staging-tickets?open=1", WhatsappOutbox::value('message'));
    }

    public function test_emojis_in_the_template_reach_the_message(): void
    {
        $this->configure(['template' => "🔔 Tiket baru 🙏\n{link}"]);
        $this->staging(1, 1);
        $this->fakeAccepted();

        $this->service->collect();
        $this->service->flush();

        $this->assertSame("🔔 Tiket baru 🙏\nhttps://eco.example.test/staging-tickets?open=1", WhatsappOutbox::value('message'));
    }

    public function test_only_a_group_with_the_image_turned_on_receives_a_png(): void
    {
        $this->requireImages();
        $this->configure(['routes' => [
            $this->route('1@g.us', [1]) + ['attach_image' => true],
            $this->route('2@g.us', [1]),
        ]]);
        $this->staging(1, 1);
        $this->fakeAccepted();

        $this->service->collect();
        $this->assertSame(2, $this->service->flush()['sent']);

        $withFile = collect(Http::recorded())->mapWithKeys(function (array $pair) {
            $request = $pair[0];
            $target = collect($request->data())->firstWhere('name', 'target')['contents'];

            return [$target => $request->hasFile('file', null, 'ticket-summary.png')];
        })->all();
        $this->assertSame(['1@g.us' => true, '2@g.us' => false], $withFile);
        $this->assertNull(WhatsappOutbox::where('target', '1@g.us')->value('last_error'));
    }

    public function test_the_image_is_dropped_after_two_refusals_so_the_text_still_arrives(): void
    {
        $this->requireImages();
        $this->configure(['routes' => [$this->route(self::GROUP, [1]) + ['attach_image' => true]]]);
        $files = [];
        Http::fake(function ($request) use (&$files) {
            $files[] = $request->hasFile('file');

            return Http::response($request->hasFile('file') ? ['status' => false, 'reason' => 'attachment refused'] : ['status' => true, 'id' => ['1']]);
        });
        Carbon::setTestNow('2026-12-05 09:00:00');
        $this->staging(1, 1);
        $this->service->collect();

        foreach (range(0, 2) as $hour) {
            Carbon::setTestNow(Carbon::parse('2026-12-05 09:00:00')->addHours($hour * 2));
            $this->service->flush();
        }

        $this->assertSame([true, true, false], $files);
        $row = WhatsappOutbox::first();
        $this->assertSame(WhatsappOutbox::SENT, $row->status);
        $this->assertSame('Sent without the image after 2 failed attempts.', $row->last_error);
    }

    public function test_card_keeps_the_new_text_masks_passwords_and_drops_quoted_history(): void
    {
        DB::table('staging_tickets')->insert([
            'id' => 1, 'customer_id' => 1, 'status' => 'unvalidated', 'channel' => 'email',
            'description' => 'Tidak bisa login 🙏', 'sender_name' => 'Irma', 'submitted_by_email' => 'irma@example.test',
            'cc_emails' => json_encode(['a@example.test', 'b@example.test']), 'created_at' => '2026-12-05 09:43:00',
            'email_body_html' => '<html><head><style>p{color:red}</style></head><body><p>Mohon dibantu cek akun berikut.</p>'
                . '<p>User: IRMA<br>Password : Rahasia#123</p><blockquote>balasan lama yang tidak boleh ikut</blockquote></body></html>',
        ]);

        $card = app(EmailCard::class)->forOutbox(new WhatsappOutbox(['event_type' => WhatsappOutbox::EVENT_VALIDATION, 'source_id' => 1]));

        $this->assertSame('Tidak bisa login', $card['subject']);
        $this->assertSame(['a@example.test', 'b@example.test'], $card['cc']);
        $this->assertSame('PT Contoh', $card['customer']);
        $this->assertSame("Mohon dibantu cek akun berikut.\n\nUser: IRMA\nPassword : ******", $card['body']);
    }

    public function test_reply_card_takes_the_title_from_the_ticket_description(): void
    {
        // Seperti data asli: judul di `description`, `subject` kosong.
        DB::table('ticket')->insert(['ticket_id' => 10, 'customer_id' => 1, 'ticket_number' => '26120001', 'description' => 'Tidak bisa posting']);
        $this->message(1, 10);
        DB::table('ticket_message')->where('id', 1)->update(['message' => 'bisa selesai kapan?']);

        $card = app(EmailCard::class)->forOutbox(new WhatsappOutbox(['event_type' => WhatsappOutbox::EVENT_EMAIL_REPLY, 'source_id' => 1]));

        $this->assertSame('Tidak bisa posting', $card['subject']);
        $this->assertSame('bisa selesai kapan?', $card['body']);
    }

    public function test_new_ticket_and_customer_reply_use_their_own_message(): void
    {
        $this->configure(['template' => 'Dear Tim Helpdesk, baru {link}', 'reply_template' => 'Dear Tim Helpdesk, balasan {link}']);
        $this->staging(1, 1);
        $this->ticket(10, 1);
        $this->message(2, 10);
        $this->fakeAccepted();

        $this->service->collect();
        $this->service->flush();

        $this->assertSame([
            WhatsappOutbox::EVENT_EMAIL_REPLY => 'Dear Tim Helpdesk, balasan https://eco.example.test/ticket/10',
            WhatsappOutbox::EVENT_VALIDATION  => 'Dear Tim Helpdesk, baru https://eco.example.test/staging-tickets?open=1',
        ], WhatsappOutbox::orderBy('event_type')->pluck('message', 'event_type')->all());
    }

    public function test_a_group_without_customer_replies_only_gets_new_requests(): void
    {
        $this->configure(['routes' => [$this->route(self::GROUP, [1]) + ['send_validation' => true, 'send_reply' => false]]]);
        $this->staging(1, 1);
        $this->ticket(10, 1);
        $this->message(2, 10);
        $this->fakeAccepted();

        $this->service->collect();
        $this->service->flush();

        $this->assertSame([WhatsappOutbox::EVENT_VALIDATION], WhatsappOutbox::pluck('event_type')->all());
    }

    public function test_a_group_without_new_requests_only_gets_customer_replies(): void
    {
        $this->configure(['routes' => [$this->route(self::GROUP, [1]) + ['send_validation' => false, 'send_reply' => true]]]);
        $this->staging(1, 1);
        $this->ticket(10, 1);
        $this->message(2, 10);
        $this->fakeAccepted();

        $this->service->collect();
        $this->service->flush();

        $this->assertSame([WhatsappOutbox::EVENT_EMAIL_REPLY], WhatsappOutbox::pluck('event_type')->all());
    }

    public function test_groups_saved_before_the_choice_existed_still_get_both_kinds(): void
    {
        $this->configure();   // route() tanpa send_validation / send_reply, seperti data lama
        $this->staging(1, 1);
        $this->ticket(10, 1);
        $this->message(2, 10);

        $this->assertTrue(FonnteSettings::routeSends(FonnteSettings::all()['routes'][0], WhatsappOutbox::EVENT_VALIDATION));
        $this->assertTrue(FonnteSettings::routeSends(FonnteSettings::all()['routes'][0], WhatsappOutbox::EVENT_EMAIL_REPLY));
        $this->assertSame(2, $this->service->collect());
    }

    public function test_a_waiting_reply_is_skipped_once_the_group_stops_receiving_replies(): void
    {
        $this->staging(1, 1);
        $this->ticket(10, 1);
        $this->message(2, 10);
        $this->service->collect();          // keduanya sudah diantrekan

        $this->configure(['routes' => [$this->route(self::GROUP, [1]) + ['send_validation' => true, 'send_reply' => false]]]);
        $this->fakeAccepted();
        $this->service->flush();

        $this->assertSame(WhatsappOutbox::SKIPPED, WhatsappOutbox::where('event_type', WhatsappOutbox::EVENT_EMAIL_REPLY)->value('status'));
        $this->assertSame('This group no longer receives this kind of message.', WhatsappOutbox::where('event_type', WhatsappOutbox::EVENT_EMAIL_REPLY)->value('last_error'));
        $this->assertSame(WhatsappOutbox::SENT, WhatsappOutbox::where('event_type', WhatsappOutbox::EVENT_VALIDATION)->value('status'));
    }

    public function test_the_choice_is_saved_and_a_group_with_no_kind_cannot_be_turned_on(): void
    {
        $route = ['group_id' => self::GROUP, 'group_name' => 'Helpdesk', 'mode' => 'only', 'customer_ids' => [1], 'kinds_set' => 1, 'send_validation' => 1];
        $this->saveSettings(['routes' => [$route]]);   // balasan tidak dicentang

        $saved = FonnteSettings::all()['routes'][0];
        $this->assertTrue($saved['send_validation']);
        $this->assertFalse($saved['send_reply']);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->saveSettings(['enabled' => 1, 'routes' => [['group_id' => self::GROUP, 'mode' => 'only', 'customer_ids' => [1], 'kinds_set' => 1]]]);
    }

    public function test_a_page_from_before_the_choice_existed_keeps_both_kinds(): void
    {
        // Tanpa penanda kinds_set: kiriman lama, bukan "tidak dicentang".
        $this->saveSettings(['routes' => [['group_id' => self::GROUP, 'group_name' => 'Helpdesk', 'mode' => 'only', 'customer_ids' => [1]]]]);

        $saved = FonnteSettings::all()['routes'][0];
        $this->assertTrue($saved['send_validation']);
        $this->assertTrue($saved['send_reply']);
    }

    public function test_a_group_with_no_kind_is_incomplete(): void
    {
        $this->assertFalse(FonnteSettings::routeIsComplete($this->route(self::GROUP, [1]) + ['send_validation' => false, 'send_reply' => false]));
        $this->assertTrue(FonnteSettings::routeIsComplete($this->route(self::GROUP, [1]) + ['send_validation' => false, 'send_reply' => true]));
    }

    public function test_both_default_messages_are_greetings_with_a_link_and_differ(): void
    {
        foreach ([FonnteSettings::DEFAULT_TEMPLATE, FonnteSettings::DEFAULT_REPLY_TEMPLATE] as $template) {
            $this->assertStringStartsWith("Dear Tim Helpdesk,\n", $template);
            $this->assertStringContainsString(FonnteSettings::LINK_PLACEHOLDER, $template);
        }
        $this->assertNotSame(FonnteSettings::DEFAULT_TEMPLATE, FonnteSettings::DEFAULT_REPLY_TEMPLATE);
    }

    public function test_card_of_a_forwarded_email_is_not_left_empty(): void
    {
        DB::table('staging_tickets')->insert([
            'id' => 1, 'customer_id' => 1, 'status' => 'unvalidated', 'channel' => 'email', 'created_at' => now(),
            'email_body_html' => '<div id="divRplyFwdMsg">From: x</div><div>Isi email yang diteruskan ada di bawah penanda.</div>',
        ]);

        $card = app(EmailCard::class)->forOutbox(new WhatsappOutbox(['event_type' => WhatsappOutbox::EVENT_VALIDATION, 'source_id' => 1]));

        $this->assertStringContainsString('Isi email yang diteruskan', $card['body']);
    }

    public function test_very_long_card_stays_within_a_readable_height(): void
    {
        $this->requireImages();
        $renderer = app(CardRenderer::class);
        $card = ['body' => str_repeat("baris panjang sekali &#65; " . str_repeat('x', 300) . "\n", 60)] + app(EmailCard::class)->sample();

        [$width, $height] = getimagesizefromstring($renderer->render($card));

        $this->assertSame(1000, $width);
        $this->assertLessThan(1300, $height);
    }

    public function test_events_older_than_a_day_are_never_queued(): void
    {
        // Mis. impor tiket, parent customer diubah, atau scheduler lama mati.
        $this->staging(1, 1, createdAt: now()->subHours(25));
        $this->staging(2, 1, createdAt: now()->subHours(23));
        $this->ticket(10, 1);
        $this->message(1, 10, createdAt: now()->subDays(90));
        $this->message(2, 10);

        $this->assertSame(2, $this->service->collect());
        $this->assertSame([2, 2], WhatsappOutbox::pluck('source_id')->all());
    }

    public function test_a_large_backlog_is_inserted_in_chunks(): void
    {
        foreach (range(1, 1200) as $id) {
            $this->staging($id, 1);
        }
        $inserts = 0;
        DB::listen(function ($query) use (&$inserts) {
            $inserts += str_contains($query->sql, 'into "whatsapp_outbox"') ? 1 : 0;
        });

        $this->assertSame(1200, $this->service->collect());
        $this->assertSame(3, $inserts);
    }

    public function test_a_waiting_message_follows_the_rule_as_it_is_now(): void
    {
        $this->staging(1, 1);
        $this->ticket(10, 1);
        $this->message(2, 10);
        $this->service->collect();

        // Aturan grup dikoreksi sebelum pesannya terkirim.
        $this->configure(['routes' => [$this->route(self::GROUP, [9])]]);

        $this->assertSame(2, $this->service->flush()['skipped']);
        Http::assertNothingSent();
        $this->assertSame('The customer rule of this group no longer covers this message.', WhatsappOutbox::value('last_error'));
    }

    public function test_admins_are_told_once_when_sending_keeps_failing_and_again_when_it_gives_up(): void
    {
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => false, 'reason' => 'device disconnected'])]);
        Carbon::setTestNow('2026-12-05 09:00:00');
        $this->staging(1, 1);
        $this->staging(2, 1);
        $this->service->collect();

        $this->service->flush();
        Carbon::setTestNow('2026-12-05 09:02:00');
        $this->service->flush();
        $this->assertSame(0, DB::table('notifications')->count(), 'two failures can be a passing hiccup');

        Carbon::setTestNow('2026-12-05 09:10:00');
        $this->service->flush();
        $this->service->flush();
        // Satu per EC Administrator (2 orang), bukan satu per pesan atau per run.
        $this->assertSame([101, 102], DB::table('notifications')->orderBy('employee_id')->pluck('employee_id')->all());
        $first = DB::table('notifications')->first();
        $this->assertSame(['whatsapp_alert', '/admin/whatsapp-settings'], [$first->type, $first->link]);
        $this->assertStringContainsString('2 WhatsApp message(s) are not going through', $first->preview);
        $this->assertStringContainsString('device disconnected', $first->preview);

        foreach (range(1, 12) as $step) {
            Carbon::setTestNow(Carbon::parse('2026-12-05 10:00:00')->addHours($step * 13));
            $this->service->flush();
        }

        $this->assertSame(2, WhatsappOutbox::where('status', WhatsappOutbox::FAILED)->count());
        $this->assertSame(2, DB::table('notifications')->where('preview', 'like', '%stopped retrying%')->count());
    }

    public function test_admins_are_told_when_the_token_can_no_longer_be_read(): void
    {
        $this->configure(['token' => 'bukan-hasil-enkripsi']);

        $this->service->flush();
        $this->service->flush();

        $this->assertSame(2, DB::table('notifications')->count());
        $this->assertStringContainsString('token cannot be read', DB::table('notifications')->value('preview'));
    }

    public function test_retry_all_requeues_failed_messages_only_while_the_integration_is_on(): void
    {
        $this->staging(1, 1);
        $this->staging(2, 1);
        $this->service->collect();
        WhatsappOutbox::query()->update(['status' => WhatsappOutbox::FAILED, 'attempts' => 8]);

        $this->configure(['enabled' => false]);
        app(WhatsappSettingsController::class)->retryAll();
        $this->assertSame(2, WhatsappOutbox::where('status', WhatsappOutbox::FAILED)->count());

        $this->configure(['enabled' => true]);
        app(WhatsappSettingsController::class)->retryAll();
        $this->assertSame(2, WhatsappOutbox::where('status', WhatsappOutbox::PENDING)->where('attempts', 0)->count());
    }

    public function test_pasting_the_token_again_keeps_the_events_that_were_waiting(): void
    {
        $this->configure(['token' => 'bukan-hasil-enkripsi']);
        $this->staging(1, 1);

        $this->saveSettings(['fonnte_token' => 'token-baru', 'enabled' => '1']);

        $this->assertSame(0, FonnteSettings::all()['baseline_staging_id']);
        $this->assertSame(1, $this->service->collect());
    }

    public function test_saving_moves_the_baseline_and_keeps_events_found_under_the_old_rules(): void
    {
        $this->staging(1, 1);

        $this->saveSettings(['enabled' => '1']);

        $this->assertSame(1, FonnteSettings::all()['baseline_staging_id']);
        $this->assertSame([1], WhatsappOutbox::pluck('source_id')->all());
    }

    public function test_a_broken_token_is_refused_when_saving(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);

        $this->saveSettings(['fonnte_token' => "abc\x01def"]);
    }

    public function test_switching_off_during_a_run_stops_the_remaining_messages(): void
    {
        $this->staging(1, 1);
        $this->staging(2, 1);
        $this->service->collect();
        Http::fake(function () {
            $this->configure(['enabled' => false]);

            return Http::response(['status' => true, 'id' => ['1']]);
        });

        $this->assertSame(1, $this->service->flush()['sent']);
        $this->assertSame(1, WhatsappOutbox::where('status', WhatsappOutbox::PENDING)->count());
    }

    public function test_retry_all_leaves_messages_that_may_already_have_arrived(): void
    {
        $this->staging(1, 1);
        $this->staging(2, 1);
        $this->service->collect();
        WhatsappOutbox::query()->update(['status' => WhatsappOutbox::FAILED, 'last_error' => 'device disconnected']);
        WhatsappOutbox::where('source_id', 2)->update(['last_error' => HelpdeskWhatsappService::INTERRUPTED]);

        app(WhatsappSettingsController::class)->retryAll();

        $this->assertSame([1], WhatsappOutbox::where('status', WhatsappOutbox::PENDING)->pluck('source_id')->all());
    }

    public function test_a_task_that_stopped_running_is_reported_as_stale(): void
    {
        $build = new \ReflectionMethod(\App\Services\ScheduleMonitorService::class, 'buildStatusEntry');
        $row = fn (string $when) => (object) ['last_finished_at' => $when, 'last_started_at' => $when];
        $meta = ['stale_after_minutes' => 15];

        $this->assertTrue($build->invoke(null, 'x', $meta, $row(now()->subHour()->toDateTimeString()))['is_stale']);
        $this->assertFalse($build->invoke(null, 'x', $meta, $row(now()->subMinutes(5)->toDateTimeString()))['is_stale']);
    }

    public function test_alerts_also_reach_the_admin_group_once_the_gateway_recovers(): void
    {
        $this->configure(['admin_group_id' => '999@g.us', 'admin_group_name' => 'Admin']);
        $down = true;
        $sentTo = [];
        Http::fake(function ($request) use (&$down, &$sentTo) {
            if (!$down) {
                $sentTo[] = collect($request->data())->firstWhere('name', 'target')['contents'];
            }

            return Http::response($down ? ['status' => false, 'reason' => 'device disconnected'] : ['status' => true, 'id' => ['1']]);
        });
        Carbon::setTestNow('2026-12-05 09:00:00');
        $this->staging(1, 1);
        $this->service->collect();
        foreach (['09:00', '09:02', '09:10', '09:11'] as $time) {
            Carbon::setTestNow("2026-12-05 {$time}:00");
            $this->service->flush();
        }

        $alert = WhatsappOutbox::where('event_type', WhatsappOutbox::EVENT_ADMIN_ALERT)->sole();
        $this->assertSame('999@g.us', $alert->target);
        $this->assertStringContainsString('1 pesan WhatsApp belum terkirim', $alert->message);
        $this->assertStringContainsString('https://eco.example.test/admin/whatsapp-settings', $alert->message);

        $down = false;
        Carbon::setTestNow('2026-12-05 12:00:00');
        $this->service->flush();

        $this->assertSame(['999@g.us', self::GROUP], $sentTo, 'the admin alert goes first');
        $this->assertSame(WhatsappOutbox::SENT, $alert->refresh()->status);
    }

    public function test_a_flapping_gateway_does_not_flood_the_admin_group(): void
    {
        $this->configure(['admin_group_id' => '999@g.us']);
        $down = true;
        Http::fake(function () use (&$down) {
            return Http::response($down ? ['status' => false, 'reason' => 'device disconnected'] : ['status' => true, 'id' => ['1']]);
        });
        $this->staging(1, 1);
        $this->service->collect();
        $stuck = fn () => WhatsappOutbox::where('event_type', '!=', WhatsappOutbox::EVENT_ADMIN_ALERT)
            ->update(['status' => WhatsappOutbox::PENDING, 'attempts' => 2, 'next_attempt_at' => null]);
        $alerts = fn () => WhatsappOutbox::where('event_type', WhatsappOutbox::EVENT_ADMIN_ALERT);

        // Putus, pulih, putus lagi dalam waktu singkat: tetap satu peringatan.
        foreach ([['09:00', true], ['09:20', false], ['09:40', true]] as [$time, $isDown]) {
            Carbon::setTestNow("2026-12-05 {$time}:00");
            $down = $isDown;
            $stuck();
            $this->service->flush();
        }
        $this->assertSame(2, DB::table('notifications')->count(), 'one per EC Administrator');
        $this->assertSame(1, $alerts()->count());

        // Lewat jeda: yang baru menggantikan yang masih menunggu, tidak menumpuk.
        $alerts()->update(['status' => WhatsappOutbox::PENDING, 'next_attempt_at' => '2030-01-01 00:00:00']);
        \Illuminate\Support\Facades\Cache::flush();
        Carbon::setTestNow('2026-12-05 16:00:00');
        $stuck();
        $this->service->flush();

        $this->assertSame(1, $alerts()->where('status', WhatsappOutbox::PENDING)->count());
        $this->assertSame(1, WhatsappOutbox::where('last_error', 'Replaced by a newer alert.')->count());
    }

    public function test_retry_all_leaves_old_admin_alerts_alone(): void
    {
        DB::table('whatsapp_outbox')->insert([
            'event_type' => WhatsappOutbox::EVENT_ADMIN_ALERT, 'source_id' => 1, 'target' => '999@g.us',
            'status' => WhatsappOutbox::FAILED, 'message' => 'x', 'created_at' => now(), 'updated_at' => now(),
        ]);

        app(WhatsappSettingsController::class)->retryAll();

        $this->assertSame(WhatsappOutbox::FAILED, WhatsappOutbox::value('status'));
    }

    public function test_a_failing_admin_group_never_raises_alerts_about_itself(): void
    {
        $this->configure(['admin_group_id' => '999@g.us']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => false, 'reason' => 'not a member'])]);
        DB::table('whatsapp_outbox')->insert([
            'event_type' => WhatsappOutbox::EVENT_ADMIN_ALERT, 'source_id' => 1, 'target' => '999@g.us',
            'status' => WhatsappOutbox::PENDING, 'attempts' => 14, 'message' => 'x', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->service->flush();

        $this->assertSame(WhatsappOutbox::FAILED, WhatsappOutbox::value('status'));
        $this->assertSame(0, DB::table('notifications')->count());
        $this->assertSame(1, WhatsappOutbox::count());
    }

    public function test_an_alert_for_a_removed_admin_group_is_skipped(): void
    {
        DB::table('whatsapp_outbox')->insert([
            'event_type' => WhatsappOutbox::EVENT_ADMIN_ALERT, 'source_id' => 1, 'target' => '999@g.us',
            'status' => WhatsappOutbox::PENDING, 'message' => 'x', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame(1, $this->service->flush()['skipped']);
        Http::assertNothingSent();
    }

    public function test_one_reminder_is_sent_the_day_before_the_package_expires(): void
    {
        $this->configure(['admin_group_id' => '999@g.us']);
        // Bentuk tanggal seperti yang dikirim Fonnte.
        Http::fake(['api.fonnte.com/device' => Http::response(['status' => true, 'expired' => '4 January 2027', 'package' => 'Super'])]);
        $run = function (string $at): string {
            Carbon::setTestNow($at);

            return app(AccountExpiryReminder::class)->run();
        };

        $this->assertSame('expires in 2 days', $run('2027-01-02 09:00:00'));
        $this->assertSame('before 8:00', $run('2027-01-03 07:00:00'));
        $this->assertSame(0, DB::table('notifications')->count());

        $this->assertSame('reminder due', $run('2027-01-03 08:00:00'));
        $run('2027-01-03 09:00:00');
        $run('2027-01-04 09:00:00');

        $this->assertSame(2, DB::table('notifications')->count(), 'one per EC Administrator');
        $message = WhatsappOutbox::where('event_type', WhatsappOutbox::EVENT_ADMIN_ALERT)->sole()->message;
        $this->assertStringContainsString('berakhir *besok*, 4 Januari 2027', $message);

        $this->assertSame('expired', $run('2027-01-05 09:00:00'));
        $this->assertSame(2, WhatsappOutbox::count());
    }

    public function test_the_reminder_works_without_an_admin_group_and_stays_quiet_when_off(): void
    {
        Http::fake(['api.fonnte.com/device' => Http::response(['status' => true, 'expired' => '4 January 2027'])]);
        Carbon::setTestNow('2027-01-03 09:00:00');

        $this->configure(['enabled' => false]);
        $this->assertSame('integration is off', app(AccountExpiryReminder::class)->run());
        Http::assertNothingSent();

        $this->configure(['enabled' => true]);
        app(AccountExpiryReminder::class)->run();
        $this->assertSame([2, 0], [DB::table('notifications')->count(), WhatsappOutbox::count()]);
    }

    public function test_the_admin_group_is_saved_and_can_be_tested(): void
    {
        $this->saveSettings(['enabled' => '1', 'admin_group_id' => '999@g.us', 'admin_group_name' => 'Admin']);
        $this->assertSame(['999@g.us', 'Admin'], [FonnteSettings::all()['admin_group_id'], FonnteSettings::all()['admin_group_name']]);

        $this->fakeAccepted();
        app(WhatsappSettingsController::class)->test(\Illuminate\Http\Request::create('/test', 'POST', ['admin' => '1']));

        Http::assertSent(fn ($request) => collect($request->data())->contains(fn ($part) => $part['name'] === 'target' && $part['contents'] === '999@g.us'));
        Http::assertSentCount(1);
    }

    public function test_the_scheduled_task_is_watched_by_schedule_monitor(): void
    {
        $this->app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $event = collect($this->app->make(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'whatsapp:notify-helpdesk'));

        $this->assertSame('whatsapp-notify-helpdesk', $event?->description);
        $this->assertArrayHasKey('whatsapp-notify-helpdesk', config('schedule_monitor.commands'));
        $this->assertArrayHasKey('whatsapp-check-account', config('schedule_monitor.commands'));
    }

    public function test_card_drops_quoted_history_even_under_a_very_short_reply(): void
    {
        $html = '<p>Sudah ok, thanks</p><blockquote>password SAP Qw3rty!9 dari email lama</blockquote>';
        $plain = "OK sudah bisa\n\nOn Mon, 1 Dec 2026 at 10:00, Helpdesk <help@example.test>\nwrote:\nisi email lama";

        $this->assertSame('Sudah ok, thanks', $this->cardBody($html));
        $this->assertSame('OK sudah bisa', $this->cardBody($plain));
        // Penanda tanpa teks apa pun di atasnya (hanya spasi): email terusan.
        $this->assertSame('isi terusan', $this->cardBody('<p>&nbsp;</p><blockquote>isi terusan</blockquote>'));
    }

    public function test_card_masks_the_common_ways_of_writing_a_secret(): void
    {
        $lines = [
            'PW: Abc123', 'pwd = Abc123', 'Password SAP: Abc123', 'Passwordnya: Abc123', 'Password baru: Abc123',
            'password_baru: Abc123', 'Password adalah Abc123', 'kata sandi nya adalah Abc123', 'Password - Abc123',
            'Password | Abc123', 'Password : Rahasia Sekali Abc123', 'User/Password : budi / Abc123',
            "Password:\nAbc123", 'Kode OTP 481920', 'Password SAP Qw3rty!9', 'API Key: sk-Abc123', 'Token: Abc123',
            'https://budi:Abc123@host.example.test/x',
        ];

        foreach ($lines as $line) {
            $body = $this->cardBody($line);
            $this->assertStringContainsString('******', $body, $line);
            $this->assertDoesNotMatchRegularExpression('/Abc123|481920|Qw3rty/', $body, $line);
        }

        $this->assertSame("Mohon reset password user ini.\nTerima kasih", $this->cardBody("Mohon reset password user ini.\nTerima kasih"));
    }

    public function test_a_deep_link_can_never_point_to_another_site(): void
    {
        config(['app.url' => 'https://eco.example.test']);

        $this->assertSame('/staging-tickets?open=5', IntendedUrl::sanitize('https://eco.example.test/staging-tickets?open=5'));
        foreach (['https://eco.example.test//evil.example/x', '//evil.example/x', '/\\evil.example/x', 'https://evil.example/x', '/..//evil.example/x', '/.//evil.example', '/%2e%2e//evil.example', '/a/..//evil.example'] as $url) {
            $this->assertNull(IntendedUrl::sanitize($url), $url);
        }
    }

    public function test_messages_can_be_saved_and_sent_without_a_link(): void
    {
        $this->saveSettings(['enabled' => 1, 'template' => 'Tiket baru nomor {ticket_number}', 'reply_template' => 'Ada balasan']);

        $saved = FonnteSettings::all();
        $this->assertSame('Tiket baru nomor {ticket_number}', $saved['template']);
        $this->assertSame('Ada balasan', $saved['reply_template']);

        $this->staging(1, 1);
        DB::table('staging_tickets')->where('id', 1)->update(['description' => '[#35640] Uji']);
        $this->fakeAccepted();
        $this->service->collect();
        $this->service->flush();

        $this->assertSame('Tiket baru nomor 35640', WhatsappOutbox::value('message'));
        $this->assertSame(WhatsappOutbox::SENT, WhatsappOutbox::value('status'));
    }

    public function test_an_empty_message_is_still_refused(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->saveSettings(['template' => '']);
    }

    public function test_token_is_stored_encrypted(): void
    {
        $stored = DB::table('app_configs')->where('key', FonnteSettings::KEY)->value('value');

        $this->assertStringNotContainsString('secret-token', $stored);
        $this->assertSame('secret-token', FonnteSettings::token());
    }

    // ── helpers ───────────────────────────────────────────────────────────────

    private function saveSettings(array $input): void
    {
        $request = \Illuminate\Http\Request::create('/admin/whatsapp-settings', 'POST', $input + [
            'routes'         => [['group_id' => self::GROUP, 'group_name' => 'Helpdesk', 'mode' => 'only', 'customer_ids' => [1]]],
            'template'       => 'Baru {link}',
            'reply_template' => 'Balasan {link}',
        ]);
        app()->instance('request', $request);

        app(WhatsappSettingsController::class)->update($request, $this->service);
    }

    private function cardBody(string $source): string
    {
        DB::table('staging_tickets')->where('id', 900)->delete();
        DB::table('staging_tickets')->insert([
            'id' => 900, 'customer_id' => 1, 'status' => 'unvalidated', 'channel' => 'email', 'email_body_html' => $source,
        ]);

        return app(EmailCard::class)->forOutbox(new WhatsappOutbox(['event_type' => WhatsappOutbox::EVENT_VALIDATION, 'source_id' => 900]))['body'];
    }

    public function test_sinergi_link_opens_the_freshdesk_ticket_for_a_sinergi_end_customer(): void
    {
        $this->sinergiCustomer();
        $this->configure(['template' => "Cek: {sinergi_link}", 'reply_template' => "Balasan: {sinergi_link}"]);
        $this->staging(1, 1, 2);
        DB::table('staging_tickets')->where('id', 1)->update(['description' => '[#35640] TEST']);
        $this->ticket(10, 1);
        DB::table('ticket')->where('ticket_id', 10)->update(['description' => '[#35641] TEST']);
        $this->message(20, 10);
        $this->message(21, 10);
        $this->fakeAccepted();

        $this->service->collect();
        $this->service->flush();

        $url = 'https://sinergilestari.freshdesk.com/a/tickets/';
        $this->assertSame("Cek: {$url}35640", WhatsappOutbox::where('event_type', WhatsappOutbox::EVENT_VALIDATION)->value('message'));
        $this->assertSame("Balasan: {$url}35641", WhatsappOutbox::where('source_id', 21)->value('message'));
    }

    public function test_sinergi_link_falls_back_to_the_ecosystem_link(): void
    {
        $this->sinergiCustomer();
        $this->configure(['routes' => [$this->route(self::GROUP, [1, 9])], 'template' => "Cek:\n{sinergi_link}"]);
        // Customer lain dengan nomor di judul, dan tiket Sinergi tanpa nomor.
        $this->staging(1, 9);
        DB::table('staging_tickets')->where('id', 1)->update(['description' => '[#99999] Bukan Sinergi']);
        $this->staging(2, 1);
        $this->fakeAccepted();

        $this->service->collect();
        $this->service->flush();

        $this->assertSame(
            ["Cek:\nhttps://eco.example.test/staging-tickets?open=1", "Cek:\nhttps://eco.example.test/staging-tickets?open=2"],
            WhatsappOutbox::orderBy('source_id')->pluck('message')->all()
        );
    }

    public function test_sinergi_line_is_dropped_when_the_message_already_has_the_link(): void
    {
        $template = "Halo\n{link}\nFreshdesk: {sinergi_link}";

        $this->assertSame("Halo\nL", FonnteSettings::render($template, 'L', '35640'));
        $this->assertSame("Halo\nL", FonnteSettings::render($template, 'L', null, [], true));
        $this->assertSame(
            "Halo\nL\nFreshdesk: https://sinergilestari.freshdesk.com/a/tickets/35640",
            FonnteSettings::render($template, 'L', '35640', [], true)
        );
    }

    public function test_caption_sinergi_group_gets_the_caption_with_subject_and_freshdesk_link(): void
    {
        $this->sinergiCustomer();
        $other = '120363000000000001@g.us';
        $this->configure(['routes' => [
            $this->route(self::GROUP, [1]) + ['message_template' => 'caption_sinergi'],
            $this->route($other, [1]),
        ]]);
        $this->staging(1, 1, 2);
        DB::table('staging_tickets')->where('id', 1)->update(['description' => '[#34032] Pembuatan material baru']);
        $this->ticket(10, 1);
        DB::table('ticket')->where('ticket_id', 10)->update(['description' => '[#34033] Error posting']);
        $this->message(20, 10);
        $this->fakeAccepted();

        $this->service->collect();
        $this->service->flush();

        $url = 'https://sinergilestari.freshdesk.com/a/tickets/';
        $caption = fn (string $subject, string $number) => "Dear Tim AMS,\n\nMohon dibantu cek dan follow up ticket berikut\n{$subject}\n{$url}{$number}\n\nTerima kasih. 🙏";
        $sent = fn (string $group, string $event) => WhatsappOutbox::where('target', $group)->where('event_type', $event)->value('message');

        $this->assertSame($caption('[#34032] Pembuatan material baru', '34032'), $sent(self::GROUP, WhatsappOutbox::EVENT_VALIDATION));
        $this->assertSame($caption('[#34033] Error posting', '34033'), $sent(self::GROUP, WhatsappOutbox::EVENT_EMAIL_REPLY));
        // Grup lain tetap memakai pesan standar.
        $this->assertStringContainsString('Dear Tim Helpdesk', $sent($other, WhatsappOutbox::EVENT_VALIDATION));
        $this->assertStringContainsString('https://eco.example.test/staging-tickets?open=1', $sent($other, WhatsappOutbox::EVENT_VALIDATION));
    }

    public function test_caption_sinergi_for_other_customers_uses_the_ecosystem_link_and_masks_the_subject(): void
    {
        $this->sinergiCustomer();
        $this->configure(['routes' => [$this->route(self::GROUP, [1, 9]) + ['message_template' => 'caption_sinergi']]]);
        $this->staging(1, 9);
        DB::table('staging_tickets')->where('id', 1)->update(['description' => 'Reset password: rahasia123']);
        $this->staging(2, 9); // tanpa judul
        $this->fakeAccepted();

        $this->service->collect();
        $this->service->flush();

        $head = "Dear Tim AMS,\n\nMohon dibantu cek dan follow up ticket berikut\n";
        $this->assertSame(
            $head . "Reset password: ******\nhttps://eco.example.test/staging-tickets?open=1\n\nTerima kasih. 🙏",
            WhatsappOutbox::where('source_id', 1)->value('message')
        );
        $this->assertSame(
            $head . "https://eco.example.test/staging-tickets?open=2\n\nTerima kasih. 🙏",
            WhatsappOutbox::where('source_id', 2)->value('message')
        );
    }

    public function test_the_subject_is_filled_in_one_pass(): void
    {
        $this->assertSame("x {link} y\nL", FonnteSettings::render("{subject}\n{link}", 'L', null, ['{subject}' => 'x {link} y']));
        $this->assertSame('L', FonnteSettings::render("{subject}\n{link}", 'L', null));
    }

    public function test_caption_template_and_the_group_choice_are_saved(): void
    {
        $route = ['group_id' => self::GROUP, 'group_name' => 'Helpdesk', 'mode' => 'only', 'customer_ids' => [1], 'message_template' => 'caption_sinergi'];

        $this->saveSettings(['routes' => [$route], 'caption_template' => "Dear Tim AMS\n{subject}"]);
        $saved = FonnteSettings::all();
        $this->assertSame('caption_sinergi', $saved['routes'][0]['message_template']);
        $this->assertSame("Dear Tim AMS\n{subject}", $saved['caption_template']);

        // Halaman lama tidak mengirim caption: yang tersimpan tetap, grup tanpa pilihan kembali ke standar.
        unset($route['message_template']);
        $this->saveSettings(['routes' => [$route]]);
        $saved = FonnteSettings::all();
        $this->assertSame("Dear Tim AMS\n{subject}", $saved['caption_template']);
        $this->assertSame('standard', $saved['routes'][0]['message_template']);
    }

    public function test_a_blank_caption_is_refused(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->saveSettings(['caption_template' => '']);
    }

    public function test_send_test_sends_the_caption_once_for_a_caption_group(): void
    {
        $this->configure(['routes' => [$this->route(self::GROUP, [1]) + ['message_template' => 'caption_sinergi']]]);
        $this->fakeAccepted();

        app(WhatsappSettingsController::class)->test(\Illuminate\Http\Request::create('/test', 'POST', ['group_id' => self::GROUP]));

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => collect($request->data())->contains(fn ($part) => $part['name'] === 'message'
            && str_contains($part['contents'], 'Dear Tim AMS')
            && str_contains($part['contents'], '#CONTOH #FM #Error')
            && str_contains($part['contents'], 'https://sinergilestari.freshdesk.com/a/tickets/35640')));
    }

    private function sinergiCustomer(): void
    {
        DB::table('customer')->where('customer_id', 1)->update(['customer_code' => 'SML']);
    }

    private function requireImages(): void
    {
        if (!app(CardRenderer::class)->isAvailable()) {
            $this->markTestSkipped('GD with FreeType is not available.');
        }
    }

    private function fakeAccepted(): void
    {
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true, 'id' => ['80367170'], 'detail' => 'success! message in queue'])]);
    }

    private function configure(array $overrides = []): void
    {
        FonnteSettings::save(array_merge(FonnteSettings::all(), [
            'enabled' => true,
            'token'   => FonnteSettings::encryptToken('secret-token'),
            'routes'  => [$this->route(self::GROUP, [1])],
        ], $overrides));
    }

    private function route(string $group, array $customers, string $mode = FonnteSettings::MODE_ONLY): array
    {
        return ['group_id' => $group, 'group_name' => "Group {$group}", 'mode' => $mode, 'customer_ids' => $customers];
    }

    /** @return array<string, list<int>> grup => id sumber yang diantrekan */
    private function queuedPerGroup(): array
    {
        return WhatsappOutbox::orderBy('target')->orderBy('source_id')->get()
            ->groupBy('target')
            ->map(fn ($rows) => $rows->pluck('source_id')->all())
            ->all();
    }

    private function staging(int $id, int $customer, ?int $endCustomer = null, string $status = 'unvalidated', mixed $createdAt = null): void
    {
        DB::table('staging_tickets')->insert([
            'id' => $id, 'customer_id' => $customer, 'end_customer_id' => $endCustomer, 'status' => $status,
            'created_at' => $createdAt ?? now(),
        ]);
    }

    private function ticket(int $id, int $customer, bool $deleted = false): void
    {
        DB::table('ticket')->insert(['ticket_id' => $id, 'customer_id' => $customer, 'deleted_at' => $deleted ? now() : null]);
    }

    private function message(int $id, int $ticket, string $sender = 'customer', string $channel = 'email', bool $internal = false, ?string $messageId = null, mixed $createdAt = null): void
    {
        DB::table('ticket_message')->insert([
            'id' => $id, 'ticket_id' => $ticket, 'sender_type' => $sender, 'channel' => $channel,
            'is_internal_note' => $internal, 'email_message_id' => $messageId ?? "<m{$id}>",
            'created_at' => $createdAt ?? now(),
        ]);
    }

    private function createTables(): void
    {
        foreach (['app_configs', 'customer', 'customer_basic_data', 'staging_tickets', 'ticket', 'ticket_message', 'whatsapp_outbox', 'notifications', 'employee_role_assignment'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('notifications', function (Blueprint $t) {
            $t->id();
            foreach (['employee_id', 'customer_id', 'ticket_id', 'message_id', 'from_employee_id'] as $column) {
                $t->unsignedBigInteger($column)->nullable();
            }
            foreach (['type', 'from_name', 'preview', 'link'] as $column) {
                $t->text($column)->nullable();
            }
            $t->boolean('is_read')->default(false);
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
        Schema::create('employee_role_assignment', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('role_id');
        });
        // Dua EC Administrator (role 1) dan satu karyawan biasa.
        DB::table('employee_role_assignment')->insert([
            ['employee_id' => 101, 'role_id' => 1],
            ['employee_id' => 102, 'role_id' => 1],
            ['employee_id' => 103, 'role_id' => 2],
        ]);

        Schema::create('app_configs', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->string('description')->nullable();
            $t->timestamps();
        });
        Schema::create('customer', function (Blueprint $t) {
            $t->unsignedBigInteger('customer_id')->primary();
            $t->unsignedBigInteger('parent_customer_id')->nullable();
            $t->string('customer_code')->nullable();
        });
        Schema::create('customer_basic_data', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id');
            $t->string('name_1')->nullable();
        });
        DB::table('customer_basic_data')->insert(['customer_id' => 1, 'name_1' => 'PT Contoh']);
        Schema::create('staging_tickets', function (Blueprint $t) {
            $t->unsignedBigInteger('id')->primary();
            foreach (['description', 'name', 'sender_name', 'submitted_by_email', 'cc_emails', 'body', 'email_body_html', 'channel'] as $column) {
                $t->text($column)->nullable();
            }
            $t->timestamp('created_at')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('end_customer_id')->nullable();
            $t->string('status');
            $t->unsignedBigInteger('ticket_id')->nullable();
            $t->string('email_message_id')->nullable();
        });
        Schema::create('ticket', function (Blueprint $t) {
            $t->unsignedBigInteger('ticket_id')->primary();
            $t->string('subject')->nullable();
            $t->string('description')->nullable();
            $t->string('ticket_number')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('end_customer_id')->nullable();
            $t->timestamp('deleted_at')->nullable();
        });
        Schema::create('ticket_message', function (Blueprint $t) {
            $t->unsignedBigInteger('id')->primary();
            $t->unsignedBigInteger('ticket_id');
            $t->string('sender_type');
            foreach (['sender_name', 'sender_email', 'message', 'message_html', 'cc_emails'] as $column) {
                $t->text($column)->nullable();
            }
            $t->timestamp('created_at')->nullable();
            $t->string('channel')->nullable();
            $t->boolean('is_internal_note')->default(false);
            $t->string('email_message_id')->nullable();
        });

        (require base_path('database/migrations/2026_12_05_000001_create_whatsapp_outbox_table.php'))->up();
        (require base_path('database/migrations/2026_12_05_000003_add_group_to_whatsapp_outbox.php'))->up();
    }
}
