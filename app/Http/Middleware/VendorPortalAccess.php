<?php

namespace App\Http\Middleware;

use App\Models\Legal\VendorOnboarding\VendorAccount;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VendorPortalAccess
{
    public function handle(Request $request, Closure $next, string $access = 'public'): Response
    {
        abort_unless(config('vendor-portal.enabled'), 404);

        $locale = $request->query('lang');
        if (is_string($locale) && in_array($locale, ['id', 'en'], true)) {
            $request->session()->put('vendor.locale', $locale);
        }
        app()->setLocale($request->session()->get('vendor.locale', 'id'));

        if (!$request->attributes->has(VendorAccount::class)) {
            $session = $request->session()->get('vendor.auth');
            $account = isset($session['id']) ? VendorAccount::find($session['id']) : null;
            if (!$account?->email_verified_at || $account->session_version !== ($session['version'] ?? null)) {
                $request->session()->forget('vendor.auth');
                $account = null;
            }
            $request->attributes->set(VendorAccount::class, $account);
        }

        $account = $request->attributes->get(VendorAccount::class);
        $response = match (true) {
            $access === 'account' && !$account => redirect()->route('vendor.login'),
            $access === 'guest' && $account => redirect()->route('vendor.dashboard'),
            default => $next($request),
        };

        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        return $response;
    }
}
