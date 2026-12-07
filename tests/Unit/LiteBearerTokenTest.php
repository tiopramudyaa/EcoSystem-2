<?php

namespace Tests\Unit;

use App\Support\LiteBearerToken;
use Tests\TestCase;

/**
 * Token Lite API harus bertanda tangan: tanpa itu siapa pun yang tahu ECI
 * karyawan bisa membuat token sendiri dan melewati password dan 2FA.
 */
class LiteBearerTokenTest extends TestCase
{
    public function test_issued_token_verifies_back_to_the_same_eci(): void
    {
        $token = LiteBearerToken::issue('C26070');

        $this->assertSame('C26070', LiteBearerToken::verify($token));
    }

    public function test_forged_unsigned_token_is_rejected(): void
    {
        // Format lama: base64(ECI|timestamp|employee) tanpa tanda tangan.
        $forged = base64_encode('ECI_ADMIN|' . time() . '|employee');

        $this->assertNull(LiteBearerToken::verify($forged));
    }

    public function test_forged_token_with_guessed_signature_is_rejected(): void
    {
        $forged = base64_encode('ECI_ADMIN|' . time() . '|employee|' . str_repeat('a', 64));

        $this->assertNull(LiteBearerToken::verify($forged));
    }

    public function test_tampering_with_the_eci_invalidates_the_signature(): void
    {
        $parts    = explode('|', base64_decode(LiteBearerToken::issue('C26070')));
        $parts[0] = 'ECI_ADMIN';

        $this->assertNull(LiteBearerToken::verify(base64_encode(implode('|', $parts))));
    }

    public function test_tampering_with_the_timestamp_invalidates_the_signature(): void
    {
        $old      = time() - 10 * 86400;
        $parts    = explode('|', base64_decode(LiteBearerToken::issue('C26070', $old)));
        $parts[1] = (string) time();

        $this->assertNull(LiteBearerToken::verify(base64_encode(implode('|', $parts))));
    }

    public function test_expired_token_is_rejected_even_with_a_valid_signature(): void
    {
        $token = LiteBearerToken::issue('C26070', time() - LiteBearerToken::TTL - 5);

        $this->assertNull(LiteBearerToken::verify($token));
    }

    public function test_token_still_valid_just_before_expiry(): void
    {
        $token = LiteBearerToken::issue('C26070', time() - LiteBearerToken::TTL + 30);

        $this->assertSame('C26070', LiteBearerToken::verify($token));
    }

    public function test_token_dated_in_the_future_is_rejected(): void
    {
        $token = LiteBearerToken::issue('C26070', time() + 3600);

        $this->assertNull(LiteBearerToken::verify($token));
    }

    public function test_garbage_input_is_rejected(): void
    {
        $this->assertNull(LiteBearerToken::verify('not base64 !!!'));
        $this->assertNull(LiteBearerToken::verify(''));
        $this->assertNull(LiteBearerToken::verify(base64_encode('only|two')));
    }

    public function test_token_signed_with_another_key_is_rejected(): void
    {
        $token = LiteBearerToken::issue('C26070');

        config(['app.key' => 'base64:' . base64_encode(str_repeat('x', 32))]);

        $this->assertNull(LiteBearerToken::verify($token));
    }

    public function test_forged_bearer_is_unauthorized_on_the_lite_api(): void
    {
        $forged = base64_encode('ECI_ADMIN|' . time() . '|employee');

        $this->withHeader('Authorization', 'Bearer ' . $forged)
            ->getJson('/api/lite/auth/me')
            ->assertStatus(401);
    }
}
