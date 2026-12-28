<?php

namespace Tests\Unit;

use App\Http\Controllers\Delivery\DeliverySupportController;
use App\Models\DeliverySupport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Share link folder deliverable hanya boleh dibuat untuk sub-folder milik
 * support yang dibuka.
 */
class DeliverySupportShareLinkTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('delivery_support', function ($t) {
            $t->id();
            $t->string('name')->nullable();
            $t->unsignedBigInteger('client_id')->nullable();
            $t->timestamps();
        });
        Schema::create('customer', function ($t) {
            $t->unsignedBigInteger('customer_id')->primary();
            $t->string('type')->nullable();
        });
        Schema::create('customer_basic_data', function ($t) {
            $t->id();
            $t->unsignedBigInteger('customer_id');
            $t->string('name_1')->nullable();
        });

        \DB::table('delivery_support')->insert(['id' => 1, 'name' => 'ATS A', 'client_id' => 7]);
        \DB::table('customer')->insert(['customer_id' => 7]);
        \DB::table('customer_basic_data')->insert(['customer_id' => 7, 'name_1' => 'Contoh']);

        Http::fake([
            '*/oauth2/*'   => Http::response(['access_token' => 't']),
            '*/createLink' => Http::response(['link' => ['webUrl' => 'https://example.test/s', 'scope' => 'anonymous']]),
            '*/children*'  => Http::response(['value' => [['id' => 'own-folder', 'name' => 'Docs', 'folder' => []]]]),
        ]);
    }

    private function share(string $folderId)
    {
        $request = Request::create('/x', 'POST', ['folder_id' => $folderId]);

        return (new DeliverySupportController())->getDeliverableShareLink($request, DeliverySupport::findOrFail(1));
    }

    public function test_link_is_created_for_a_sub_folder_of_this_support(): void
    {
        $response = $this->share('own-folder');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('https://example.test/s', $response->getData(true)['url']);
    }

    public function test_link_is_refused_for_any_other_item(): void
    {
        $response = $this->share('folder-of-someone-else');

        $this->assertSame(403, $response->getStatusCode());
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'createLink'));
    }
}
