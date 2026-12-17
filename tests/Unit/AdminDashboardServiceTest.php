<?php

namespace Tests\Unit;

use App\Services\AdminDashboardService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The numbers and lists on the system admin's Dashboard. Each block reads its own table and must survive that table
 * being absent, so one broken source never takes the Dashboard down.
 */
class AdminDashboardServiceTest extends TestCase
{
    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not loaded.');
        }
        parent::setUp();
        \Illuminate\Support\Facades\Cache::flush();
    }

    private function tables(): void
    {
        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->longText('payload');
            $t->integer('last_activity');
        });
        Schema::create('login_activity', function (Blueprint $t) {
            $t->id('activity_id');
            $t->string('user_name')->nullable();
            $t->string('ip_address')->nullable();
            $t->string('status')->default('success');
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('employee', function (Blueprint $t) {
            $t->id('employee_id');
            $t->boolean('is_active')->default(true);
        });
        Schema::create('auth_users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('employee_id');
            $t->string('email')->nullable();
            $t->timestamp('locked_until')->nullable();
            $t->text('two_factor_secret')->nullable();
            $t->timestamp('two_factor_confirmed_at')->nullable();
        });
        Schema::create('employee_basic_data', function (Blueprint $t) {
            $t->id('basic_data_id');
            $t->unsignedBigInteger('employee_id');
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
        });
        Schema::create('security_events', function (Blueprint $t) {
            $t->id();
            $t->string('severity');
            $t->string('module');
            $t->string('status')->default('open');
            $t->string('title');
            $t->string('ip_address')->nullable();
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('failed_jobs', function (Blueprint $t) {
            $t->id();
            $t->text('queue');
            $t->longText('payload');
            $t->longText('exception');
            $t->timestamp('failed_at')->nullable();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->string('module');
            $t->string('event');
            $t->text('description')->nullable();
            $t->string('actor_name')->nullable();
            $t->timestamp('created_at')->nullable();
        });
    }

    private function signIn(array $user, int $secondsAgo): void
    {
        DB::table('sessions')->insert([
            'id'            => uniqid('s', true),
            'payload'       => base64_encode(serialize(['user' => $user])),
            'last_activity' => time() - $secondsAgo,
        ]);
    }

    public function test_a_missing_table_gives_an_empty_block_not_an_error(): void
    {
        $snap = AdminDashboardService::snapshot();

        $this->assertSame(0, $snap['online_sessions']);
        $this->assertSame(['count' => 0, 'recent' => []], $snap['failed_logins']);
        $this->assertSame(0, $snap['accounts_no_2fa']);
        $this->assertSame([], $snap['security_events']);
        $this->assertSame([], $snap['failed_jobs']);
        $this->assertSame([], $snap['audit']);
        $this->assertFalse($snap['system_lock']['is_locked']);
    }

    public function test_the_blocks_read_their_own_tables(): void
    {
        $this->tables();

        // Online: signed-in people seen within 15 minutes, each person once; a guest and an old session are not counted
        $this->signIn(['id' => 1, 'name' => 'A'], 60);
        $this->signIn(['id' => 1, 'name' => 'A'], 120);
        $this->signIn(['id' => 2, 'name' => 'B'], 600);
        $this->signIn(['id' => 3, 'name' => 'C'], 3600);
        DB::table('sessions')->insert(['id' => 'guest', 'payload' => base64_encode(serialize(['_token' => 'x'])), 'last_activity' => time()]);

        // Failed sign-ins: last 24 hours only, newest first
        foreach ([[1, 'Rina'], [2, null], [30, 'Old']] as [$hours, $name]) {
            DB::table('login_activity')->insert(['user_name' => $name, 'ip_address' => '10.0.0.' . $hours, 'status' => 'failed', 'created_at' => now()->subHours($hours)]);
        }
        DB::table('login_activity')->insert(['user_name' => 'Ok', 'ip_address' => '10.0.0.9', 'status' => 'success', 'created_at' => now()]);

        // 2FA: active accounts without a confirmed app
        DB::table('employee')->insert([['employee_id' => 1, 'is_active' => true], ['employee_id' => 2, 'is_active' => true], ['employee_id' => 3, 'is_active' => true], ['employee_id' => 4, 'is_active' => false]]);
        DB::table('auth_users')->insert([
            ['employee_id' => 1, 'two_factor_secret' => 's', 'two_factor_confirmed_at' => now()],
            ['employee_id' => 2, 'two_factor_secret' => 's', 'two_factor_confirmed_at' => null],
            ['employee_id' => 3, 'two_factor_secret' => null, 'two_factor_confirmed_at' => null],
            ['employee_id' => 4, 'two_factor_secret' => null, 'two_factor_confirmed_at' => null],
        ]);

        // Security events: open only, most severe first
        foreach ([
            ['severity' => 'low', 'module' => 'Auth', 'title' => 'Low one', 'created_at' => now()],
            ['severity' => 'critical', 'module' => 'WAF', 'title' => 'Critical one', 'ip_address' => '1.2.3.4', 'created_at' => now()->subHour()],
            ['severity' => 'high', 'module' => 'Auth', 'title' => 'Resolved one', 'status' => 'resolved', 'created_at' => now()],
        ] as $row) {
            DB::table('security_events')->insert($row);
        }

        // Failed jobs: class name from the payload, first line of the error
        DB::table('failed_jobs')->insert(['queue' => 'mail', 'payload' => json_encode(['displayName' => 'App\\Jobs\\SendInvoice']), 'exception' => "RuntimeException: boom\n#0 stack", 'failed_at' => now()]);

        DB::table('audit_logs')->insert(['module' => 'Role', 'event' => 'updated', 'description' => 'Changed a role', 'actor_name' => null, 'created_at' => now()]);

        $snap = AdminDashboardService::snapshot();

        $this->assertSame(2, $snap['online_sessions']);
        $this->assertSame(2, $snap['failed_logins']['count']);
        $this->assertSame(['Rina', 'Unknown account'], array_column($snap['failed_logins']['recent'], 'who'));
        $this->assertSame(2, $snap['accounts_no_2fa']);
        $this->assertSame(['Critical one', 'Low one'], array_column($snap['security_events'], 'title'));
        $this->assertSame('SendInvoice', $snap['failed_jobs'][0]['job']);
        $this->assertSame('RuntimeException: boom', $snap['failed_jobs'][0]['error']);
        $this->assertSame('System', $snap['audit'][0]['actor']);
    }

    public function test_a_failed_read_is_reported_not_shown_as_empty(): void
    {
        $this->tables();
        Schema::drop('failed_jobs');
        Schema::drop('security_events');

        $snap = AdminDashboardService::snapshot();

        $this->assertContains('failed_jobs', $snap['unavailable']);
        $this->assertContains('security_events', $snap['unavailable']);
        $this->assertNotContains('failed_logins', $snap['unavailable'], 'a block that read fine is not reported');

        // The list is rebuilt for every snapshot, a later healthy read does not inherit the old report
        $this->tables2();
        $later = AdminDashboardService::snapshot()['unavailable'];
        $this->assertNotContains('failed_jobs', $later);
        $this->assertNotContains('security_events', $later);
    }

    private function tables2(): void
    {
        Schema::create('failed_jobs', function (Blueprint $t) {
            $t->id();
            $t->text('queue');
            $t->longText('payload');
            $t->longText('exception');
            $t->timestamp('failed_at')->nullable();
        });
        Schema::create('security_events', function (Blueprint $t) {
            $t->id();
            $t->string('severity');
            $t->string('module');
            $t->string('status')->default('open');
            $t->string('title');
            $t->string('ip_address')->nullable();
            $t->timestamp('created_at')->nullable();
        });
    }

    public function test_locked_accounts_are_listed_with_name_and_time_left(): void
    {
        $this->tables();
        DB::table('employee_basic_data')->insert(['employee_id' => 1, 'first_name' => 'Rina', 'last_name' => 'Putri']);
        DB::table('auth_users')->insert([
            ['employee_id' => 1, 'email' => 'rina@example.test', 'locked_until' => now()->addMinutes(20)],
            ['employee_id' => 2, 'email' => 'budi@example.test', 'locked_until' => now()->addMinutes(5)],
            ['employee_id' => 3, 'email' => 'old@example.test', 'locked_until' => now()->subMinutes(5)],
            ['employee_id' => 4, 'email' => 'free@example.test', 'locked_until' => null],
        ]);

        $locked = AdminDashboardService::snapshot()['locked_accounts'];

        $this->assertSame(['budi@example.test', 'rina@example.test'], array_column($locked, 'email'), 'soonest to unlock first; expired and unlocked accounts are not listed');
        $this->assertSame('Rina Putri', $locked[1]['who']);
        $this->assertSame('budi@example.test', $locked[0]['who'], 'with no name on file the email is shown');
    }

    public function test_the_alert_thresholds_are_named_constants(): void
    {
        $this->assertSame(20, AdminDashboardService::FAILED_LOGIN_ALERT);
        $this->assertSame(48, AdminDashboardService::BACKUP_MAX_AGE_HOURS);
    }

    public function test_tasks_that_need_attention_come_first(): void
    {
        Schema::create('scheduled_task_status', function (Blueprint $t) {
            $t->id();
            $t->string('task_name')->unique();
            $t->timestamp('last_started_at')->nullable();
            $t->timestamp('last_finished_at')->nullable();
            $t->string('last_status')->nullable();
            $t->integer('last_exit_code')->nullable();
            $t->integer('last_duration_ms')->nullable();
            $t->text('last_error')->nullable();
            $t->integer('consecutive_failures')->default(0);
            $t->integer('total_runs')->default(0);
            $t->timestamp('stale_notified_at')->nullable();
            $t->timestamp('updated_at')->nullable();
        });
        // One known task finished fine just now, one failed; the rest of the known tasks never ran
        foreach ([
            ['task_name' => 'scheduler-heartbeat', 'last_status' => 'success', 'last_finished_at' => now(), 'last_started_at' => now()],
            ['task_name' => 'email-process-inbox', 'last_status' => 'failed', 'last_finished_at' => now(), 'last_started_at' => now(), 'last_error' => 'boom'],
        ] as $row) {
            DB::table('scheduled_task_status')->insert($row);
        }

        $tasks = AdminDashboardService::snapshot()['schedule_tasks'];

        $this->assertSame('failed', $tasks[0]['status']);
        $this->assertSame('never_run', $tasks[1]['status']);
        $this->assertSame('success', end($tasks)['status'], 'a healthy task goes last');
    }

    public function test_last_backup_comes_from_the_backup_folder(): void
    {
        Storage::fake('local');
        $this->assertSame(['count' => 0, 'last_at' => null, 'last_ago' => null, 'age_hours' => null], AdminDashboardService::snapshot()['backup']);

        \Illuminate\Support\Facades\Cache::flush();
        Storage::disk('local')->put('backups/db-1.sql.gz', 'x');
        Storage::disk('local')->put('backups/notes.txt', 'x');

        $backup = AdminDashboardService::snapshot()['backup'];
        $this->assertSame(1, $backup['count'], 'only .sql and .sql.gz files count');
        $this->assertSame(0, $backup['age_hours']);
    }
}
