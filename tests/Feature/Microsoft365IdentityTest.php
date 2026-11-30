<?php

namespace Tests\Feature;

use App\Http\Controllers\SettingsController;
use App\Http\Middleware\DetectAccessPatterns;
use App\Http\Middleware\DetectAttackPatterns;
use App\Http\Middleware\EnforceSystemLock;
use App\Http\Middleware\EnforceTwoFactorForAdmins;
use App\Http\Middleware\ShareMenuPermissions;
use App\Jobs\SyncM365DirectoryJob;
use App\Models\M365SyncRun;
use App\Models\M365SyncSetting;
use App\Services\Approval\ApprovalEngine;
use App\Services\Overtime\OvertimeService;
use App\Support\MicrosoftLoginSettings;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/**
 * Control Center > Microsoft 365 Identity: the credentials are shared with
 * "Login with Microsoft", and the sync is only queued when its rules allow it.
 */
class Microsoft365IdentityTest extends TestCase
{
    private const URL = '/admin/microsoft-365';
    private const SLUG = 'control-center.microsoft-365';
    private const TENANT = '11111111-1111-4111-8111-111111111111';
    private const CLIENT = '22222222-2222-4222-8222-222222222222';

    private array $allowed = ['control-center', self::SLUG];

    protected function setUp(): void
    {
        parent::setUp();
        // The admin picker uses MySQL CONCAT, which SQLite lacks.
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$parts) => implode('', $parts));
        config(['app.key' => 'base64:' . base64_encode(str_repeat('a', 32))]);
        config([
            'services.microsoft_graph.tenant_id' => '',
            'services.microsoft_graph.client_id' => '',
            'services.microsoft_graph.client_secret' => '',
        ]);
        View::share('can', fn (string $slug) => in_array($slug, $this->allowed, true));
        $this->mock(ApprovalEngine::class)->shouldReceive('isApproverAnywhere')->andReturn(false);
        $this->mock(OvertimeService::class)->shouldReceive('isDesignatedApprover')->andReturn(false);
        $this->withoutMiddleware([
            DetectAccessPatterns::class,
            DetectAttackPatterns::class,
            EnforceSystemLock::class,
            EnforceTwoFactorForAdmins::class,
            ShareMenuPermissions::class,
        ]);

        foreach ([
            '2025_10_16_072501_create_employee_table',
            '2026_06_14_000001_create_menu_table',
            '2026_06_14_000002_create_role_menu_table',
            '2026_07_02_185342_create_app_configs_table',
            '2026_08_20_000001_create_audit_logs_table',
            '2026_08_20_000002_add_description_to_audit_logs_table',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        Schema::create('employee_role_assignment', function (Blueprint $table) {
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('role_id');
        });
        Schema::create('employee_basic_data', function (Blueprint $table) {
            $table->unsignedBigInteger('employee_id');
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('employee_type')->nullable();
        });
        Schema::create('auth_users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->string('username')->nullable();
            $table->string('email')->nullable();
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
        DB::table('employee_role')->insert([
            ['id' => 3, 'name' => config('roles.admin_role_name')],
            ['id' => 4, 'name' => 'Test Employee'],
        ]);
        DB::table('menu')->insert(['slug' => 'control-center', 'name' => 'Control Center', 'type' => 'group']);
        (require database_path('migrations/2026_11_30_000002_add_m365_directory_sync.php'))->up();
        foreach ([1, 2] as $id) {
            $role = $id === 1 ? 3 : 4;
            DB::table('employee')->insert([
                'employee_id' => $id, 'role_id' => $role, 'eci' => "TEST{$id}", 'password' => '', 'is_active' => true,
            ]);
            DB::table('employee_role_assignment')->insert(['employee_id' => $id, 'role_id' => $role]);
            DB::table('employee_basic_data')->insert(['employee_id' => $id, 'first_name' => "User{$id}"]);
            DB::table('auth_users')->insert([
                'employee_id' => $id, 'username' => "user{$id}", 'email' => "user{$id}@example.com",
                'password' => 'hash', 'is_active' => true,
            ]);
        }
        $this->signIn(1);
    }

    public function test_the_page_opens_for_the_administrator_role(): void
    {
        $this->get(self::URL)->assertOk()->assertSee('Microsoft 365 Identity')->assertSee(route('microsoft.callback'), false);
    }

    public function test_a_role_without_the_menu_is_turned_away(): void
    {
        $this->signIn(2);

        $this->get(self::URL)->assertRedirect();
        $this->post(self::URL . '/sync')->assertRedirect();
        $this->assertSame(0, M365SyncRun::query()->count());
    }

    public function test_saving_the_app_registration_enables_login_with_microsoft_from_the_same_settings(): void
    {
        $this->assertFalse(MicrosoftLoginSettings::loginAvailable());

        $this->post(self::URL . '/credentials', [
            'identity_enabled' => '1', 'tenant_id' => self::TENANT, 'client_id' => self::CLIENT,
            'client_secret' => 'a-very-sensitive-secret-value',
        ])->assertRedirect();

        $this->assertTrue(MicrosoftLoginSettings::loginAvailable());
        $this->assertSame(self::TENANT, MicrosoftLoginSettings::tenantId());
        $raw = DB::table('m365_sync_settings')->where('id', 1)->value('client_secret_encrypted');
        $this->assertNotSame('a-very-sensitive-secret-value', $raw);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => 1, 'event' => 'updated']);
    }

    public function test_the_first_save_requires_a_client_secret(): void
    {
        $this->post(self::URL . '/credentials', [
            'identity_enabled' => '1', 'tenant_id' => self::TENANT, 'client_id' => self::CLIENT,
        ])->assertSessionHasErrors('client_secret');
    }

    public function test_a_sync_is_refused_while_enforcement_is_paused_and_a_preview_needs_a_group(): void
    {
        Queue::fake();

        $this->post(self::URL . '/sync')->assertSessionHas('error');
        $this->post(self::URL . '/preview')->assertSessionHas('error');

        Queue::assertNothingPushed();
        $this->assertSame(0, M365SyncRun::query()->count());
    }

    public function test_a_preview_is_queued_once_a_group_and_break_glass_admin_are_chosen(): void
    {
        Queue::fake();
        M365SyncSetting::current()->update(['group_id' => 'group-id', 'group_name' => 'SSO', 'break_glass_auth_user_id' => 1]);

        $this->post(self::URL . '/preview')->assertSessionHas('success');
        $this->post(self::URL . '/preview')->assertSessionHas('error');

        Queue::assertPushed(SyncM365DirectoryJob::class, 1);
        $this->assertDatabaseHas('m365_sync_runs', ['action' => 'preview', 'status' => 'queued', 'requested_by_auth_user_id' => 1]);
    }

    private function signIn(int $id): void
    {
        $this->withSession([
            'auth_token' => 'test',
            'user' => ['id' => $id, 'type' => 'employee', 'name' => 'Test account'],
            'user_preferences' => array_replace(SettingsController::DEFAULT_PREFERENCES, ['language' => 'en']),
        ]);
    }
}
