<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Tiap route WhatsApp Settings punya jatah sendiri. Dulu throttle:N,M polos
 * berbagi satu penghitung per IP, jadi "Send test" kena 429 setelah halaman
 * memuat grup dan mengecek perangkat.
 */
class WhatsappThrottleTest extends TestCase
{
    public function test_routes_do_not_share_one_counter_and_test_redirects_with_a_message(): void
    {
        foreach (['whatsapp-device', 'whatsapp-groups', 'whatsapp-card', 'whatsapp-test'] as $name) {
            RateLimiter::clear($name);
        }
        Route::post('/__t/groups', fn () => 'ok')->middleware('throttle:whatsapp-groups');
        Route::post('/__t/device', fn () => 'ok')->middleware('throttle:whatsapp-device');
        Route::post('/__t/test', fn () => 'ok')->middleware('throttle:whatsapp-test');

        // Menghabiskan jatah "groups" (6 per menit) tidak boleh mengurangi jatah lain.
        foreach (range(1, 6) as $i) {
            $this->post('/__t/groups', [], ['REMOTE_ADDR' => '203.0.113.9'])->assertOk();
        }
        $this->post('/__t/groups', [], ['REMOTE_ADDR' => '203.0.113.9'])->assertStatus(429);

        $this->post('/__t/device', [], ['REMOTE_ADDR' => '203.0.113.9'])->assertOk();
        foreach (range(1, 5) as $i) {
            $this->post('/__t/test', [], ['REMOTE_ADDR' => '203.0.113.9'])->assertOk();
        }

        // Test ke-6 dalam semenit: kembali ke halaman pengaturan dengan pesan, bukan halaman 429 kosong.
        $this->post('/__t/test', [], ['REMOTE_ADDR' => '203.0.113.9'])
            ->assertRedirect(route('admin.whatsapp-settings'))
            ->assertSessionHas('error');
    }

    public function test_the_real_routes_use_the_named_limiters(): void
    {
        $expected = [
            'admin.whatsapp-settings.device'       => 'throttle:whatsapp-device',
            'admin.whatsapp-settings.groups'       => 'throttle:whatsapp-groups',
            'admin.whatsapp-settings.test'         => 'throttle:whatsapp-test',
            'admin.whatsapp-settings.card-preview' => 'throttle:whatsapp-card',
        ];
        foreach ($expected as $routeName => $middleware) {
            $this->assertContains($middleware, Route::getRoutes()->getByName($routeName)->gatherMiddleware(), $routeName);
        }
    }
}
