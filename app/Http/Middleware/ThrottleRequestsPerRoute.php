<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * Pengganti alias `throttle` bawaan Laravel.
 *
 * `throttle:N,M` bawaan memakai kunci domain|IP (atau id pengguna) TANPA nama route,
 * jadi semua route ber-throttle berbagi satu penghitung: lima klik di route `60,1`
 * sudah cukup untuk membuat route `login` (`5,1`) menjawab 429 untuk IP yang sama.
 *
 * Di sini setiap route mendapat penghitung sendiri. Dua hal tidak berubah:
 *  - limiter bernama (`throttle:nama`, lewat RateLimiter::for) memakai kuncinya sendiri;
 *  - awalan eksplisit (`throttle:5,1,sales-auth`) berarti route-route itu SENGAJA
 *    berbagi penghitung, jadi dibiarkan.
 */
class ThrottleRequestsPerRoute extends ThrottleRequests
{
    public function handle($request, Closure $next, $maxAttempts = 60, $decayMinutes = 1, $prefix = '')
    {
        // Jumlah argumen menentukan limiter bernama di induk; jangan diubah.
        if (func_num_args() === 3) {
            return parent::handle($request, $next, $maxAttempts);
        }

        if ($prefix === '' && ($route = $request->route())) {
            $prefix = 'route:' . sha1((string) ($route->getName() ?? $route->uri())) . '|';
        }

        return parent::handle($request, $next, $maxAttempts, $decayMinutes, $prefix);
    }
}
