<?php

namespace Tests\Unit;

use App\Models\AppConfig;
use App\Models\M365SyncSetting;
use App\Services\Microsoft365\M365IdentityConfig;
use App\Support\MicrosoftLoginSettings;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * "Login with Microsoft" and the directory sync share one set of credentials,
 * stored in m365_sync_settings. Without that table the older app_configs value
 * is still read, so nothing breaks before the migration runs.
 */
class M365IdentityConfigTest extends TestCase
{
    private const TENANT = '11111111-1111-4111-8111-111111111111';
    private const CLIENT = '22222222-2222-4222-8222-222222222222';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.microsoft_graph.tenant_id' => '',
            'services.microsoft_graph.client_id' => '',
            'services.microsoft_graph.client_secret' => '',
        ]);

        Schema::dropIfExists('app_configs');
        Schema::create('app_configs', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->longText('value')->nullable();
            $table->string('description')->nullable();
            $table->timestamps();
        });
    }

    private function createSettingsTable(): void
    {
        Schema::create('m365_sync_settings', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->string('mode')->default('disabled');
            $table->boolean('identity_enabled')->default(false);
            $table->string('tenant_id')->nullable();
            $table->string('client_id')->nullable();
            $table->text('client_secret_encrypted')->nullable();
            $table->string('group_id')->nullable();
            $table->string('group_name')->nullable();
            $table->unsignedBigInteger('break_glass_auth_user_id')->nullable();
            $table->unsignedBigInteger('latest_preview_run_id')->nullable();
            $table->timestamp('last_connection_test_at')->nullable();
            $table->boolean('last_connection_test_ok')->nullable();
            $table->text('last_connection_error')->nullable();
            $table->timestamps();
        });
        M365SyncSetting::query()->create(['id' => 1, 'mode' => 'disabled']);
    }

    public function test_credentials_are_saved_encrypted_in_the_shared_settings_row(): void
    {
        $this->createSettingsTable();
        $secret = 'a-very-sensitive-secret-value';

        MicrosoftLoginSettings::save(true, self::TENANT, self::CLIENT, $secret);

        $raw = DB::table('m365_sync_settings')->where('id', 1)->first();
        $this->assertSame(self::TENANT, $raw->tenant_id);
        $this->assertSame(self::CLIENT, $raw->client_id);
        $this->assertNotSame($secret, $raw->client_secret_encrypted);
        $this->assertSame($secret, Crypt::decryptString($raw->client_secret_encrypted));

        $identity = app(M365IdentityConfig::class);
        $this->assertTrue($identity->isConfigured());
        $this->assertSame($secret, $identity->clientSecret());
        $this->assertTrue(MicrosoftLoginSettings::loginAvailable());
        $this->assertNull(AppConfig::where('key', MicrosoftLoginSettings::KEY)->first());
    }

    public function test_changing_the_app_registration_clears_the_group_and_pauses_enforcement(): void
    {
        $this->createSettingsTable();
        MicrosoftLoginSettings::save(true, self::TENANT, self::CLIENT, 'secret-one-value');
        M365SyncSetting::query()->find(1)->update(['mode' => 'enforced', 'group_id' => 'group-id', 'group_name' => 'SSO']);

        MicrosoftLoginSettings::save(true, self::TENANT, '33333333-3333-4333-8333-333333333333', null);

        $setting = M365SyncSetting::query()->find(1);
        $this->assertSame('disabled', $setting->mode);
        $this->assertNull($setting->group_id);
        $this->assertSame('secret-one-value', MicrosoftLoginSettings::clientSecret());
    }

    public function test_the_older_app_configs_value_is_still_read_when_the_settings_table_is_missing(): void
    {
        $this->assertFalse(Schema::hasTable('m365_sync_settings'));

        MicrosoftLoginSettings::save(true, self::TENANT, self::CLIENT, 'legacy-secret-value');

        $this->assertNotNull(AppConfig::where('key', MicrosoftLoginSettings::KEY)->first());
        $this->assertSame('legacy-secret-value', MicrosoftLoginSettings::clientSecret());
        $this->assertTrue(app(M365IdentityConfig::class)->isConfigured());
    }

    public function test_empty_values_fall_back_to_the_graph_app_registration(): void
    {
        $this->createSettingsTable();
        config([
            'services.microsoft_graph.tenant_id' => self::TENANT,
            'services.microsoft_graph.client_id' => self::CLIENT,
            'services.microsoft_graph.client_secret' => 'graph-secret-value',
        ]);

        MicrosoftLoginSettings::save(true, '', '', null);

        $identity = app(M365IdentityConfig::class);
        $this->assertSame(self::TENANT, $identity->tenantId());
        $this->assertSame('graph-secret-value', $identity->clientSecret());
        $this->assertTrue($identity->isConfigured());
        $this->assertFalse($identity->hasStoredSecret());
    }

    public function test_a_disabled_login_is_never_configured(): void
    {
        $this->createSettingsTable();

        MicrosoftLoginSettings::save(false, self::TENANT, self::CLIENT, 'secret-value-123');

        $this->assertFalse(app(M365IdentityConfig::class)->isConfigured());
        $this->assertFalse(MicrosoftLoginSettings::loginAvailable());
    }
}
