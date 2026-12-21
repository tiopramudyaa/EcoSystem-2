<?php

namespace Tests\Unit;

use App\Services\PowerAutomateService;
use App\Services\Teams\TeamsOutboxService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Fase 3 mention/reply: flow 7 membalas id pesan Teams lewat aksi Response, dan
 * EcoSystem tetap jalan dengan flow lama yang hanya membalas 202. Semua kasus
 * di sini berhenti sebelum menyentuh database.
 */
class TeamsOutboxMessageIdTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.power_automate.enabled'            => true,
            'services.power_automate.secret'             => 'rahasia',
            'services.power_automate.allowed_submitters' => null,
            'services.power_automate.flows.' . PowerAutomateService::FLOW_TEAMS_POST_MESSAGE => 'https://flow.test/7',
        ]);
    }

    public function test_id_diambil_dari_balasan_flow_baru(): void
    {
        $this->assertSame('1789614743752', TeamsOutboxService::messageIdFromResponse(200, ['message_id' => '1789614743752']));
    }

    public function test_id_berupa_angka_json_tetap_diterima(): void
    {
        $this->assertSame('1789614743752', TeamsOutboxService::messageIdFromResponse(200, ['message_id' => 1789614743752]));
    }

    public function test_flow_lama_202_tanpa_isi_menghasilkan_null(): void
    {
        $this->assertNull(TeamsOutboxService::messageIdFromResponse(202, null));
        $this->assertNull(TeamsOutboxService::messageIdFromResponse(202, ['message_id' => '1789614743752']));
    }

    public function test_id_kosong_atau_bukan_angka_dibuang(): void
    {
        $this->assertNull(TeamsOutboxService::messageIdFromResponse(200, ['message_id' => '']));
        $this->assertNull(TeamsOutboxService::messageIdFromResponse(200, ['message_id' => null]));
        $this->assertNull(TeamsOutboxService::messageIdFromResponse(200, ['message_id' => "@{variables('teams_message_id')}"]));
        $this->assertNull(TeamsOutboxService::messageIdFromResponse(200, []));
    }

    public function test_balasan_flow_dikembalikan_ke_pemanggil(): void
    {
        Http::fake(['flow.test/*' => Http::response(['message_id' => '1789614743752'], 200)]);

        $response = app(PowerAutomateService::class)
            ->dispatchForResponse(PowerAutomateService::FLOW_TEAMS_POST_MESSAGE, ['chat' => ['id' => '19:x']], 30);

        $this->assertNotNull($response);
        $this->assertSame('1789614743752', $response->json('message_id'));
    }

    public function test_gagal_5xx_tidak_diulang_supaya_pesan_tidak_dobel(): void
    {
        Http::fake(['flow.test/*' => Http::response('', 502)]);

        $response = app(PowerAutomateService::class)
            ->dispatchForResponse(PowerAutomateService::FLOW_TEAMS_POST_MESSAGE, ['chat' => ['id' => '19:x']], 30);

        $this->assertSame(502, $response?->status());
        Http::assertSentCount(1);
    }

    public function test_throttle_429_tetap_diulang(): void
    {
        Http::fake(['flow.test/*' => Http::sequence()
            ->push('', 429)
            ->push(['message_id' => '1789614743752'], 200)]);

        $response = app(PowerAutomateService::class)
            ->dispatchForResponse(PowerAutomateService::FLOW_TEAMS_POST_MESSAGE, ['chat' => ['id' => '19:x']], 30);

        $this->assertSame(200, $response?->status());
        Http::assertSentCount(2);
    }

    public function test_dispatch_biasa_tetap_mengulang_5xx(): void
    {
        Http::fake(['flow.test/*' => Http::response('', 502)]);

        $this->assertFalse(app(PowerAutomateService::class)
            ->dispatch(PowerAutomateService::FLOW_TEAMS_POST_MESSAGE, ['chat' => ['id' => '19:x']]));

        // retry(2) = dua percobaan total, perilaku lama flow lain.
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $r->header('X-EcoSystem-Secret') === ['rahasia']);
    }
}
