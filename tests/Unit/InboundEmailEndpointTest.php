<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Pagar endpoint relay email (/api/inbound/email): API key, validasi, dan
 * allowlist mailbox. Semua kasus di sini berhenti sebelum menyentuh database.
 */
class InboundEmailEndpointTest extends TestCase
{
    private const KEY = 'test-inbound-key';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.inbound_email.api_key'   => self::KEY,
            'services.inbound_email.mailboxes' => [],
            'services.inbound_email.dedup'     => true,
        ]);
    }

    public function test_dedup_mati_internet_message_id_boleh_kosong(): void
    {
        config(['services.inbound_email.dedup' => false]);
        $payload = $this->payload(['from_email' => 'postmaster@customer.test']);
        unset($payload['internet_message_id']);

        $this->postJson('/api/inbound/email', $payload, ['X-Api-Key' => self::KEY])
            ->assertOk()
            ->assertJson(['status' => 'ignored_system_sender']);
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'mailbox'    => 'relay@customer.test',
            'from_email' => 'user@customer.test',
            'subject'    => 'Tidak bisa posting invoice',
            'body_text'  => "Halo tim,\nmohon bantuannya.",
            'internet_message_id' => '<abc123@customer.test>',
        ], $override);
    }

    public function test_tanpa_api_key_ditolak(): void
    {
        $this->postJson('/api/inbound/email', $this->payload())
            ->assertStatus(401);
    }

    public function test_api_key_salah_ditolak(): void
    {
        $this->postJson('/api/inbound/email', $this->payload(), ['X-Api-Key' => 'salah'])
            ->assertStatus(401);
    }

    public function test_api_key_di_query_string_tidak_diterima(): void
    {
        $this->postJson('/api/inbound/email?api_key=' . self::KEY, $this->payload())
            ->assertStatus(401);
    }

    public function test_kunci_belum_diset_menolak_semua(): void
    {
        config(['services.inbound_email.api_key' => null]);

        $this->postJson('/api/inbound/email', $this->payload(), ['X-Api-Key' => ''])
            ->assertStatus(401);
    }

    public function test_from_email_dan_body_wajib(): void
    {
        $this->postJson('/api/inbound/email', ['subject' => 'x'], ['X-Api-Key' => self::KEY])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['from_email', 'body_html', 'body_text']);
    }

    public function test_from_email_harus_alamat_email(): void
    {
        $this->postJson('/api/inbound/email', $this->payload(['from_email' => 'bukan-email']), ['X-Api-Key' => self::KEY])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['from_email']);
    }

    public function test_mailbox_di_luar_allowlist_ditolak(): void
    {
        config(['services.inbound_email.mailboxes' => ['relay@customer.test']]);

        $this->postJson('/api/inbound/email', $this->payload(['mailbox' => 'lain@customer.test']), ['X-Api-Key' => self::KEY])
            ->assertStatus(403);

        $this->postJson('/api/inbound/email', $this->payload(['mailbox' => null]), ['X-Api-Key' => self::KEY])
            ->assertStatus(403);
    }

    public function test_get_tanpa_api_key_ditolak(): void
    {
        $this->getJson('/api/inbound/email?' . http_build_query($this->payload()))
            ->assertStatus(401);
    }

    public function test_post_mewajibkan_internet_message_id(): void
    {
        $payload = $this->payload();
        unset($payload['internet_message_id']);

        $this->postJson('/api/inbound/email', $payload, ['X-Api-Key' => self::KEY])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['internet_message_id']);
    }

    public function test_attachments_harus_array(): void
    {
        $this->postJson('/api/inbound/email', $this->payload(['attachments' => 'bukan json']), ['X-Api-Key' => self::KEY])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['attachments']);

        $this->postJson('/api/inbound/email', $this->payload(['attachments' => ['name' => 'a.pdf']]), ['X-Api-Key' => self::KEY])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['attachments']);
    }

    public function test_attachments_sebagai_string_json_diterima(): void
    {
        $attachments = json_encode([['name' => 'a.pdf', 'contentBytes' => base64_encode('%PDF')]]);

        $this->postJson('/api/inbound/email', $this->payload([
            'from_email'  => 'postmaster@customer.test',
            'attachments' => $attachments,
        ]), ['X-Api-Key' => self::KEY])
            ->assertOk()
            ->assertJson(['status' => 'ignored_system_sender']);
    }

    public function test_get_menolak_attachments(): void
    {
        $query = $this->payload(['attachments' => [['name' => 'a.pdf']]]);

        $this->getJson('/api/inbound/email?' . http_build_query($query), ['X-Api-Key' => self::KEY])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['attachments']);
    }

    public function test_get_mewajibkan_internet_message_id(): void
    {
        $query = $this->payload();
        unset($query['internet_message_id']);

        $this->getJson('/api/inbound/email?' . http_build_query($query), ['X-Api-Key' => self::KEY])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['internet_message_id']);
    }

    public function test_get_menolak_body_html(): void
    {
        $query = $this->payload(['body_html' => '<p>halo</p>', 'internet_message_id' => '<a@b>']);
        unset($query['body_text']);

        $this->getJson('/api/inbound/email?' . http_build_query($query), ['X-Api-Key' => self::KEY])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['body_html', 'body_text']);
    }

    public function test_get_membatasi_panjang_body(): void
    {
        $query = $this->payload(['body_text' => str_repeat('a', 4001), 'internet_message_id' => '<a@b>']);

        $this->getJson('/api/inbound/email?' . http_build_query($query), ['X-Api-Key' => self::KEY])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['body_text']);
    }

    public function test_head_tidak_memproses(): void
    {
        $this->call('HEAD', '/api/inbound/email', $this->payload(['internet_message_id' => '<a@b>']), [], [], ['HTTP_X_API_KEY' => self::KEY])
            ->assertStatus(405);
    }

    public function test_get_pengirim_sistem_dilewati_tanpa_error(): void
    {
        $query = $this->payload(['from_email' => 'postmaster@customer.test', 'internet_message_id' => '<a@b>']);

        $this->getJson('/api/inbound/email?' . http_build_query($query), ['X-Api-Key' => self::KEY])
            ->assertOk()
            ->assertJson(['success' => true, 'status' => 'ignored_system_sender']);
    }

    public function test_pengirim_sistem_dilewati_tanpa_error(): void
    {
        $this->postJson('/api/inbound/email', $this->payload(['from_email' => 'postmaster@customer.test']), ['X-Api-Key' => self::KEY])
            ->assertOk()
            ->assertJson(['success' => true, 'status' => 'ignored_system_sender']);
    }
}
