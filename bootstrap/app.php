<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\CheckAuthToken;
use App\Http\Middleware\CheckJarviesApiKey;
use App\Http\Middleware\CompressJsonResponse;
use App\Http\Middleware\DetectAccessPatterns;
use App\Http\Middleware\DetectAttackPatterns;
use App\Http\Middleware\EnforceTwoFactorForAdmins;
use App\Http\Middleware\ShareMenuPermissions;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            \Illuminate\Support\Facades\Route::prefix('api')
                ->group(base_path('routes/lite.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Trust load balancer / reverse proxy (AWS ALB, Nginx, CloudFront).
        // Tanpa ini, di belakang proxy yang terminate SSL, Laravel melihat request
        // sebagai HTTP biasa sehingga route()/url() menghasilkan URL http:// ->
        // browser memblokirnya sebagai Mixed Content saat halaman dibuka via HTTPS.
        $middleware->trustProxies(
            at: '*',
            headers: \Illuminate\Http\Request::HEADER_X_FORWARDED_FOR
                | \Illuminate\Http\Request::HEADER_X_FORWARDED_HOST
                | \Illuminate\Http\Request::HEADER_X_FORWARDED_PORT
                | \Illuminate\Http\Request::HEADER_X_FORWARDED_PROTO
                | \Illuminate\Http\Request::HEADER_X_FORWARDED_AWS_ELB
        );

        // TAMBAHKAN INI - Exclude API dari CSRF
        $middleware->validateCsrfTokens(except: [
            'api/*',
        ]);

        $middleware->encryptCookies(except: [
            'ecosystem-session',
        ]);
        
        $middleware->web(append: [
            \App\Http\Middleware\EnforceSystemLock::class,
            ShareMenuPermissions::class,
            DetectAttackPatterns::class,
            DetectAccessPatterns::class,
            EnforceTwoFactorForAdmins::class,
            \App\Http\Middleware\BlockDisabledMenus::class,
        ]);

        $middleware->api(append: [
            CompressJsonResponse::class,
            DetectAttackPatterns::class,
            DetectAccessPatterns::class,
            \App\Http\Middleware\BlockDisabledMenus::class,
        ]);

        $middleware->alias([
            'throttle'          => \App\Http\Middleware\ThrottleRequestsPerRoute::class,
            'auth.session'      => CheckAuthToken::class,
            'jarvies.api_key'   => CheckJarviesApiKey::class,
            'external.api_key'  => \App\Http\Middleware\CheckExternalApiKey::class,
            'inbound_email.api_key' => \App\Http\Middleware\CheckInboundEmailApiKey::class,
            'menu'              => \App\Http\Middleware\CheckMenuAccess::class,
            'menu.can'          => \App\Http\Middleware\CheckMenuPermission::class,
            'menu.owner'        => \App\Http\Middleware\CheckMenuOrProjectOwner::class,
            'menu.approver'     => \App\Http\Middleware\CheckMenuOrDesignatedApprover::class,
            'employee.section'  => \App\Http\Middleware\CheckEmployeeSectionAccess::class,
            'customer.section'  => \App\Http\Middleware\CheckCustomerSectionAccess::class,
            'lite.auth'         => \App\Http\Middleware\LiteApiAuth::class,
            'project.editable'  => \App\Http\Middleware\EnsureProjectNotClosed::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Kept out of the session's "old input" when a form fails validation,
        // next to Laravel's own password / password_confirmation / current_password.
        // default_password: the initial password HR sets when an offer is accepted.
        // fonnte_token: the WhatsApp gateway token must not linger in the session.
        $exceptions->dontFlash(['default_password', 'client_secret', 'fonnte_token']);

        // CSRF token expired/invalid (session timeout, stale form tab, dsb).
        // Tanpa ini, Laravel merender halaman 419 langsung sebagai response
        // dari POST tsb (bukan redirect) -> browser mengira halaman itu "hasil
        // POST" -> reload/back kemudian memicu "Confirm Form Resubmission"
        // dan bisa berujung ERR_CACHE_MISS. Redirect back mengembalikan alur
        // ke pola redirect-setelah-POST yang aman untuk reload/back.
        $exceptions->render(function (\Illuminate\Session\TokenMismatchException $e, $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Session expired. Please refresh the page and try again.',
                ], 419);
            }

            return redirect()
                ->back()
                ->withInput($request->except('_token', 'password', 'password_confirmation', 'fonnte_token'))
                ->with('error', 'Your session expired. Please try again.');
        });
    })->create();
