<?php

namespace Tests\Unit;

use App\Models\AuthUser;
use App\Models\M365SyncRun;
use App\Models\M365SyncSetting;
use App\Services\Microsoft365\M365DirectoryClient;
use App\Services\Microsoft365\M365DirectorySyncService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class M365DirectorySyncServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('auth_users', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->string('username');
            $table->string('email');
            $table->string('password')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('remember_token')->nullable();
            $table->string('microsoft_oid')->nullable();
            $table->string('microsoft_email')->nullable();
            $table->timestamp('microsoft_linked_at')->nullable();
            $table->boolean('microsoft_sync_managed')->default(false);
            $table->timestamp('microsoft_last_synced_at')->nullable();
            $table->timestamp('microsoft_sync_disabled_at')->nullable();
            $table->string('microsoft_sync_disabled_reason')->nullable();
            $table->timestamps();
        });
        Schema::create('m365_sync_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('action');
            $table->string('status');
            $table->unsignedBigInteger('requested_by_auth_user_id')->nullable();
            $table->unsignedBigInteger('expected_preview_run_id')->nullable();
            $table->string('group_id')->nullable();
            $table->string('group_name')->nullable();
            $table->string('snapshot_hash')->nullable();
            $table->json('counts')->nullable();
            $table->json('issues')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('m365_sync_settings', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->string('mode');
            $table->string('group_id')->nullable();
            $table->string('group_name')->nullable();
            $table->unsignedBigInteger('break_glass_auth_user_id')->nullable();
            $table->unsignedBigInteger('latest_preview_run_id')->nullable();
            $table->timestamp('last_connection_test_at')->nullable();
            $table->boolean('last_connection_test_ok')->nullable();
            $table->text('last_connection_error')->nullable();
            $table->timestamps();
        });
        Schema::create('employee_role', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Schema::create('employee_role_assignment', function (Blueprint $table): void {
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('role_id');
        });
        Schema::create('employee_address', function (Blueprint $table): void {
            $table->id('address_id');
            $table->unsignedBigInteger('employee_id');
            $table->string('email_work')->nullable();
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->boolean('is_primary')->default(false);
        });
        Schema::create('sessions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->unsignedBigInteger('user_id')->nullable();
        });
        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->string('tokenable_type');
            $table->unsignedBigInteger('tokenable_id');
        });
    }

    public function test_activation_reactivates_only_sync_disabled_matches_and_revokes_outsider_sessions(): void
    {
        $now = now();
        DB::table('auth_users')->insert(['id' => 1, 'employee_id' => 101, 'username' => 'admin', 'email' => 'admin@example.com', 'password' => 'hash', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('auth_users')->insert(['id' => 2, 'employee_id' => 102, 'username' => 'member', 'email' => 'legacy-login@example.com', 'password' => 'hash', 'is_active' => false, 'microsoft_sync_disabled_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('auth_users')->insert(['id' => 3, 'employee_id' => 103, 'username' => 'outside', 'email' => 'outside@example.com', 'password' => 'hash', 'is_active' => true, 'remember_token' => 'remember', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('employee_address')->insert(['employee_id' => 102, 'email_work' => 'member@example.com', 'is_primary' => true]);
        DB::table('employee_role')->insert(['id' => 1, 'name' => 'EC Administrator']);
        DB::table('employee_role_assignment')->insert(['employee_id' => 101, 'role_id' => 1]);
        DB::table('sessions')->insert(['id' => 'outside-session', 'user_id' => 3]);
        DB::table('personal_access_tokens')->insert(['tokenable_type' => AuthUser::class, 'tokenable_id' => 3]);

        $setting = M365SyncSetting::query()->create([
            'id' => 1, 'mode' => M365SyncSetting::MODE_PREVIEW,
            'group_id' => 'group-id', 'group_name' => 'SSO Group', 'break_glass_auth_user_id' => 1,
        ]);
        $snapshot = [
            'group' => ['id' => 'group-id', 'displayName' => 'SSO Group'],
            'users' => [[
                'id' => 'member-oid', 'displayName' => 'Member', 'mail' => 'MEMBER@example.com',
                'userPrincipalName' => 'member@example.com', 'proxyAddresses' => [],
                'accountEnabled' => true, 'userType' => 'Member',
            ]],
        ];

        $client = Mockery::mock(M365DirectoryClient::class);
        $service = new M365DirectorySyncService($client);
        $plan = $service->buildPlan($snapshot, $setting);
        $preview = M365SyncRun::query()->create([
            'action' => M365SyncRun::ACTION_PREVIEW, 'status' => 'success',
            'group_id' => 'group-id', 'group_name' => 'SSO Group', 'snapshot_hash' => $plan['hash'],
        ]);
        $setting->update(['latest_preview_run_id' => $preview->id]);
        $activation = M365SyncRun::queued(M365SyncRun::ACTION_ACTIVATE, $setting->fresh(), null, $preview->id);
        $client->shouldReceive('directorySnapshot')->once()->with('group-id')->andReturn($snapshot);

        $service->execute($activation);

        $this->assertSame('success', $activation->fresh()->status);
        $this->assertSame(M365SyncSetting::MODE_ENFORCED, $setting->fresh()->mode);
        $this->assertTrue(AuthUser::query()->findOrFail(1)->is_active);
        $this->assertTrue(AuthUser::query()->findOrFail(2)->is_active);
        $this->assertSame('member-oid', AuthUser::query()->findOrFail(2)->microsoft_oid);
        $this->assertFalse(AuthUser::query()->findOrFail(3)->is_active);
        $this->assertNotNull(AuthUser::query()->findOrFail(3)->microsoft_sync_disabled_at);
        $this->assertDatabaseMissing('sessions', ['id' => 'outside-session']);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => 3]);
        $this->assertDatabaseHas('employee_role_assignment', ['employee_id' => 101, 'role_id' => 1]);
    }
}
