<?php

namespace Tests\Unit;

use App\Support\GraphAppToken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The Microsoft Graph application token is asked for once and reused until shortly before it expires. Every Graph call used to
 * fetch its own token (12 round trips for one email reply).
 */
class GraphAppTokenTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'services.microsoft_graph.tenant_id'     => 'tenant-1',
            'services.microsoft_graph.client_id'     => 'client-1',
            'services.microsoft_graph.client_secret' => 'secret-1',
        ]);
    }

    private function tokenCalls(): int
    {
        return Http::recorded(fn ($request) => str_contains($request->url(), 'login.microsoftonline.com/tenant-1/oauth2/v2.0/token'))->count();
    }

    public function test_the_token_is_requested_once_and_reused(): void
    {
        Http::fake(['login.microsoftonline.com/*' => Http::response(['access_token' => 'tok-a', 'expires_in' => 3599])]);

        $this->assertSame('tok-a', GraphAppToken::get());
        $this->assertSame('tok-a', GraphAppToken::get());
        $this->assertSame('tok-a', GraphAppToken::get());

        $this->assertSame(1, $this->tokenCalls());
    }

    public function test_a_failed_request_is_not_cached(): void
    {
        Http::fake(['login.microsoftonline.com/*' => Http::sequence()
            ->push(['error' => 'invalid_client'], 401)
            ->push(['access_token' => 'tok-b', 'expires_in' => 3599])]);

        try {
            GraphAppToken::get();
            $this->fail('A rejected token request must throw.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Failed to obtain Microsoft Graph access token', $e->getMessage());
        }

        $this->assertSame('tok-b', GraphAppToken::get(), 'the next call asks again instead of replaying the failure');
        $this->assertSame(2, $this->tokenCalls());
    }

    public function test_changing_the_credentials_stops_using_the_old_token(): void
    {
        Http::fake(['login.microsoftonline.com/*' => Http::sequence()
            ->push(['access_token' => 'old-token', 'expires_in' => 3599])
            ->push(['access_token' => 'new-token', 'expires_in' => 3599])]);

        $this->assertSame('old-token', GraphAppToken::get());

        config(['services.microsoft_graph.client_secret' => 'rotated-secret']);

        $this->assertSame('new-token', GraphAppToken::get());
    }
}
