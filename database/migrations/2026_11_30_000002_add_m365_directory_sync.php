<?php

use App\Models\AppConfig;
use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Microsoft 365 Identity: directory sync on top of "Login with Microsoft".
 *
 * Re-runnable on purpose. An installation that already ran the earlier HCM
 * version of this feature has these tables and columns, so every step checks
 * before it creates.
 *
 *  - auth_users: sync bookkeeping columns (managed flag, last sync, disabled by sync).
 *  - m365_sync_runs and m365_sync_settings: the sync history and the shared settings.
 *  - The settings row also holds the App Registration credentials, so the login
 *    and the sync use one set. Credentials saved earlier for the login (app_configs,
 *    key security.microsoft_login) are copied into the row once.
 *  - The Control Center menu "Microsoft 365 Identity".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auth_users', function (Blueprint $table) {
            if (! Schema::hasColumn('auth_users', 'microsoft_sync_managed')) {
                $table->boolean('microsoft_sync_managed')->default(false);
            }
            if (! Schema::hasColumn('auth_users', 'microsoft_last_synced_at')) {
                $table->timestamp('microsoft_last_synced_at')->nullable();
            }
            if (! Schema::hasColumn('auth_users', 'microsoft_sync_disabled_at')) {
                $table->timestamp('microsoft_sync_disabled_at')->nullable();
            }
            if (! Schema::hasColumn('auth_users', 'microsoft_sync_disabled_reason')) {
                $table->string('microsoft_sync_disabled_reason')->nullable();
            }
        });

        if (! Schema::hasTable('m365_sync_runs')) {
            Schema::create('m365_sync_runs', function (Blueprint $table) {
                $table->id();
                $table->string('action', 24);
                $table->string('status', 24)->default('queued');
                $table->unsignedBigInteger('requested_by_auth_user_id')->nullable();
                $table->unsignedBigInteger('expected_preview_run_id')->nullable();
                $table->string('group_id', 191)->nullable();
                $table->string('group_name')->nullable();
                $table->string('snapshot_hash', 64)->nullable();
                $table->json('counts')->nullable();
                $table->json('issues')->nullable();
                $table->text('error')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();

                $table->index(['action', 'status']);
                $table->index('created_at');
                $table->foreign('requested_by_auth_user_id', 'm365_runs_requested_by_fk')
                    ->references('id')->on('auth_users')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('m365_sync_settings')) {
            Schema::create('m365_sync_settings', function (Blueprint $table) {
                $table->unsignedBigInteger('id')->primary();
                $table->string('mode', 24)->default('disabled');
                $table->string('group_id', 191)->nullable();
                $table->string('group_name')->nullable();
                $table->unsignedBigInteger('break_glass_auth_user_id')->nullable();
                $table->unsignedBigInteger('latest_preview_run_id')->nullable();
                $table->timestamp('last_connection_test_at')->nullable();
                $table->boolean('last_connection_test_ok')->nullable();
                $table->text('last_connection_error')->nullable();
                $table->timestamps();

                $table->foreign('break_glass_auth_user_id', 'm365_settings_break_glass_fk')
                    ->references('id')->on('auth_users')->nullOnDelete();
                $table->foreign('latest_preview_run_id', 'm365_settings_preview_fk')
                    ->references('id')->on('m365_sync_runs')->nullOnDelete();
            });
        }

        Schema::table('m365_sync_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('m365_sync_settings', 'identity_enabled')) {
                $table->boolean('identity_enabled')->default(false);
            }
            if (! Schema::hasColumn('m365_sync_settings', 'tenant_id')) {
                $table->string('tenant_id', 191)->nullable();
            }
            if (! Schema::hasColumn('m365_sync_settings', 'client_id')) {
                $table->string('client_id', 191)->nullable();
            }
            if (! Schema::hasColumn('m365_sync_settings', 'client_secret_encrypted')) {
                $table->text('client_secret_encrypted')->nullable();
            }
        });

        if (! DB::table('m365_sync_settings')->where('id', 1)->exists()) {
            DB::table('m365_sync_settings')->insert([
                'id' => 1,
                'mode' => 'disabled',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->copyLegacyLoginSettings();

        if (MenuRegistrar::register('control-center', [
            'control-center.microsoft-365' => 'Microsoft 365 Identity',
        ], 95, 'page')) {
            DB::table('menu')->where('slug', 'control-center.microsoft-365')->update([
                'route_name' => 'admin.microsoft-365.index',
                'icon' => 'fab fa-microsoft',
            ]);
        }
    }

    public function down(): void
    {
        MenuRegistrar::remove(['control-center.microsoft-365']);
        Schema::dropIfExists('m365_sync_settings');
        Schema::dropIfExists('m365_sync_runs');

        Schema::table('auth_users', function (Blueprint $table) {
            foreach ([
                'microsoft_sync_managed',
                'microsoft_last_synced_at',
                'microsoft_sync_disabled_at',
                'microsoft_sync_disabled_reason',
            ] as $column) {
                if (Schema::hasColumn('auth_users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }

    /** Copy the credentials saved in Settings > Security (app_configs) into the shared settings row, once. */
    private function copyLegacyLoginSettings(): void
    {
        $row = DB::table('m365_sync_settings')->where('id', 1)->first();
        if ($row === null || filled($row->tenant_id) || filled($row->client_id) || filled($row->client_secret_encrypted)) {
            return;
        }

        $legacy = Schema::hasTable('app_configs') ? AppConfig::getJson('security.microsoft_login', []) : [];
        if (! is_array($legacy) || $legacy === []) {
            return;
        }

        DB::table('m365_sync_settings')->where('id', 1)->update([
            'identity_enabled' => (bool) ($legacy['enabled'] ?? false),
            'tenant_id' => filled($legacy['tenant_id'] ?? null) ? trim((string) $legacy['tenant_id']) : null,
            'client_id' => filled($legacy['client_id'] ?? null) ? trim((string) $legacy['client_id']) : null,
            'client_secret_encrypted' => filled($legacy['client_secret'] ?? null) ? (string) $legacy['client_secret'] : null,
            'updated_at' => now(),
        ]);
    }
};
