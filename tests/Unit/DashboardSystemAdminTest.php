<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The system admin (EC Administrator, the holder of Security Center) runs the platform, not a timesheet: the Dashboard
 * must not show Check-in/Check-out, personal attendance numbers, the HR attendance recap or the Leave & Permit button,
 * even when the role also holds the attendance menus. Everybody else keeps the attendance blocks they had.
 */
class DashboardSystemAdminTest extends TestCase
{
    private function render(array $data): string
    {
        // Command Center is its own block with its own queries; leave it out so only the attendance blocks are rendered.
        $source = str_replace("@include('home.command-center')", '<i>COMMAND-CENTER-MARK</i>', file_get_contents(base_path('resources/views/hr-general/dashboard/attendance.blade.php')));
        $tmp = tempnam(sys_get_temp_dir(), 'dash') . '.blade.php';
        file_put_contents($tmp, $source);

        $html = view()->file(
            $tmp,
            [
                'user' => ['id' => 0, 'name' => 'Admin Sistem', 'role' => ['name' => 'EC_ADMINISTRATOR']],
                'can'  => fn (string $slug) => true,
                'data' => $data,
            ]
        );

        try {
            return $html->render();
        } finally {
            @unlink($tmp);
        }
    }

    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not loaded.');
        }
        parent::setUp();

        // The partial looks up the employee and the ESS switches; empty tables are enough for what is tested here.
        Schema::create('employee', fn (Blueprint $t) => $t->id('employee_id'));
        Schema::create('employee_basic_data', function (Blueprint $t) {
            $t->id('basic_data_id');
            $t->unsignedBigInteger('employee_id');
            $t->string('nick_name')->nullable();
        });
        Schema::create('app_configs', function (Blueprint $t) {
            $t->id();
            $t->string('key');
            $t->text('value')->nullable();
            $t->string('description')->nullable();
            $t->timestamps();
        });
    }

    public function test_attendance_blocks_are_hidden_for_the_system_admin_and_kept_for_others(): void
    {
        $admin = $this->render(['security_summary' => ['open_total' => 0]]);
        foreach (['dashAttBand', 'Check-in', 'My attendance', 'Attendance administration', 'Apply Leave'] as $needle) {
            $this->assertStringNotContainsString($needle, $admin, "'{$needle}' must not appear for the system admin");
        }
        $this->assertStringNotContainsString('Welcome', $admin, 'no greeting card: the system overview header carries the greeting');
        $this->assertStringNotContainsString('COMMAND-CENTER-MARK', $admin, 'the system admin has no Command Center');

        $staff = $this->render([]);
        $this->assertStringContainsString('Good ', $staff, 'other roles keep the greeting card');
        $this->assertStringContainsString('COMMAND-CENTER-MARK', $staff, 'other roles keep the Command Center');
        foreach (['dashAttBand', 'Check-in', 'My attendance', 'Attendance administration', 'Apply Leave'] as $needle) {
            $this->assertStringContainsString($needle, $staff, "'{$needle}' must stay for other roles");
        }
    }

    /** Renders home.blade.php on a plain layout, with the attendance partial (and its Command Center) swapped for a stub. */
    private function renderHome(array $data, callable $can): string
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dashhome' . uniqid();
        mkdir($dir);
        file_put_contents($dir . '/stublayout.blade.php', "@yield('content')\n@stack('scripts')");
        file_put_contents($dir . '/stubattendance.blade.php', "@stack('dash-after-hero')");
        $home = file_get_contents(base_path('resources/views/home/home.blade.php'));
        $home = str_replace(["@extends('dashboard')", "@include('hr-general.dashboard.attendance')"], ["@extends('stublayout')", "@include('stubattendance')"], $home);
        file_put_contents($dir . '/stubhome.blade.php', $home);
        view()->addLocation($dir);

        try {
            return view('stubhome', ['user' => ['id' => 0, 'name' => 'X', 'role' => ['name' => 'R']], 'data' => $data, 'can' => $can])->render();
        } finally {
            array_map('unlink', glob($dir . '/*'));
            @rmdir($dir);
        }
    }

    public function test_the_system_admin_dashboard_shows_system_checks_and_tools_not_business_numbers(): void
    {
        $data = [
            'employee' => 12, 'customers' => 3, 'active_projects' => 2,
            'ticket_stats' => ['total' => 40, 'open' => 5, 'inprocess' => 2],
            'security_summary' => ['open_total' => 1, 'open_critical' => 0, 'open_high' => 0, 'locked_accounts' => 0],
            'schedule_summary' => ['total' => 10, 'issues' => 2],
            'queue_summary' => ['total' => 3, 'unhealthy' => 0],
            'failed_jobs_count' => 0,
        ];
        $html = $this->renderHome($data, fn (string $slug) => true);

        foreach (['System status', 'Things to watch', 'Scheduled tasks', '8 of 10 on track', 'Infrastructure', 'Open security events', 'Failed jobs', 'Recent failed sign-ins', 'Locked accounts', 'System tools', 'Security Center', 'Login Log'] as $needle) {
            $this->assertStringContainsString($needle, $html, "'{$needle}' must be on the system admin dashboard");
        }
        foreach (['Company overview', 'Ticket overview', 'Quick navigation', 'Employees', 'Total Tickets'] as $needle) {
            $this->assertStringNotContainsString($needle, $html, "'{$needle}' must not be on the system admin dashboard: " . substr($html, max(0, (int) strpos($html, $needle) - 120), 260));
        }
        $this->assertLessThan(strpos($html, 'Things to watch'), strpos($html, 'System status'));
        $this->assertLessThan(strpos($html, 'Infrastructure'), strpos($html, 'Open security events'), 'what needs action comes before the infrastructure');

        // A tool the role has no menu for is not offered
        $limited = $this->renderHome($data, fn (string $slug) => $slug === 'control-center.security');
        $this->assertStringContainsString('Security Center', $limited);
        $this->assertStringNotContainsString('Login Log', $limited);
    }

    public function test_other_roles_keep_the_business_dashboard(): void
    {
        $html = $this->renderHome(['ticket_stats' => ['total' => 40, 'open' => 5]], fn (string $slug) => true);

        foreach (['Company overview', 'Ticket overview', 'Quick navigation'] as $needle) {
            $this->assertStringContainsString($needle, $html, "'{$needle}' must stay for other roles");
        }
        foreach (['Things to watch', 'System tools', 'System status'] as $needle) {
            $this->assertStringNotContainsString($needle, $html);
        }
    }

    public function test_the_detail_blocks_render_what_the_service_returns(): void
    {
        $data = [
            'security_summary' => ['open_total' => 1, 'open_critical' => 1, 'open_high' => 0, 'locked_accounts' => 0],
            'schedule_summary' => ['total' => 2, 'issues' => 1],
            'queue_summary'    => ['total' => 1, 'unhealthy' => 1],
            'failed_jobs_count' => 3,
            'admin' => [
                'online_sessions' => 7,
                'failed_logins'   => ['count' => 25, 'recent' => [['who' => 'Rina', 'ip' => '10.1.1.1', 'at' => '5 minutes ago']]],
                'accounts_no_2fa' => 4,
                'security_events' => [['severity' => 'critical', 'module' => 'WAF', 'title' => 'SQL probe on /login', 'ip' => '9.9.9.9', 'at' => '1 hour ago']],
                'failed_jobs'     => [['job' => 'SendInvoice', 'queue' => 'mail', 'error' => 'RuntimeException: boom', 'at' => '2 minutes ago']],
                'audit'           => [['module' => 'Role', 'event' => 'updated', 'text' => 'Changed a role', 'actor' => 'Admin', 'at' => '3 minutes ago']],
                'schedule_tasks'  => [['task_name' => 'x', 'label' => 'Process Incoming Email', 'frequency_label' => 'Every 30 seconds', 'status' => 'failed', 'last_error' => 'IMAP down', 'last_finished_at' => '14 Dec 2026 10:00 WIB', 'is_stale' => true]],
                'queues'          => [['label' => 'Mail queue', 'pending_count' => 120, 'oldest_pending_minutes' => 45, 'is_healthy' => false]],
                'disk'            => ['available' => true, 'used_percent' => 91.5, 'status' => 'critical', 'used_bytes' => 91 * 1073741824, 'total_bytes' => 100 * 1073741824],
                'backup'          => ['count' => 3, 'last_at' => '2026-12-10 01:00:00', 'last_ago' => '4 days ago', 'age_hours' => 96],
                'system_lock'     => ['is_locked' => true],
            ],
        ];
        $html = $this->renderHome($data, fn (string $slug) => true);

        foreach ([
            '>7<', '>25<', '>4<', 'SQL probe on /login', 'SendInvoice', 'RuntimeException: boom', 'Rina',
            'Process Incoming Email', 'IMAP down', 'Mail queue', '120 waiting, oldest 45 min', 'Backlog', '91.5%', '4 days ago',
            'only the protected admin can sign in',
        ] as $needle) {
            $this->assertStringContainsString($needle, $html, "'{$needle}' must be rendered");
        }
        $this->assertStringContainsString('text-amber-800">4 days ago', $html, 'a backup older than 48 hours is flagged');
        $this->assertStringContainsString('bg-red-600', $html, 'a critical disk is red');
        $this->assertStringContainsString('91.5% used, Critical', $html, 'the disk state is written, not only coloured');
        $this->assertStringContainsString('Needs action now', $html);
    }

    private function healthyData(array $over = []): array
    {
        return array_replace_recursive([
            'security_summary' => ['open_total' => 0, 'open_critical' => 0, 'open_high' => 0, 'locked_accounts' => 0],
            'schedule_summary' => ['total' => 4, 'issues' => 0],
            'queue_summary'    => ['total' => 2, 'unhealthy' => 0],
            'failed_jobs_count' => 0,
            'admin' => [
                'online_sessions' => 3, 'failed_logins' => ['count' => 0, 'recent' => []], 'accounts_no_2fa' => 0,
                'security_events' => [], 'failed_jobs' => [], 'audit' => [], 'schedule_tasks' => [], 'queues' => [], 'locked_accounts' => [], 'unavailable' => [],
                'disk' => ['available' => true, 'used_percent' => 40.0, 'status' => 'ok', 'used_bytes' => 40 * 1073741824, 'total_bytes' => 100 * 1073741824],
                'backup' => ['count' => 2, 'last_at' => '2026-12-14 01:00:00', 'last_ago' => '8 hours ago', 'age_hours' => 8],
                'system_lock' => ['is_locked' => false],
            ],
        ], $over);
    }

    public function test_the_status_strip_is_green_only_when_every_signal_is_clear(): void
    {
        $clear = $this->renderHome($this->healthyData(), fn (string $slug) => true);
        $this->assertStringContainsString('All systems normal', $clear);
        $this->assertStringNotContainsString('Needs attention', $clear);
        $this->assertStringNotContainsString('Refresh', $clear, 'no refresh button or as-of line on this page');
        $this->assertStringNotContainsString('As of', $clear);

        // The four old counters stayed clear, but each of these alone must break "all normal" and name its cause
        $cases = [
            'a full disk'     => [['admin' => ['disk' => ['used_percent' => 93.0, 'status' => 'critical']]], 'Disk 93% full', 'Needs action now'],
            'a warm disk'     => [['admin' => ['disk' => ['used_percent' => 85.0, 'status' => 'warning']]], 'Disk 85% full', 'Needs attention'],
            'an old backup'   => [['admin' => ['backup' => ['last_ago' => '4 days ago', 'age_hours' => 96]]], 'Last backup is 4 days ago', 'Needs attention'],
            'no backup'       => [['admin' => ['backup' => ['count' => 0, 'last_at' => null, 'last_ago' => null, 'age_hours' => null]]], 'No backup yet', 'Needs attention'],
            'the system lock' => [['admin' => ['system_lock' => ['is_locked' => true]]], 'System lock is on', 'Needs action now'],
            'many failed sign-ins' => [['admin' => ['failed_logins' => ['count' => 25, 'recent' => []]]], '25 failed sign-ins in 24 hours', 'Needs attention'],
            'a block that could not be read' => [['admin' => ['unavailable' => ['queues']]], 'Could not read: queues', 'Needs attention'],
            'a failing task'  => [['admin' => ['schedule_tasks' => [['task_name' => 'x', 'label' => 'Mail', 'frequency_label' => 'Hourly', 'status' => 'failed', 'last_error' => null, 'last_finished_at' => null, 'is_stale' => false]]], 'schedule_summary' => ['issues' => 1]], '1 scheduled task failing', 'Needs action now'],
        ];
        foreach ($cases as $name => [$over, $cause, $title]) {
            $html = $this->renderHome($this->healthyData($over), fn (string $slug) => true);
            $this->assertStringNotContainsString('All systems normal', $html, $name);
            $this->assertStringContainsString($cause, $html, $name);
            $this->assertStringContainsString($title, $html, $name);
        }
    }

    public function test_the_page_has_one_overview_header_with_the_greeting_and_signed_in_is_a_card(): void
    {
        $html = $this->renderHome($this->healthyData(), fn (string $slug) => true);

        $this->assertStringContainsString('System overview', $html);
        $this->assertMatchesRegularExpression('/Good (morning|afternoon|evening), /', $html);
        $this->assertStringNotContainsString('location.reload()', $html);
        $this->assertStringContainsString('Signed in now', $html);
        $this->assertStringContainsString('people active in the last 15 minutes', $html);
        $this->assertSame(1, substr_count($html, 'Signed in now'), 'it is shown once, as a card');
    }

    public function test_a_critical_event_left_open_for_over_a_week_does_not_keep_the_page_red(): void
    {
        $stale = $this->renderHome($this->healthyData(['security_summary' => ['open_total' => 2, 'open_critical' => 2, 'open_critical_recent' => 0]]), fn (string $slug) => true);
        $this->assertStringContainsString('2 critical security events open for over a week', $stale, 'it is still listed');
        $this->assertStringContainsString('Needs attention', $stale);
        $this->assertStringNotContainsString('Needs action now', $stale);

        $fresh = $this->renderHome($this->healthyData(['security_summary' => ['open_total' => 2, 'open_critical' => 2, 'open_critical_recent' => 1]]), fn (string $slug) => true);
        $this->assertStringContainsString('Needs action now', $fresh);
    }

    public function test_a_block_that_could_not_be_read_says_so_instead_of_looking_empty(): void
    {
        $html = $this->renderHome($this->healthyData(['admin' => ['unavailable' => ['queues', 'failed_jobs']]]), fn (string $slug) => true);

        $this->assertStringContainsString('Queue status could not be read', $html);
        $this->assertStringContainsString('Failed jobs could not be read', $html);
        $this->assertStringNotContainsString('No failed job.', $html);
    }

    public function test_cards_and_links_only_point_to_pages_the_role_may_open(): void
    {
        $html = $this->renderHome($this->healthyData(), fn (string $slug) => false);

        $this->assertStringNotContainsString('href="http://localhost:8000/admin/', $html, 'no link to a Control Center page without its menu');
        $this->assertStringNotContainsString('<a href=', preg_replace('/<nav aria-label="System tools".*?<\/nav>/s', '', $html) ?? '', 'cards are plain boxes without access');
        $this->assertStringContainsString('Open security events', $html, 'the numbers themselves still show');
    }

    public function test_a_bad_card_is_tinted_and_labelled_and_a_clear_one_is_dimmed_with_text(): void
    {
        $html = $this->renderHome($this->healthyData(['security_summary' => ['open_total' => 2, 'open_critical' => 1]]), fn (string $slug) => true);

        $this->assertStringContainsString('Action needed', $html);
        $this->assertStringContainsString('inset 0 3px 0 #dc2626', $html, 'a bad card has a red top edge');
        $this->assertStringContainsString('text-red-700', $html);
        $this->assertStringContainsString('fa-circle-check', $html, 'a clear card carries a check mark');
        $this->assertStringContainsString('OK</p>', $html, 'and says OK in words');
    }

    public function test_the_system_admin_dashboard_has_no_live_check_that_could_stay_on_checking(): void
    {
        $html = $this->renderHome($this->healthyData(), fn (string $slug) => true);

        $this->assertStringNotContainsString('Checking...', $html);
        $this->assertStringNotContainsString('/api/health', $html);
    }

    public function test_scheduled_tasks_show_problems_first_and_summarise_the_rest(): void
    {
        $task = fn (string $label, string $status, bool $stale, ?string $error = null) => ['task_name' => $label, 'label' => $label, 'frequency_label' => 'Hourly', 'status' => $status, 'last_error' => $error, 'last_finished_at' => $status === 'never_run' ? null : '14 Dec 2026 10:00 WIB', 'is_stale' => $stale];
        $data = $this->healthyData(['schedule_summary' => ['total' => 7, 'issues' => 5], 'admin' => ['schedule_tasks' => [
            $task('Mail Sync', 'failed', true, 'IMAP down'),
            $task('Late Report', 'success', true),
            $task('Never A', 'never_run', true), $task('Never B', 'never_run', true), $task('Never C', 'never_run', true),
            $task('Healthy A', 'success', false), $task('Healthy B', 'success', false),
        ]]]);
        $html = $this->renderHome($data, fn (string $slug) => true);

        $this->assertStringContainsString('IMAP down', $html);
        $this->assertStringContainsString('Late Report', $html);
        $this->assertStringContainsString('>3</span> tasks have never run', $html);
        $this->assertStringContainsString('>2</span> tasks are on track', $html);
        $this->assertStringContainsString('Never B', $html, 'the names stay reachable inside the summary row');
        $this->assertSame(1, preg_match('/Late Report.*?>Late</s', $html), 'a late task is badged Late');
        $this->assertSame(0, preg_match('/Late Report.{0,400}>OK</s', $html), 'and not OK at the same time');
    }
}
