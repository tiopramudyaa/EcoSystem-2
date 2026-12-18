<?php

namespace Tests\Unit\HrProfile;

use Tests\TestCase;

class MySignatureAccessTest extends TestCase
{
    public function test_each_own_signature_route_needs_its_permission(): void
    {
        $base = 'my-profile.section.basic_data.signature.';
        $expected = [
            'my-signature.status' => "menu:{$base}view",
            'my-signature.image'  => "menu:{$base}view",
            'my-signature.page'   => "menu:{$base}view",
            'my-signature.upload' => "menu:{$base}create,{$base}update",
            'my-signature.delete' => "menu:{$base}delete",
        ];
        foreach ($expected as $name => $middleware) {
            $this->assertContains($middleware, app('router')->getRoutes()->getByName($name)->gatherMiddleware(), $name);
        }
    }
}
