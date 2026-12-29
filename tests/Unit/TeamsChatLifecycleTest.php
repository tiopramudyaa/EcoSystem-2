<?php

namespace Tests\Unit;

use App\Models\TicketTeamsChat;
use App\Services\Teams\TeamsChatLifecycleService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Group chat tiket dihapus dari Teams saat tiket Closed/Cancelled dan
 * dipulihkan saat dibuka lagi (keputusan 21 Des 2026). Graph dipalsukan.
 */
class TeamsChatLifecycleTest extends TestCase
{
    private const CHAT = '19:abc@thread.v2';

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

        foreach (['ticket', 'ticket_teams_chat', 'teams_outbox'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::create('ticket', function ($t) {
            $t->id('ticket_id');
            $t->string('ticket_number')->nullable();
            $t->string('status')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('ticket_teams_chat', function ($t) {
            $t->id();
            $t->unsignedBigInteger('ticket_id')->unique();
            $t->string('chat_id')->unique();
            $t->string('topic')->nullable();
            $t->string('files_folder_id')->nullable();
            $t->string('created_via')->default('graph');
            $t->boolean('sync_enabled')->default(true);
            $t->timestamp('last_message_at')->nullable();
            $t->timestamp('last_polled_at')->nullable();
            $t->unsignedInteger('poll_failures')->default(0);
            $t->timestamp('chat_deleted_at')->nullable();
            $t->string('lifecycle_error', 500)->nullable();
            $t->timestamp('close_cleanup_armed_at')->nullable();
            $t->timestamps();
        });
        Schema::create('teams_outbox', function ($t) {
            $t->id();
            $t->unsignedBigInteger('ticket_id');
            $t->string('chat_id');
            $t->unsignedBigInteger('ticket_message_id')->unique();
            $t->json('payload');
            $t->string('status')->default('pending');
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->text('last_error')->nullable();
            $t->dateTime('sent_at')->nullable();
            $t->timestamps();
        });

        config([
            'services.teams_sync.enabled'               => true,
            'services.teams_sync.delete_closed_chats'   => true,
            'services.microsoft_graph_teams.tenant_id'  => 'tenant',
            'services.microsoft_graph_teams.client_id'  => 'client',
            'services.microsoft_graph_teams.client_secret' => 'secret',
            'services.microsoft_graph_teams.base_url'   => 'https://graph.microsoft.com/v1.0',
        ]);
        Cache::flush();
    }

    private function ticket(string $status): int
    {
        return DB::table('ticket')->insertGetId(['ticket_number' => '2612' . random_int(1000, 9999), 'status' => $status]);
    }

    private function chat(int $ticketId, array $attrs = []): TicketTeamsChat
    {
        return TicketTeamsChat::create(array_merge([
            'ticket_id' => $ticketId,
            'chat_id'   => self::CHAT,
            'topic'     => 'uji',
            // Sudah ditandai: tiketnya pernah terlihat terbuka saat fitur aktif.
            'close_cleanup_armed_at' => now()->subDay(),
        ], $attrs));
    }

    private function fakeGraph(int $status = 204): void
    {
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            'graph.microsoft.com/*'       => Http::response($status === 204 ? null : ['error' => ['code' => 'Forbidden']], $status),
        ]);
    }

    private function service(): TeamsChatLifecycleService
    {
        return app(TeamsChatLifecycleService::class);
    }

    public function test_hanya_chat_tiket_tertutup_yang_dihapus(): void
    {
        $this->chat($this->ticket('closed'));
        $armed = ['close_cleanup_armed_at' => now()->subDay()];
        TicketTeamsChat::create(['ticket_id' => $this->ticket('cancelled'), 'chat_id' => '19:dua@thread.v2'] + $armed);
        TicketTeamsChat::create(['ticket_id' => $this->ticket('inprocess'), 'chat_id' => '19:tiga@thread.v2'] + $armed);
        TicketTeamsChat::create(['ticket_id' => $this->ticket('waiting_to_confirmation'), 'chat_id' => '19:empat@thread.v2'] + $armed);

        $this->assertEqualsCanonicalizing(
            [self::CHAT, '19:dua@thread.v2'],
            $this->service()->deletable()->pluck('chat_id')->all()
        );
    }

    public function test_hapus_memanggil_delete_graph_dan_mematikan_sinkron(): void
    {
        $this->fakeGraph();
        $chat = $this->chat($this->ticket('closed'));

        $this->assertSame('deleted', $this->service()->delete($chat));

        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE'
            && str_contains($r->url(), '/chats/' . rawurlencode(self::CHAT)));

        $chat->refresh();
        $this->assertNotNull($chat->chat_deleted_at);
        $this->assertFalse($chat->sync_enabled);
        $this->assertNull($chat->lifecycle_error);
        $this->assertCount(0, $this->service()->deletable());
    }

    public function test_chat_yang_sudah_tidak_ada_dianggap_terhapus(): void
    {
        $this->fakeGraph(404);
        $chat = $this->chat($this->ticket('closed'));

        $this->assertSame('deleted', $this->service()->delete($chat));
        $this->assertNotNull($chat->refresh()->chat_deleted_at);
    }

    public function test_izin_belum_ada_tercatat_dan_ditahan_sebelum_dicoba_lagi(): void
    {
        $this->fakeGraph(403);
        $chat = $this->chat($this->ticket('closed'));

        $this->assertSame('failed', $this->service()->delete($chat));

        $chat->refresh();
        $this->assertNull($chat->chat_deleted_at);
        $this->assertTrue($chat->sync_enabled);
        $this->assertStringContainsString('Chat.ManageDeletion.All', $chat->lifecycle_error);
        $this->assertCount(0, $this->service()->deletable(), 'ditahan selama jeda coba-ulang');

        $this->travel(TeamsChatLifecycleService::RETRY_AFTER_MINUTES + 1)->minutes();
        $this->assertCount(1, $this->service()->deletable());
    }

    public function test_menunggu_pesan_yang_masih_di_antrean(): void
    {
        $this->fakeGraph();
        $ticketId = $this->ticket('closed');
        $chat     = $this->chat($ticketId);

        DB::table('teams_outbox')->insert([
            'ticket_id' => $ticketId, 'chat_id' => self::CHAT, 'ticket_message_id' => 1,
            'payload' => '{}', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame('waiting', $this->service()->delete($chat));
        Http::assertNothingSent();

        // Antrean yang macet terlalu lama tidak lagi ditunggu.
        $this->travel(TeamsChatLifecycleService::OUTBOX_WAIT_MINUTES + 1)->minutes();
        $this->assertSame('deleted', $this->service()->delete($chat->refresh()));
    }

    public function test_tiket_dibuka_lagi_chat_dipulihkan(): void
    {
        $this->fakeGraph();
        $ticketId = $this->ticket('inprocess');
        $chat     = $this->chat($ticketId, ['chat_deleted_at' => now()->subDay(), 'sync_enabled' => false]);

        $this->assertSame([$chat->id], $this->service()->restorable()->pluck('id')->all());
        $this->assertSame('restored', $this->service()->restore($chat));

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_ends_with($r->url(), '/teamwork/deletedChats/' . rawurlencode(self::CHAT) . '/undoDelete')
            && $r->body() === '{}');

        $chat->refresh();
        $this->assertNull($chat->chat_deleted_at);
        $this->assertTrue($chat->sync_enabled);
        $this->assertNotNull($chat->last_message_at, 'kursor polling dimajukan');
    }

    public function test_chat_yang_sudah_hidup_lagi_tidak_dibuatkan_grup_baru(): void
    {
        Http::fake([
            'login.microsoftonline.com/*'          => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            'graph.microsoft.com/*/teamwork/*'     => Http::response(['error' => ['code' => 'NotFound']], 404),
            'graph.microsoft.com/*/chats/*'        => Http::response(['id' => self::CHAT, 'topic' => 'uji']),
        ]);
        $chat = $this->chat($this->ticket('inprocess'), ['chat_deleted_at' => now()->subDay(), 'sync_enabled' => false]);

        $this->assertSame('restored', $this->service()->restore($chat));
        $this->assertSame(1, TicketTeamsChat::count());
        $this->assertSame(self::CHAT, $chat->refresh()->chat_id);
        $this->assertNull($chat->chat_deleted_at);
    }

    public function test_chat_yang_tidak_bisa_dipulihkan_dibuatkan_grup_baru(): void
    {
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            'graph.microsoft.com/*'       => Http::response(['error' => ['code' => 'NotFound']], 404),
        ]);

        // Onboarding asli memanggil Power Automate; di sini cukup buktikan ia
        // dipanggil untuk tiket ini setelah baris lama dibuang.
        $this->app->instance(\App\Services\Teams\TicketTeamsOnboardingService::class, new class extends \App\Services\Teams\TicketTeamsOnboardingService {
            public function onboard(\App\Models\Ticket $ticket, array $sessionUser, ?\App\Models\TicketMessage $firstMessage = null, string $firstMessageKind = self::FIRST_MESSAGE_CUSTOMER, string $logContext = ''): void
            {
                TicketTeamsChat::create(['ticket_id' => $ticket->ticket_id, 'chat_id' => '19:baru@thread.v2']);
            }
        });

        $chat = $this->chat($this->ticket('inprocess'), ['chat_deleted_at' => now()->subDays(40), 'sync_enabled' => false]);

        $this->assertSame('recreated', $this->service()->restore($chat));
        $this->assertSame(['19:baru@thread.v2'], TicketTeamsChat::pluck('chat_id')->all());
    }

    public function test_chat_tiket_yang_masih_tertutup_tidak_dipulihkan(): void
    {
        $this->chat($this->ticket('closed'), ['chat_deleted_at' => now(), 'sync_enabled' => false]);

        $this->assertCount(0, $this->service()->restorable());
    }

    public function test_command_tidak_menyentuh_apa_pun_saat_fitur_mati(): void
    {
        config(['services.teams_sync.delete_closed_chats' => false]);
        Http::fake();
        $this->chat($this->ticket('closed'));

        $this->artisan('teams:cleanup-chats')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertNull(TicketTeamsChat::first()->chat_deleted_at);
    }

    public function test_command_menghapus_dan_memulihkan(): void
    {
        $this->fakeGraph();
        $this->chat($this->ticket('closed'));
        TicketTeamsChat::create([
            'ticket_id' => $this->ticket('inprocess'), 'chat_id' => '19:buka@thread.v2',
            'chat_deleted_at' => now()->subHour(), 'sync_enabled' => false,
        ]);

        $this->artisan('teams:cleanup-chats')
            ->expectsOutputToContain('restored: 1')
            ->assertSuccessful();

        $this->assertNotNull(TicketTeamsChat::where('chat_id', self::CHAT)->first()->chat_deleted_at);
        $this->assertNull(TicketTeamsChat::where('chat_id', '19:buka@thread.v2')->first()->chat_deleted_at);
    }

    public function test_chat_tiket_yang_sudah_tutup_sebelum_fitur_aktif_dibiarkan(): void
    {
        $this->fakeGraph();
        $buka = $this->ticket('inprocess');
        $this->chat($this->ticket('closed'), ['close_cleanup_armed_at' => null]);
        TicketTeamsChat::create(['ticket_id' => $buka, 'chat_id' => '19:buka@thread.v2']);

        $this->artisan('teams:cleanup-chats')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertNull(TicketTeamsChat::where('chat_id', self::CHAT)->first()->close_cleanup_armed_at);
        $this->assertNotNull(TicketTeamsChat::where('chat_id', '19:buka@thread.v2')->first()->close_cleanup_armed_at);

        // Tiket yang terlihat terbuka lalu ditutup: chat-nya dihapus di sapuan berikutnya.
        DB::table('ticket')->where('ticket_id', $buka)->update(['status' => 'closed']);
        $this->artisan('teams:cleanup-chats')->assertSuccessful();

        $this->assertNull(TicketTeamsChat::where('chat_id', self::CHAT)->first()->chat_deleted_at);
        $this->assertNotNull(TicketTeamsChat::where('chat_id', '19:buka@thread.v2')->first()->chat_deleted_at);
    }

    public function test_dry_run_tidak_menandai(): void
    {
        Http::fake();
        TicketTeamsChat::create(['ticket_id' => $this->ticket('inprocess'), 'chat_id' => '19:buka@thread.v2']);

        $this->artisan('teams:cleanup-chats', ['--dry-run' => true])->assertSuccessful();

        $this->assertNull(TicketTeamsChat::first()->close_cleanup_armed_at);
    }
}
