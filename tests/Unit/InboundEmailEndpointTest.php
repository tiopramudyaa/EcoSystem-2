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
        ]);
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'mailbox'    => 'relay@customer.test',
            'from_email' => 'user@customer.test',
            'subject'    => 'Tidak bisa posting invoice',
            'body_text'  => "Halo tim,\nmohon bantuannya.",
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

    public function test_pengirim_sistem_dilewati_tanpa_error(): void
    {
        $this->postJson('/api/inbound/email', $this->payload(['from_email' => 'postmaster@customer.test']), ['X-Api-Key' => self::KEY])
            ->assertOk()
            ->assertJson(['success' => true, 'status' => 'ignored_system_sender']);
    }
}
