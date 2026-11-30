<?php

namespace App\Http\Middleware;

use App\Models\Legal\SalesCompliance\SalesAccount;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SalesPortalAccess
{
    public function handle(Request $request, Closure $next, string $access = 'public'): Response
    {
        abort_unless(config('sales-portal.enabled'), 404);

        $locale = $request->query('lang');
        if (is_string($locale) && in_array($locale, ['id', 'en'], true)) {
            $request->session()->put('sales.locale', $locale);
        }
        app()->setLocale($request->session()->get('sales.locale', 'id'));

        if (!$request->attributes->has(SalesAccount::class)) {
            $session = $request->session()->get('sales.auth');
            $account = isset($session['id']) ? SalesAccount::find($session['id']) : null;
            if (!$account?->email_verified_at || $account->session_version !== ($session['version'] ?? null)) {
                $request->session()->forget('sales.auth');
                $account = null;
            }
            $request->attributes->set(SalesAccount::class, $account);
        }

        $account = $request->attributes->get(SalesAccount::class);
        $response = match (true) {
            $access === 'account' && !$account => redirect()->route('sales.login'),
            $access === 'guest' && $account => redirect()->route('sales.dashboard'),
            default => $next($request),
        };

        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        return $response;
    }
}
