<?php

namespace Tests\Unit;

use App\Http\Middleware\ThrottleRequestsPerRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * `throttle:N,M` bawaan Laravel berbagi satu penghitung untuk semua route (kunci
 * domain|IP). Di sini setiap route punya penghitung sendiri.
 */
class ThrottleRequestsPerRouteTest extends TestCase
{
    private const IP = ['REMOTE_ADDR' => '198.51.100.7'];

    public function test_a_busy_route_does_not_use_up_the_login_allowance(): void
    {
        Route::post('/__t/lenient', fn () => 'ok')->middleware('throttle:60,1');
        Route::post('/__t/login', fn () => 'ok')->middleware('throttle:5,1');

        foreach (range(1, 20) as $i) {
            $this->post('/__t/lenient', [], self::IP)->assertOk();
        }

        $this->post('/__t/login', [], self::IP)->assertOk();
    }

    public function test_a_route_is_still_limited_by_its_own_allowance(): void
    {
        Route::post('/__t/login2', fn () => 'ok')->middleware('throttle:5,1');

        foreach (range(1, 5) as $i) {
            $this->post('/__t/login2', [], self::IP)->assertOk();
        }
        $this->post('/__t/login2', [], self::IP)->assertStatus(429);

        // Dari alamat lain tetap boleh.
        $this->post('/__t/login2', [], ['REMOTE_ADDR' => '198.51.100.8'])->assertOk();
    }

    public function test_get_and_head_of_the_same_route_share_one_allowance(): void
    {
        Route::match(['GET', 'POST'], '/__t/both', fn () => 'ok')->middleware('throttle:3,1');

        $this->get('/__t/both', self::IP)->assertOk();
        $this->post('/__t/both', [], self::IP)->assertOk();
        $this->get('/__t/both', self::IP)->assertOk();
        $this->post('/__t/both', [], self::IP)->assertStatus(429);
    }

    public function test_an_explicit_prefix_keeps_routes_on_one_shared_allowance(): void
    {
        Route::post('/__t/a', fn () => 'ok')->middleware('throttle:3,1,shared-group');
        Route::post('/__t/b', fn () => 'ok')->middleware('throttle:3,1,shared-group');

        $this->post('/__t/a', [], self::IP)->assertOk();
        $this->post('/__t/b', [], self::IP)->assertOk();
        $this->post('/__t/a', [], self::IP)->assertOk();
        $this->post('/__t/b', [], self::IP)->assertStatus(429);
    }

    public function test_a_named_limiter_still_works(): void
    {
        Route::post('/__t/named', fn () => 'ok')->middleware('throttle:whatsapp-test');

        foreach (range(1, 5) as $i) {
            $this->post('/__t/named', [], self::IP)->assertOk();
        }
        $this->post('/__t/named', [], self::IP)->assertRedirect();
    }

    public function test_every_throttled_application_route_uses_the_per_route_middleware(): void
    {
        $plain = 0;
        foreach (Route::getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && str_starts_with($middleware, 'throttle:')) {
                    $plain++;
                    $resolved = \Illuminate\Routing\MiddlewareNameResolver::resolve($middleware, app('router')->getMiddleware(), app('router')->getMiddlewareGroups());
                    $this->assertStringStartsWith(ThrottleRequestsPerRoute::class . ':', (string) $resolved, $route->uri());
                }
            }
        }
        $this->assertGreaterThan(50, $plain);
    }
}
