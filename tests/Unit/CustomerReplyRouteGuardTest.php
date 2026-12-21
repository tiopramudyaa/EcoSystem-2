<?php

namespace Tests\Unit;

use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Balasan customer hanya boleh masuk lewat JARVIES (API key). Karyawan yang login
 * tidak boleh bisa memalsukannya: endpoint itu menyimpan pesan sebagai customer,
 * mengirim email relay ke thread customer, dan memicu pesan WhatsApp. Tidak
 * menyentuh database.
 */
class CustomerReplyRouteGuardTest extends TestCase
{
    /** @return array<int, LaravelRoute> */
    private function routesFor(string $uri, string $method): array
    {
        $found = [];
        foreach (Route::getRoutes() as $route) {
            /** @var LaravelRoute $route */
            if ($route->uri() === $uri && in_array($method, $route->methods(), true)) {
                $found[] = $route;
            }
        }

        return $found;
    }

    public function test_logged_in_staff_have_no_customer_reply_route(): void
    {
        $this->assertSame([], $this->routesFor('api/tickets/{ticketId}/customer-reply', 'POST'));

        // Tidak boleh ada rute POST lain yang menjangkau TicketMessageController@customerReply
        // selain yang dijaga API key.
        foreach (Route::getRoutes() as $route) {
            /** @var LaravelRoute $route */
            if (! in_array('POST', $route->methods(), true)) {
                continue;
            }
            if (($route->getActionName() ?? '') !== 'App\Http\Controllers\TicketMessageController@customerReply') {
                continue;
            }
            $this->assertContains(
                'jarvies.api_key',
                $route->gatherMiddleware(),
                "POST {$route->uri()} menjangkau customerReply tanpa API key JARVIES"
            );
        }
    }

    public function test_jarvies_keeps_its_api_key_protected_customer_reply_route(): void
    {
        $routes = $this->routesFor('api/jarvies/tickets/{ticketId}/customer-reply', 'POST');

        $this->assertCount(1, $routes, 'JARVIES kehilangan endpoint balasan customer');
        $this->assertContains('jarvies.api_key', $routes[0]->gatherMiddleware());
    }

    public function test_guest_and_wrong_api_key_cannot_post_a_customer_reply(): void
    {
        $body = ['message_body' => 'x', 'sender_name' => 'x', 'sender_email' => 'a@b.com'];

        $this->postJson('/api/tickets/1/customer-reply', $body)->assertStatus(404);
        $this->postJson('/api/jarvies/tickets/1/customer-reply', $body)->assertStatus(401);
        $this->postJson('/api/jarvies/tickets/1/customer-reply', $body, ['X-Api-Key' => 'salah'])->assertStatus(401);
    }
}
