<?php

namespace Tests\Feature;

use App\Http\Controllers\SettingsController;
use App\Http\Middleware\DetectAccessPatterns;
use App\Http\Middleware\DetectAttackPatterns;
use App\Http\Middleware\EnforceSystemLock;
use App\Http\Middleware\EnforceTwoFactorForAdmins;
use App\Http\Middleware\ShareMenuPermissions;
use App\Models\Announcement;
use App\Services\AnnouncementDeliveryService;
use App\Services\Approval\ApprovalEngine;
use App\Services\Overtime\OvertimeService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

class AnnouncementsTest extends TestCase
{
    private const URL = '/admin/announcements';
    private const SLUG = 'control-center.announcements';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('a', 32))]);
        $this->freezeTime();
        View::share('can', fn (string $slug) => in_array($slug, ['control-center', self::SLUG], true));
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
            '2026_04_01_000002_create_notifications_table',
            '2026_04_24_000003_add_link_to_notifications_table',
            '2026_06_14_000001_create_menu_table',
            '2026_06_14_000002_create_role_menu_table',
            '2026_07_02_185342_create_app_configs_table',
            '2026_08_20_000001_create_audit_logs_table',
            '2026_08_20_000002_add_description_to_audit_logs_table',
            '2026_11_29_100000_create_announcements',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        Schema::create('employee_role_assignment', function (Blueprint $table) {
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('role_id');
        });
        Schema::create('employee_basic_data', function (Blueprint $table) {
            $table->unsignedBigInteger('employee_id');
            $table->string('employee_type')->nullable();
        });
        Schema::create('auth_users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->boolean('is_active');
        });
        Schema::create('ticket', function (Blueprint $table) {
            $table->id('ticket_id');
            $table->string('ticket_number');
            $table->unsignedBigInteger('customer_id');
        });
        Schema::create('customer', function (Blueprint $table) {
            $table->id('customer_id');
            $table->string('customer_code');
        });
        DB::table('employee_role')->insert([
            ['id' => 3, 'name' => config('roles.admin_role_name')],
            ['id' => 4, 'name' => 'Test Employee'],
        ]);
        DB::table('menu')->insert(['slug' => 'control-center', 'name' => 'Control Center', 'type' => 'group']);
        (require database_path('migrations/2026_11_29_100001_register_announcements_menu.php'))->up();

        foreach ([1, 2, 3, 4] as $id) {
            $role = $id === 1 ? 3 : 4;
            DB::table('employee')->insert([
                'employee_id' => $id, 'role_id' => $role, 'eci' => "TEST{$id}",
                'password' => '', 'is_active' => $id !== 4,
            ]);
            DB::table('employee_role_assignment')->insert(['employee_id' => $id, 'role_id' => $role]);
            DB::table('auth_users')->insert(['employee_id' => $id, 'is_active' => $id !== 3]);
        }
        DB::table('auth_users')->insert(['customer_id' => 2, 'is_active' => true]);
    }

    public function test_admin_crud_broadcasts_once_and_keeps_the_audit_and_notification_history(): void
    {
        $this->signIn(1);
        $this->post(self::URL, ['title' => 'Office notice', 'content' => '<b>Plain text</b>', 'is_active' => '1'])
            ->assertRedirect(self::URL);
        $id = Announcement::sole()->id;
        $this->get(self::URL)->assertOk()->assertSee('Office notice')->assertSee('&lt;b&gt;Plain text&lt;/b&gt;', false)
            ->assertSee('employee-announcement-popup');
        $this->assertSame([1, 2], DB::table('notifications')->orderBy('employee_id')->pluck('employee_id')->all());
        $this->assertDatabaseHas('notifications', ['employee_id' => 2, 'type' => 'announcement', 'link' => '/notifications']);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => 1, 'event' => 'created', 'auditable_id' => $id]);

        $this->signIn(2);
        $this->getJson('/api/notifications')->assertOk()
            ->assertJsonPath('data.0.type', 'announcement')->assertJsonPath('data.0.preview', 'Office notice');
        $this->getJson('/announcements/pending')->assertOk()->assertJsonPath('announcements.0.content', '<b>Plain text</b>');
        $this->postJson('/announcements/dismiss', ['announcement_ids' => [$id]])->assertNoContent();
        $this->postJson('/announcements/dismiss', ['announcement_ids' => [$id]])->assertNoContent();
        $this->assertDatabaseHas('notifications', ['employee_id' => 2, 'is_read' => false]);
        $this->assertDatabaseHas('announcement_deliveries', ['employee_id' => 1, 'dismissed_at' => null]);

        $this->signIn(1);
        $this->put(self::URL."/$id", ['title' => 'Updated notice', 'content' => 'Message', 'is_active' => '1'])
            ->assertRedirect(self::URL);
        app(AnnouncementDeliveryService::class)->broadcast($id);
        $this->assertDatabaseCount('notifications', 2);
        $this->signIn(2);
        $this->getJson('/announcements/pending')->assertExactJson(['announcements' => []]);

        $this->signIn(1);
        $this->delete(self::URL."/$id")->assertRedirect(self::URL);
        $this->assertDatabaseCount('announcements', 0);
        $this->assertDatabaseCount('announcement_deliveries', 0);
        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame(['created', 'updated', 'deleted'], DB::table('audit_logs')->orderBy('id')->pluck('event')->all());
    }

    public function test_schedule_activation_and_expiry_use_the_application_clock(): void
    {
        $this->signIn(1);
        $start = now()->addMinute()->startOfMinute();
        $end = $start->copy()->addMinute();
        $this->postJson(self::URL, [
            'title' => 'Invalid', 'content' => 'Message',
            'starts_at' => $end->format('Y-m-d\TH:i'), 'ends_at' => $start->format('Y-m-d\TH:i'),
        ])->assertUnprocessable()->assertJsonValidationErrors('ends_at');

        $this->post(self::URL, [
            'title' => 'Scheduled', 'content' => 'Message', 'is_active' => '1', 'popup_duration_seconds' => '5',
            'starts_at' => $start->format('Y-m-d\TH:i'), 'ends_at' => $end->format('Y-m-d\TH:i'),
        ])->assertRedirect(self::URL);
        $this->assertDatabaseCount('notifications', 0);
        $this->getJson('/announcements/pending')->assertExactJson(['announcements' => []]);

        $this->travelTo($start);
        $this->signIn(2);
        $this->getJson('/api/notifications/unread-count')->assertOk()->assertJsonPath('count', 1);
        $this->getJson('/announcements/pending')->assertOk()->assertJsonPath('announcements.0.popup_duration_seconds', 5);

        DB::table('auth_users')->where('employee_id', 3)->update(['is_active' => true]);
        $this->signIn(3);
        $this->getJson('/announcements/pending')->assertOk()->assertJsonPath('announcements.0.title', 'Scheduled');
        $this->travelTo($end->copy()->addSecond());
        $this->signIn(1);
        $this->getJson('/announcements/pending')->assertExactJson(['announcements' => []]);
        $this->assertDatabaseMissing('notifications', ['employee_id' => 1]);
        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_recipient_and_action_permissions_are_checked_independently(): void
    {
        $this->getJson('/announcements/pending')->assertUnauthorized();
        $this->signIn(2, 'customer');
        $this->getJson('/announcements/pending')->assertForbidden();
        $this->postJson('/announcements/dismiss', ['announcement_ids' => [1]])->assertForbidden();
        $this->getJson('/api/notifications/unread-count')->assertUnauthorized();
        $this->putJson('/api/notifications/read-all')->assertUnauthorized();
        $this->getJson('/api/lite/notifications')->assertUnauthorized();
        $this->signIn(4);
        $this->getJson('/announcements/pending')->assertForbidden();

        $this->signIn(2);
        $this->getJson(self::URL)->assertForbidden();
        $menuId = DB::table('menu')->where('slug', self::SLUG)->value('id');
        DB::table('role_menu')->insert([
            'role_id' => 4, 'menu_id' => $menuId, 'can_view' => true, 'can_create' => true,
        ]);
        $this->post(self::URL, ['title' => 'Draft', 'content' => 'Message'])->assertRedirect(self::URL);
        $id = Announcement::sole()->id;
        $this->assertDatabaseCount('notifications', 0);
        $this->putJson(self::URL."/$id", ['title' => 'Cannot edit'])->assertForbidden();
        $this->deleteJson(self::URL."/$id")->assertForbidden();
        DB::table('role_menu')->where('menu_id', $menuId)->where('role_id', 4)->update(['can_create' => false]);
        $this->postJson(self::URL, ['title' => 'Cannot create'])->assertForbidden();

        $this->signIn(1);
        $this->put(self::URL."/$id", ['title' => 'Published', 'content' => 'Message', 'is_active' => '1'])
            ->assertRedirect(self::URL);
        $this->assertDatabaseCount('notifications', 2);
        $this->put(self::URL."/$id", ['title' => 'Paused', 'content' => 'Message'])->assertRedirect(self::URL);
        $this->getJson('/announcements/pending')->assertExactJson(['announcements' => []]);
    }

    private function signIn(int $id, string $type = 'employee'): void
    {
        $this->withSession([
            'auth_token' => 'test',
            'user' => ['id' => $id, 'type' => $type, 'name' => 'Test account'],
            'user_preferences' => array_replace(SettingsController::DEFAULT_PREFERENCES, ['language' => 'en']),
        ]);
    }
}
