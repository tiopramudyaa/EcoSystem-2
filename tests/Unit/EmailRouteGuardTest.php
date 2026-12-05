<?php

namespace Tests\Unit;

use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Endpoint email yang mengirim dari mailbox helpdesk resmi atau membaca
 * inbox-nya tidak boleh terbuka untuk semua karyawan yang login. Dua endpoint
 * yang dipakai UI (polling inbox) harus tetap terbuka. Tidak menyentuh database.
 */
class EmailRouteGuardTest extends TestCase
{
    private function menuSlugsOf(string $uri, string $method): ?array
    {
        foreach (Route::getRoutes() as $route) {
            /** @var LaravelRoute $route */
            if ($route->uri() !== $uri || ! in_array($method, $route->methods(), true)) {
                continue;
            }

            $slugs = [];
            foreach ($route->gatherMiddleware() as $mw) {
                if (is_string($mw) && str_starts_with($mw, 'menu:')) {
                    $slugs = array_merge($slugs, explode(',', substr($mw, 5)));
                }
            }

            return $slugs;
        }

        return null;
    }

    public function test_mailbox_actions_need_the_admin_menu(): void
    {
        $routes = [
            ['api/email/inbox', 'GET'],
            ['api/email/send', 'POST'],
            ['api/email/reply', 'POST'],
            ['api/email/messages/{messageId}/reprocess-attachments', 'POST'],
        ];

        foreach ($routes as [$uri, $method]) {
            $slugs = $this->menuSlugsOf($uri, $method);

            $this->assertNotNull($slugs, "{$method} {$uri} tidak ditemukan");
            $this->assertSame(['control-center.security'], $slugs, "{$method} {$uri} harus dikunci ke menu admin");
        }
    }

    public function test_ui_polling_endpoints_stay_open_to_logged_in_staff(): void
    {
        // Dipanggil dari ticket/show dan staging/index; mengunci keduanya akan mematikan
        // pembaruan email otomatis untuk staf biasa.
        $this->assertSame([], $this->menuSlugsOf('api/email/process-inbox', 'POST'));
        $this->assertSame([], $this->menuSlugsOf('api/email/process-sent', 'POST'));
    }

    public function test_guest_cannot_use_the_mailbox_actions(): void
    {
        $this->postJson('/api/email/send', ['to' => 'a@b.com', 'subject' => 's', 'body' => 'b'])->assertStatus(401);
        $this->getJson('/api/email/inbox')->assertStatus(401);
    }
}
