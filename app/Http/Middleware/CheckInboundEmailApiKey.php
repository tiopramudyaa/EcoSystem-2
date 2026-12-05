<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kunci API untuk endpoint relay email (/api/inbound/email).
 * Hanya dari header X-Api-Key, tidak dari query string, supaya kunci
 * tidak tercatat di access log.
 */
class CheckInboundEmailApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $apiKey   = (string) $request->header('X-Api-Key', '');
        $expected = (string) config('services.inbound_email.api_key', '');

        if ($expected === '' || $apiKey === '' || !hash_equals($expected, $apiKey)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: invalid or missing API key',
            ], 401);
        }

        return $next($request);
    }
}
