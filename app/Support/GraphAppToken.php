<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Microsoft Graph application token (client credentials), kept until shortly before it expires.
 *
 * Before this, every Graph call fetched a fresh token from login.microsoftonline.com (one extra round trip, 12 of them for a
 * single email reply). A token is valid for about an hour, so it is cached for its lifetime minus a safety margin.
 * The cache key includes a hash of tenant, client and secret, so changing any of them in Settings stops using the old token.
 * A failed request is never cached.
 */
final class GraphAppToken
{
    /** Seconds kept back from the lifetime Microsoft reports, so a token never expires mid-request. */
    private const SAFETY_MARGIN = 300;

    /** Used when Microsoft does not report a lifetime. */
    private const FALLBACK_TTL = 1800;

    public static function get(): string
    {
        $tenantId = (string) config('services.microsoft_graph.tenant_id');
        $clientId = (string) config('services.microsoft_graph.client_id');
        $secret   = (string) config('services.microsoft_graph.client_secret');

        $key = 'graph.app_token.' . hash('sha256', $tenantId . '|' . $clientId . '|' . $secret);

        try {
            $cached = Cache::get($key);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        } catch (\Throwable $e) {
            // cache unavailable: fall through and ask Microsoft
        }

        $response = Http::asForm()->post(
            "https://login.microsoftonline.com/{$tenantId}/oauth2/v2.0/token",
            [
                'grant_type'    => 'client_credentials',
                'client_id'     => $clientId,
                'client_secret' => $secret,
                'scope'         => 'https://graph.microsoft.com/.default',
            ]
        );

        if (!$response->successful()) {
            throw new \RuntimeException('Failed to obtain Microsoft Graph access token: ' . $response->body());
        }

        $token = (string) $response->json('access_token');

        if ($token !== '') {
            $lifetime = (int) $response->json('expires_in');
            $ttl      = $lifetime > self::SAFETY_MARGIN ? $lifetime - self::SAFETY_MARGIN : self::FALLBACK_TTL;
            try {
                Cache::put($key, $token, $ttl);
            } catch (\Throwable $e) {
                // not being able to cache only costs the next call a round trip
            }
        }

        return $token;
    }
}
