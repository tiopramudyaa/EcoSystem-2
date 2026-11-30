<?php

namespace Tests\Unit;

use App\Models\M365SyncSetting;
use App\Services\Microsoft365\M365DirectoryClient;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class M365DirectoryClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('m365_sync_settings', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->string('mode')->default('disabled');
            $table->boolean('identity_enabled')->default(false);
            $table->string('tenant_id')->nullable();
            $table->string('client_id')->nullable();
            $table->text('client_secret_encrypted')->nullable();
            $table->timestamps();
        });
        M365SyncSetting::query()->create([
            'id' => 1, 'identity_enabled' => true, 'tenant_id' => 'tenant-id', 'client_id' => 'client-id',
            'client_secret_encrypted' => Crypt::encryptString('client-secret'),
        ]);
    }

    public function test_it_reads_every_page_of_transitive_group_members(): void
    {
        Http::fake([
            'https://login.microsoftonline.com/tenant-id/oauth2/v2.0/token' => Http::response(['access_token' => 'app-token']),
            'https://graph.microsoft.com/v1.0/groups/group-id/transitiveMembers/microsoft.graph.user*' => Http::sequence()
                ->push([
                    'value' => [['id' => 'user-1', 'userType' => 'Member', 'accountEnabled' => true]],
                    '@odata.nextLink' => 'https://graph.microsoft.com/v1.0/groups/group-id/transitiveMembers/microsoft.graph.user?page=2',
                ])
                ->push(['value' => [['id' => 'user-2', 'userType' => 'Guest', 'accountEnabled' => true]]]),
            'https://graph.microsoft.com/v1.0/groups/group-id*' => Http::response([
                'id' => 'group-id', 'displayName' => 'ECoSystem SSO', 'securityEnabled' => true,
            ]),
        ]);

        $snapshot = app(M365DirectoryClient::class)->directorySnapshot('group-id');

        $this->assertSame('ECoSystem SSO', $snapshot['group']['displayName']);
        $this->assertSame(['user-1', 'user-2'], array_column($snapshot['users'], 'id'));
    }

    public function test_it_rejects_an_incomplete_page_instead_of_returning_a_partial_snapshot(): void
    {
        Http::fake([
            'https://login.microsoftonline.com/tenant-id/oauth2/v2.0/token' => Http::response(['access_token' => 'app-token']),
            'https://graph.microsoft.com/v1.0/groups/group-id/transitiveMembers/microsoft.graph.user*' => Http::response(['unexpected' => []]),
            'https://graph.microsoft.com/v1.0/groups/group-id*' => Http::response([
                'id' => 'group-id', 'displayName' => 'ECoSystem SSO', 'securityEnabled' => true,
            ]),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('complete list');

        app(M365DirectoryClient::class)->directorySnapshot('group-id');
    }
}
