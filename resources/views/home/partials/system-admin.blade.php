{{--
    DASHBOARD ADMIN SISTEM (EC Administrator)
    ====================================================================
    Disisipkan dari home.blade.php hanya bila $sysAdmin, tepat di bawah kartu sapaan. Data dari
    App\Services\AdminDashboardService::snapshot() ($data['admin']) dan ringkasan controller
    ($data['security_summary'], ['schedule_summary'], ['queue_summary'], ['failed_jobs_count']).

    Susunan mengikuti uji "5 detik": strip status (apa yang salah, dengan tautan) -> kartu pemicu -> yang perlu
    ditindak (security event, failed job) -> penjadwal dan infrastruktur -> login gagal dan akun terkunci -> pintasan.
    Semua data dibaca SEKALI saat halaman dibuka (memuat ulang halaman = membaca ulang); tidak ada pemeriksaan live,
    jadi tidak ada keadaan "Checking..." yang bisa macet atau berbohong. Blok yang gagal dibaca dilaporkan di strip
    ($adm['unavailable']) alih-alih tampil kosong seolah sehat.
    Status selalu disertai teks, bukan warna saja. Tautan hanya dirender bila role memegang menu tujuan ($can).
--}}
@php
    $adm    = $data['admin'] ?? [];
    $sec    = $data['security_summary'] ?? ['open_total' => 0, 'open_critical' => 0, 'open_high' => 0, 'locked_accounts' => 0];
    $qs     = $data['queue_summary']    ?? ['total' => 0, 'unhealthy' => 0];
    $ss     = $data['schedule_summary'] ?? ['total' => 0, 'issues' => 0];
    $failedJobsTotal = (int) ($data['failed_jobs_count'] ?? 0);
    $tasks  = $adm['schedule_tasks'] ?? [];
    $queues = $adm['queues'] ?? [];
    $disk   = $adm['disk'] ?? ['available' => false];
    $backup = $adm['backup'] ?? ['count' => 0, 'last_at' => null];
    $lock   = $adm['system_lock'] ?? ['is_locked' => false];
    $failedLogins = $adm['failed_logins'] ?? ['count' => 0, 'recent' => []];
    $no2fa  = (int) ($adm['accounts_no_2fa'] ?? 0);
    $online = (int) ($adm['online_sessions'] ?? 0);
    $unavailable = $adm['unavailable'] ?? [];
    $lockedAccounts = $adm['locked_accounts'] ?? [];

    $loginAlert = \App\Services\AdminDashboardService::FAILED_LOGIN_ALERT;
    $backupMax  = \App\Services\AdminDashboardService::BACKUP_MAX_AGE_HOURS;

    $href = fn (string $slug, string $route) => $can($slug) ? route($route) : null;

    $diskPct   = $disk['used_percent'] ?? null;
    $diskState = $disk['status'] ?? 'unknown';
    $diskWord  = ['critical' => 'Critical', 'warning' => 'Warning', 'ok' => 'OK'][$diskState] ?? 'Unknown';
    $diskBar   = $diskState === 'critical' ? 'bg-red-600' : ($diskState === 'warning' ? 'bg-amber-500' : 'bg-emerald-600');
    $diskText  = $diskState === 'critical' ? 'text-red-700' : ($diskState === 'warning' ? 'text-amber-700' : 'text-emerald-700');
    $backupNone = $backup['last_at'] === null;
    $backupOld  = !$backupNone && ($backup['age_hours'] ?? 0) > $backupMax;
    $failedTasks = collect($tasks)->where('status', 'failed')->count();
    $fmtGb = fn ($b) => $b === null ? '-' : number_format($b / 1073741824, 1) . ' GB';

    // ── Strip status: semua sinyal, bukan hanya empat angka. Tiap butir: [tingkat, teks, tautan]. ──
    $issues = [];
    $plural = fn (int $n, string $one, string $many) => $n . ' ' . ($n === 1 ? $one : $many);
    // A critical event only turns the strip red while it is recent; one left open for over a week stays listed (amber) as unresolved.
    $recentCritical = (int) ($sec['open_critical_recent'] ?? $sec['open_critical']);
    if ($sec['open_critical'] > 0)      $issues[] = [$recentCritical > 0 ? 'critical' : 'warn', $plural($sec['open_critical'], 'critical security event', 'critical security events') . ($recentCritical > 0 ? '' : ' open for over a week'), $href('control-center.security', 'admin.security-center')];
    if ($sec['open_high'] > 0)          $issues[] = ['warn', $plural($sec['open_high'], 'high security event', 'high security events'), $href('control-center.security', 'admin.security-center')];
    if ($failedTasks > 0)               $issues[] = ['critical', $plural($failedTasks, 'scheduled task failing', 'scheduled tasks failing'), $href('control-center.schedule-monitor', 'admin.schedule-monitor')];
    if ($ss['issues'] > $failedTasks)   $issues[] = ['warn', $plural($ss['issues'] - $failedTasks, 'scheduled task late or never run', 'scheduled tasks late or never run'), $href('control-center.schedule-monitor', 'admin.schedule-monitor')];
    if ($qs['unhealthy'] > 0)           $issues[] = ['warn', $plural($qs['unhealthy'], 'queue backed up', 'queues backed up'), $href('control-center.schedule-monitor', 'admin.schedule-monitor')];
    if ($failedJobsTotal > 0)           $issues[] = ['warn', $plural($failedJobsTotal, 'failed job', 'failed jobs'), $href('control-center.failed-jobs', 'admin.failed-jobs')];
    if ($sec['locked_accounts'] > 0)    $issues[] = ['warn', $plural($sec['locked_accounts'], 'locked account', 'locked accounts'), $href('control-center.sessions', 'admin.sessions')];
    if ($lock['is_locked'])             $issues[] = ['critical', 'System lock is on', $href('control-center.sessions', 'admin.sessions')];
    if ($diskState === 'critical')      $issues[] = ['critical', 'Disk ' . $diskPct . '% full', $href('control-center.schedule-monitor', 'admin.schedule-monitor')];
    elseif ($diskState === 'warning')   $issues[] = ['warn', 'Disk ' . $diskPct . '% full', $href('control-center.schedule-monitor', 'admin.schedule-monitor')];
    if ($backupNone && !in_array('backup', $unavailable, true)) $issues[] = ['warn', 'No backup yet', $href('control-center.backup', 'admin.backup')];
    elseif ($backupOld)                 $issues[] = ['warn', 'Last backup is ' . ($backup['last_ago'] ?? 'old'), $href('control-center.backup', 'admin.backup')];
    if ($failedLogins['count'] >= $loginAlert) $issues[] = ['warn', $failedLogins['count'] . ' failed sign-ins in 24 hours', $href('control-center.login-log', 'admin.login-log')];
    if (!empty($unavailable))           $issues[] = ['warn', 'Could not read: ' . implode(', ', array_map(fn ($b) => str_replace('_', ' ', $b), $unavailable)), null];

    $hasCritical = collect($issues)->contains(fn ($i) => $i[0] === 'critical');
    $stripAccent = $hasCritical ? 'sa-accent-bad' : (!empty($issues) ? 'sa-accent-warn' : 'sa-accent-ok');
    $saHour = now()->hour;
    $saGreeting = $saHour < 12 ? 'Good morning' : ($saHour < 17 ? 'Good afternoon' : 'Good evening');
    $saFirstName = \App\Models\Employee::find($user['id'] ?? 0)?->basicData?->nick_name ?: explode(' ', $user['name'] ?? 'Admin')[0];
    $stripHead = $hasCritical ? 'text-red-700' : (!empty($issues) ? 'text-amber-700' : 'text-emerald-700');
    $stripIcon = $hasCritical ? 'fa-circle-exclamation text-red-600' : (!empty($issues) ? 'fa-triangle-exclamation text-amber-600' : 'fa-circle-check text-emerald-600');
    $stripTitle = $hasCritical ? 'Needs action now' : (!empty($issues) ? 'Needs attention' : 'All systems normal');

    // ── Kartu pemicu. state: bad (merah) | warn (kuning) | ok (nol, diredupkan dengan centang). ──
    $cards = [
        ['label' => 'Open security events', 'val' => $sec['open_total'], 'hint' => $sec['open_critical'] > 0 ? $sec['open_critical'] . ' critical' : ($sec['open_high'] > 0 ? $sec['open_high'] . ' high' : 'none critical or high'),
         'icon' => 'fa-shield-halved', 'state' => $recentCritical > 0 ? 'bad' : ($sec['open_total'] > 0 ? 'warn' : 'ok'), 'href' => $href('control-center.security', 'admin.security-center')],
        ['label' => 'Locked accounts', 'val' => $sec['locked_accounts'], 'hint' => 'locked out after failed sign-ins',
         'icon' => 'fa-lock', 'state' => $sec['locked_accounts'] > 0 ? 'warn' : 'ok', 'href' => $href('control-center.sessions', 'admin.sessions')],
        ['label' => 'Failed jobs', 'val' => $failedJobsTotal, 'hint' => 'waiting to be retried or cleared',
         'icon' => 'fa-triangle-exclamation', 'state' => $failedJobsTotal > 0 ? 'warn' : 'ok', 'href' => $href('control-center.failed-jobs', 'admin.failed-jobs')],
        ['label' => 'Failed sign-ins (24h)', 'val' => $failedLogins['count'], 'hint' => 'flagged from ' . $loginAlert . ' or more',
         'icon' => 'fa-user-xmark', 'state' => $failedLogins['count'] >= $loginAlert ? 'warn' : 'ok', 'href' => $href('control-center.login-log', 'admin.login-log')],
        ['label' => 'Accounts without 2FA', 'val' => $no2fa, 'hint' => 'active accounts with no 2FA app',
         'icon' => 'fa-mobile-screen', 'state' => $no2fa > 0 ? 'warn' : 'ok', 'href' => $href('control-center.two-factor-enforcement', 'admin.two-factor-enforcement')],
        ['label' => 'System lock', 'val' => $lock['is_locked'] ? 'On' : 'Off', 'hint' => $lock['is_locked'] ? 'only the protected admin can sign in' : 'everyone can sign in',
         'icon' => 'fa-key', 'state' => $lock['is_locked'] ? 'bad' : 'ok', 'href' => $href('control-center.sessions', 'admin.sessions')],
        // Informasi saja (tanpa status baik/buruk): orang yang sedang aktif.
        ['label' => 'Signed in now', 'val' => $online, 'hint' => 'people active in the last 15 minutes',
         'icon' => 'fa-user-check', 'state' => 'info', 'href' => $href('control-center.sessions', 'admin.sessions')],
    ];
    $cardCls = [
        'bad'  => 'border-red-300 bg-red-50',
        'warn' => 'border-amber-200 bg-amber-50',
        'ok'   => 'border-gray-200 bg-white',
    ];
    $cardNum = ['bad' => 'text-red-700', 'warn' => 'text-amber-700', 'ok' => 'text-gray-600'];
    $cardTag = ['bad' => ['Action needed', 'bg-red-100 text-red-800'], 'warn' => ['Attention', 'bg-amber-100 text-amber-800'], 'ok' => ['OK', 'bg-emerald-50 text-emerald-700']];

    $sevCls = ['critical' => 'bg-red-100 text-red-800', 'high' => 'bg-orange-100 text-orange-800', 'medium' => 'bg-amber-100 text-amber-800', 'low' => 'bg-gray-100 text-gray-700'];
    $taskBadge = [
        'success'   => ['OK',        'bg-emerald-50 text-emerald-700'],
        'failed'    => ['Failed',    'bg-red-50 text-red-700'],
        'running'   => ['Running',   'bg-blue-50 text-blue-700'],
        'skipped'   => ['Skipped',   'bg-gray-100 text-gray-700'],
        'never_run' => ['Never run', 'bg-amber-50 text-amber-800'],
    ];

    $card = 'min-w-0 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm';
    $head = 'flex flex-wrap items-center justify-between gap-x-3 gap-y-1 border-b border-gray-100 px-5 py-3.5';

    $sysTools = [];
    $addTool = function (bool $ok, string $route, string $icon, string $color, string $label, string $desc) use (&$sysTools) {
        if ($ok) $sysTools[] = compact('route', 'icon', 'color', 'label', 'desc');
    };
    $addTool($can('control-center.security'),          route('admin.security-center'), 'fa-shield-halved',        'text-red-600',     'Security Center',  'Security events and detections');
    $addTool($can('control-center.sessions'),          route('admin.sessions'),        'fa-user-lock',            'text-amber-600',   'Sessions',         'Active sessions, force sign-out, system lock');
    $addTool($can('control-center.schedule-monitor'),  route('admin.schedule-monitor'),'fa-clock',                'text-sky-600',     'Schedule Monitor', 'Scheduled tasks, queue workers, disk');
    $addTool($can('control-center.failed-jobs'),       route('admin.failed-jobs'),     'fa-triangle-exclamation', 'text-rose-600',    'Failed Jobs',      'Retry or clear failed queue jobs');
    $addTool($can('control-center.activity-log'),      route('admin.activity-log'),    'fa-list-check',           'text-indigo-600',  'Activity Log',     'Who did what in the system');
    $addTool($can('control-center.audit-log'),         route('admin.audit-log'),       'fa-clipboard-check',      'text-emerald-600', 'Audit Log',        'Changes to data and settings');
    $addTool($can('control-center.login-log'),         route('admin.login-log'),       'fa-right-to-bracket',     'text-blue-600',    'Login Log',        'Sign-in attempts and sources');
    $addTool($can('control-center.backup'),            route('admin.backup'),          'fa-database',             'text-gray-600',    'Backup',           'Create and restore database backups');
    $addTool($can('control-center.two-factor-enforcement'), route('admin.two-factor-enforcement'), 'fa-mobile-screen', 'text-violet-600', '2FA Enforcement', 'Who must use two-factor sign-in');
    $addTool($can('control-center.ai-usage'),          route('admin.ai-usage'),        'fa-robot',                'text-teal-600',    'AI Usage',         'AI requests and balance');
    $addTool($can('management'),                       route('admin.index'),           'fa-gauge-high',           'text-gray-600',    'Control Center',   'All system settings');
@endphp

{{-- ── Kepala halaman + strip status ─────────────────────────────────────────────────── --}}
<header>
    <div class="min-w-0">
        <h2 class="text-2xl font-bold text-gray-900">System overview</h2>
        <p class="mt-0.5 text-base text-gray-600">{{ $saGreeting }}, {{ $saFirstName }}. {{ now()->translatedFormat('l, d F Y') }}</p>
    </div>
</header>

<section aria-labelledby="saStatusHead" class="rounded-xl border border-gray-200 bg-white px-5 py-3.5 shadow-sm {{ $stripAccent }}">
    <h2 id="saStatusHead" class="sr-only">System status</h2>
    <div class="flex flex-wrap items-center gap-x-4 gap-y-2" role="status">
        <p class="flex items-center gap-2 text-sm font-bold {{ $stripHead }}">
            <i class="fas {{ $stripIcon }}" aria-hidden="true"></i>{{ $stripTitle }}
        </p>
        @if(!empty($issues))
        <ul class="flex flex-wrap gap-2">
            @foreach($issues as [$lvl, $text, $to])
            @php $dot = $lvl === 'critical' ? '#dc2626' : '#d97706'; @endphp
            <li>
                @if($to)<a href="{{ $to }}" class="sa-chip sa-chip-sm"><span class="sa-dot" style="background:{{ $dot }}"></span>{{ $text }}</a>
                @else<span class="sa-chip sa-chip-sm"><span class="sa-dot" style="background:{{ $dot }}"></span>{{ $text }}</span>@endif
            </li>
            @endforeach
        </ul>
        @else
        <p class="text-sm text-gray-600">Security, scheduler, queues, disk and backup show no problem.</p>
        @endif
    </div>
</section>

{{-- ── Kartu pantauan: satu kartu bersekat (gaya sama dengan Company overview di dashboard lain) ── --}}
<section aria-labelledby="saCardsHead" class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
    <h2 id="saCardsHead" class="sr-only">Things to watch</h2>
    <div class="sa-cells grid grid-cols-2 gap-px bg-gray-200 sm:grid-cols-3">
        @foreach($cards as $c)
        @php
            $tone  = ['bad' => ['#dc2626', 'text-red-700', 'fa-circle-exclamation'], 'warn' => ['#d97706', 'text-amber-700', 'fa-triangle-exclamation'], 'ok' => [null, 'text-emerald-700', 'fa-circle-check'], 'info' => [null, 'text-gray-600', null]][$c['state']];
            $word  = ['bad' => 'Action needed', 'warn' => 'Attention', 'ok' => 'OK', 'info' => ''][$c['state']];
        @endphp
        <{{ $c['href'] ? 'a' : 'div' }} @if($c['href']) href="{{ $c['href'] }}" @endif class="sa-card block min-w-0 bg-white px-5 py-4 {{ $loop->last ? 'sa-last' : '' }} {{ $c['href'] ? 'hover:bg-gray-50' : '' }}" @if($tone[0]) style="box-shadow: inset 0 3px 0 {{ $tone[0] }}" @endif>
            <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-600">{{ $c['label'] }}</p>
            <p class="mt-2 text-3xl font-bold leading-none tabular-nums {{ in_array($c['state'], ['ok', 'info'], true) ? 'text-gray-800' : $tone[1] }}">{{ $c['val'] }}</p>
            @if($word !== '')<p class="mt-2 flex items-center gap-1.5 text-xs font-semibold {{ $tone[1] }}"><i class="fas {{ $tone[2] }}" aria-hidden="true"></i>{{ $word }}</p>@endif
            <p class="{{ $word !== '' ? 'mt-0.5' : 'mt-2' }} text-xs text-gray-600">{{ $c['hint'] }}</p>
        </{{ $c['href'] ? 'a' : 'div' }}>
        @endforeach
    </div>
</section>

{{-- ── Yang perlu ditindak: security event di kiri, tiga daftar kecil bertumpuk di kanan ───────── --}}
<section aria-label="Things that need action" class="grid grid-cols-1 gap-6 xl:grid-cols-3">

    <div class="{{ $card }} xl:col-span-2">
        <div class="{{ $head }}">
            <div>
                <h2 class="text-sm font-semibold text-gray-900">Open security events</h2>
                <p class="text-xs text-gray-600">Most severe first</p>
            </div>
            @if($can('control-center.security'))<a href="{{ route('admin.security-center') }}" class="sa-link text-red-700">Security Center <i class="fas fa-arrow-right ml-1 text-[10px]" aria-hidden="true"></i></a>@endif
        </div>
        @if(in_array('security_events', $unavailable, true))
        <p class="px-5 py-6 text-sm text-amber-800">Security events could not be read. Check the application log.</p>
        @else
        @forelse($adm['security_events'] ?? [] as $e)
        @php $to = $can('control-center.security') ? route('admin.security-center') : null; @endphp
        <{{ $to ? 'a' : 'div' }} @if($to) href="{{ $to }}" @endif class="sa-row flex items-start gap-3 border-b border-gray-100 px-5 py-2.5 last:border-b-0" title="{{ $e['at_full'] ?? '' }}">
            <span class="mt-0.5 inline-flex shrink-0 items-center justify-center rounded py-0.5 text-[10px] font-bold uppercase {{ $sevCls[$e['severity']] ?? $sevCls['low'] }}" style="width: 4.5rem">{{ $e['severity'] }}</span>
            <span class="min-w-0 flex-1">
                <span class="block text-sm font-medium text-gray-900 sm:truncate" title="{{ $e['title'] }}">{{ $e['title'] }}</span>
                <span class="block text-xs text-gray-600">{{ $e['module'] }}{{ $e['ip'] ? ' · ' . $e['ip'] : '' }}<span class="sm:hidden"> · {{ $e['at'] }}</span></span>
            </span>
            <span class="hidden shrink-0 text-xs text-gray-600 sm:block">{{ $e['at'] }}</span>
        </{{ $to ? 'a' : 'div' }}>
        @empty
        <p class="px-5 py-6 text-sm text-gray-600"><i class="fas fa-check mr-1.5 text-emerald-600" aria-hidden="true"></i>No open security event.</p>
        @endforelse
        @endif
    </div>

    <div class="flex min-w-0 flex-col gap-6">
        <div class="{{ $card }} flex-1">
            <div class="{{ $head }}">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900">Failed jobs</h2>
                    <p class="text-xs text-gray-600">Newest {{ count($adm['failed_jobs'] ?? []) }} of {{ $failedJobsTotal }}</p>
                </div>
                @if($can('control-center.failed-jobs'))<a href="{{ route('admin.failed-jobs') }}" class="sa-link text-red-700">Failed Jobs <i class="fas fa-arrow-right ml-1 text-[10px]" aria-hidden="true"></i></a>@endif
            </div>
            @if(in_array('failed_jobs', $unavailable, true))
            <p class="px-5 py-6 text-sm text-amber-800">Failed jobs could not be read. Check the application log.</p>
            @else
            @forelse($adm['failed_jobs'] ?? [] as $j)
            @php $to = $can('control-center.failed-jobs') ? route('admin.failed-jobs') : null; @endphp
            <{{ $to ? 'a' : 'div' }} @if($to) href="{{ $to }}" @endif class="sa-row block border-b border-gray-100 px-5 py-2.5 last:border-b-0" title="{{ $j['at_full'] ?? '' }}">
                <span class="flex items-center justify-between gap-3">
                    <span class="min-w-0 truncate text-sm font-medium text-gray-900">{{ $j['job'] }} <span class="text-xs font-normal text-gray-600">on {{ $j['queue'] }}</span></span>
                    <span class="shrink-0 text-xs text-gray-600">{{ $j['at'] }}</span>
                </span>
                <span class="block truncate text-xs text-red-700" title="{{ $j['error_full'] ?? $j['error'] }}">{{ $j['error'] }}</span>
            </{{ $to ? 'a' : 'div' }}>
            @empty
            <p class="px-5 py-6 text-sm text-gray-600"><i class="fas fa-check mr-1.5 text-emerald-600" aria-hidden="true"></i>No failed job.</p>
            @endforelse
            @endif
        </div>

        <div class="{{ $card }} flex-1">
            <div class="{{ $head }}">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900">Locked accounts</h2>
                    <p class="text-xs text-gray-600">Locked out after too many failed sign-ins</p>
                </div>
                @if($can('control-center.sessions'))<a href="{{ route('admin.sessions') }}" class="sa-link text-red-700">Sessions <i class="fas fa-arrow-right ml-1 text-[10px]" aria-hidden="true"></i></a>@endif
            </div>
            @if(in_array('locked_accounts', $unavailable, true))
            <p class="px-5 py-6 text-sm text-amber-800">Locked accounts could not be read. Check the application log.</p>
            @else
            @forelse($lockedAccounts as $a)
            <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-5 py-2.5 last:border-b-0" title="Unlocks at {{ $a['until_full'] ?? '' }}">
                <span class="min-w-0">
                    <span class="block truncate text-sm font-medium text-gray-900">{{ $a['who'] }}</span>
                    <span class="block truncate text-xs text-gray-600">{{ $a['email'] }}</span>
                </span>
                <span class="shrink-0 text-xs text-gray-600">unlocks in {{ $a['until'] }}</span>
            </div>
            @empty
            <p class="px-5 py-6 text-sm text-gray-600"><i class="fas fa-check mr-1.5 text-emerald-600" aria-hidden="true"></i>No account is locked.</p>
            @endforelse
            @endif
        </div>

        <div class="{{ $card }} flex-1">
            <div class="{{ $head }}">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900">Recent failed sign-ins</h2>
                    <p class="text-xs text-gray-600">{{ $failedLogins['count'] }} in the last 24 hours</p>
                </div>
                @if($can('control-center.login-log'))<a href="{{ route('admin.login-log') }}" class="sa-link text-red-700">Login Log <i class="fas fa-arrow-right ml-1 text-[10px]" aria-hidden="true"></i></a>@endif
            </div>
            @if(in_array('failed_logins', $unavailable, true))
            <p class="px-5 py-6 text-sm text-amber-800">Sign-ins could not be read. Check the application log.</p>
            @else
            @forelse($failedLogins['recent'] as $l)
            @php $to = $can('control-center.login-log') ? route('admin.login-log') : null; @endphp
            <{{ $to ? 'a' : 'div' }} @if($to) href="{{ $to }}" @endif class="sa-row flex items-center justify-between gap-3 border-b border-gray-100 px-5 py-2.5 last:border-b-0" title="{{ $l['at_full'] ?? '' }}">
                <span class="min-w-0">
                    <span class="block truncate text-sm font-medium text-gray-900">{{ $l['who'] }}</span>
                    <span class="block text-xs text-gray-600">{{ $l['ip'] ?: 'Unknown address' }}</span>
                </span>
                <span class="shrink-0 text-xs text-gray-600">{{ $l['at'] }}</span>
            </{{ $to ? 'a' : 'div' }}>
            @empty
            <p class="px-5 py-6 text-sm text-gray-600"><i class="fas fa-check mr-1.5 text-emerald-600" aria-hidden="true"></i>No failed sign-in in the last 24 hours.</p>
            @endforelse
            @endif
        </div>
    </div>
</section>

{{-- ── Penjadwal dan infrastruktur ────────────────────────────────────────────────────── --}}
<section aria-label="Scheduler and infrastructure" class="grid grid-cols-1 gap-6 xl:grid-cols-3">

    <div class="{{ $card }} xl:col-span-2">
        <div class="{{ $head }}">
            <div>
                <h2 class="text-sm font-semibold text-gray-900">Scheduled tasks</h2>
                <p class="text-xs text-gray-600">{{ $ss['total'] - $ss['issues'] }} of {{ $ss['total'] }} on track. Tasks that need attention come first.</p>
            </div>
            @if($can('control-center.schedule-monitor'))<a href="{{ route('admin.schedule-monitor') }}" class="sa-link text-red-700">Schedule Monitor <i class="fas fa-arrow-right ml-1 text-[10px]" aria-hidden="true"></i></a>@endif
        </div>
        @if(in_array('schedule', $unavailable, true))
        <p class="px-5 py-6 text-sm text-amber-800">Scheduled tasks could not be read. Check the application log.</p>
        @elseif(empty($tasks))
        <p class="px-5 py-6 text-sm text-gray-600">No scheduled task is known yet.</p>
        @else
        @php
            // Perlu perhatian dulu (gagal, terlambat). Yang belum pernah jalan dan yang sehat diringkas, supaya 10 baris "Never run"
            // yang sama tidak menutupi halaman; namanya tetap bisa dibuka lewat baris ringkasnya.
            $taskAttention = array_values(array_filter($tasks, fn ($t) => $t['status'] !== 'never_run' && ($t['status'] === 'failed' || $t['is_stale'])));
            $taskNever     = array_values(array_filter($tasks, fn ($t) => $t['status'] === 'never_run'));
            $taskHealthy   = array_values(array_filter($tasks, fn ($t) => $t['status'] !== 'never_run' && !($t['status'] === 'failed' || $t['is_stale'])));
        @endphp
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <caption class="sr-only">Scheduled tasks that failed or are late</caption>
                <thead class="bg-gray-50 text-[11px] font-semibold uppercase tracking-wide text-gray-600">
                    <tr><th scope="col" class="px-5 py-2">Task</th><th scope="col" class="sa-sm-cell px-3 py-2">Schedule</th><th scope="col" class="sa-sm-cell px-3 py-2">Last finished</th><th scope="col" class="px-5 py-2 text-right">Status</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach(array_slice($taskAttention, 0, 8) as $t)
                    {{-- Terlambat menggantikan "OK": satu tugas tidak boleh tampil sehat dan terlambat sekaligus. --}}
                    @php $b = ($t['is_stale'] && $t['status'] !== 'failed') ? ['Late', 'bg-amber-50 text-amber-800'] : ($taskBadge[$t['status']] ?? [ucfirst($t['status']), 'bg-gray-100 text-gray-700']); @endphp
                    <tr>
                        <td class="px-5 py-2.5">
                            <span class="block font-medium text-gray-900">{{ $t['label'] }}</span>
                            <span class="block text-xs text-gray-600 sm:hidden">{{ $t['frequency_label'] }} · {{ $t['last_finished_at'] ?? 'Never finished' }}</span>
                            @if(!empty($t['last_error']))<span class="block max-w-md truncate text-xs text-red-700" title="{{ $t['last_error'] }}">{{ $t['last_error'] }}</span>@endif
                        </td>
                        <td class="sa-sm-cell whitespace-nowrap px-3 py-2.5 text-xs text-gray-600">{{ $t['frequency_label'] }}</td>
                        <td class="sa-sm-cell whitespace-nowrap px-3 py-2.5 text-xs tabular-nums text-gray-600">{{ $t['last_finished_at'] ?? 'Never' }}</td>
                        <td class="whitespace-nowrap px-5 py-2.5 text-right">
                            <span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $b[1] }}">{{ $b[0] }}</span>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if(count($taskAttention) > 8)<p class="border-t border-gray-100 px-5 py-2 text-xs text-gray-600">{{ count($taskAttention) - 8 }} more in Schedule Monitor.</p>@endif
        @foreach([['Never run', 'tasks have never run', $taskNever, 'bg-amber-50 text-amber-800'], ['On track', 'tasks are on track', $taskHealthy, 'bg-emerald-50 text-emerald-700']] as [$gLabel, $gText, $group, $gCls])
        @if(!empty($group))
        <details class="border-t border-gray-100 px-5 py-2.5 text-sm">
            <summary class="sa-row flex cursor-pointer items-center justify-between gap-3 text-gray-800"><span><span class="font-semibold tabular-nums">{{ count($group) }}</span> {{ count($group) === 1 ? rtrim(str_replace('tasks', 'task', $gText), 's') : $gText }}</span><span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $gCls }}">{{ $gLabel }}</span></summary>
            <ul class="mt-2 grid grid-cols-1 gap-x-6 gap-y-1 text-xs text-gray-600 sm:grid-cols-2">
                @foreach($group as $t)<li class="truncate" title="{{ $t['label'] }} ({{ $t['frequency_label'] }})">{{ $t['label'] }} <span class="text-gray-500">{{ $t['frequency_label'] }}</span></li>@endforeach
            </ul>
        </details>
        @endif
        @endforeach
        @endif
    </div>

    <div class="{{ $card }}">
        <div class="{{ $head }}">
            <div>
                <h2 class="text-sm font-semibold text-gray-900">Infrastructure</h2>
                <p class="text-xs text-gray-600">Queues, disk and backup</p>
            </div>
        </div>
        <ul class="divide-y divide-gray-100">
            @if(in_array('queues', $unavailable, true))
            <li class="px-5 py-3 text-sm text-amber-800">Queue status could not be read. Check the application log.</li>
            @else
            @forelse($queues as $q)
            <li class="flex items-center gap-3 px-5 py-2.5">
                <i class="fas {{ $q['is_healthy'] ? 'fa-circle-check text-emerald-600' : 'fa-circle-exclamation text-red-600' }}" aria-hidden="true"></i>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-medium text-gray-900">{{ $q['label'] }}</span>
                    <span class="block text-xs text-gray-600">{{ $q['pending_count'] }} waiting{{ $q['oldest_pending_minutes'] !== null ? ', oldest ' . $q['oldest_pending_minutes'] . ' min' : '' }}</span>
                </span>
                <span class="text-xs font-semibold {{ $q['is_healthy'] ? 'text-emerald-700' : 'text-red-700' }}">{{ $q['is_healthy'] ? 'Healthy' : 'Backlog' }}</span>
            </li>
            @empty
            <li class="px-5 py-3 text-sm text-gray-600">No queue is monitored.</li>
            @endforelse
            @endif
            <li class="px-5 py-3">
                <div class="mb-1.5 flex items-center justify-between gap-2">
                    <span class="text-sm font-medium text-gray-900">Disk</span>
                    <span class="text-sm font-semibold {{ $diskText }}">{{ $diskPct !== null ? $diskPct . '% used, ' . $diskWord : 'Unknown' }}</span>
                </div>
                @if($diskPct !== null)
                <div class="h-2 w-full overflow-hidden rounded-full bg-gray-100" role="img" aria-label="Disk {{ $diskPct }} percent used, {{ $diskWord }}"><span class="block h-full {{ $diskBar }}" style="width: {{ min(100, $diskPct) }}%"></span></div>
                <p class="mt-1 text-xs text-gray-600">{{ $fmtGb($disk['used_bytes'] ?? null) }} of {{ $fmtGb($disk['total_bytes'] ?? null) }}. Warning from {{ config('schedule_monitor.disk_usage.warning_percent', 80) }}%, critical from {{ config('schedule_monitor.disk_usage.critical_percent', 90) }}%.</p>
                @endif
            </li>
            <li class="flex items-center gap-3 px-5 py-3">
                <i class="fas {{ ($backupNone || $backupOld) ? 'fa-triangle-exclamation text-amber-600' : 'fa-circle-check text-emerald-600' }}" aria-hidden="true"></i>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-medium text-gray-900">Last backup</span>
                    <span class="block text-xs text-gray-600">{{ $backup['count'] }} backup{{ $backup['count'] === 1 ? '' : 's' }} stored. Flagged after {{ $backupMax }} hours.</span>
                </span>
                <span class="text-sm font-semibold {{ ($backupNone || $backupOld) ? 'text-amber-800' : 'text-gray-800' }}">{{ in_array('backup', $unavailable, true) ? 'Unknown' : ($backup['last_ago'] ?? 'None yet') }}</span>
            </li>
        </ul>
    </div>
</section>

{{-- ── Pintasan (ringkas; menu lengkap ada di sidebar) ────────────────────────────────── --}}
@if(!empty($sysTools))
<section aria-label="System tools">
    <h3 class="mb-3 text-xs font-semibold uppercase tracking-wider text-gray-600">System tools</h3>
    <nav aria-label="System tools" class="grid grid-cols-2 gap-2 sm:gap-3 xl:grid-cols-4">
        @foreach($sysTools as $tool)
        <a href="{{ $tool['route'] }}" class="sa-chip sa-tool" title="{{ $tool['desc'] }}">
            <i class="fas {{ $tool['icon'] }} {{ $tool['color'] }} sa-tool-icon" aria-hidden="true"></i>
            <span class="min-w-0">
                <span class="block text-sm font-semibold text-gray-900">{{ $tool['label'] }}</span>
                <span class="sa-tool-desc block text-xs font-normal text-gray-600">{{ $tool['desc'] }}</span>
            </span>
        </a>
        @endforeach
    </nav>
</section>
@endif

{{-- Di akhir, bukan di awal: elemen <style> di awal menjadi saudara pertama pembungkus space-y-6 dan menambah celah 24px di atas judul. --}}
<style>
    /* Fokus papan ketik yang terlihat dan target tautan yang cukup besar (kelas Tailwind focus-visible tidak ada di build statis). */
    .sa-link { display: inline-flex; align-items: center; padding: 6px 8px; margin: -6px -8px; border-radius: 6px; font-size: 12px; font-weight: 600; }
    .sa-link:hover { text-decoration: underline; }
    .sa-link:focus-visible, .sa-row:focus-visible, .sa-card:focus-visible, .sa-chip:focus-visible, .sa-btn:focus-visible { outline: 2px solid #dc2626; outline-offset: 2px; }
    a.sa-row:hover { background: #f9fafb; }
    .sa-chip { display: inline-flex; align-items: center; gap: 8px; padding: 8px 12px; border: 1px solid #e5e7eb; border-radius: 8px; background: #fff; font-size: 13px; font-weight: 600; color: #111827; }
    a.sa-chip:hover { background: #f9fafb; border-color: #d1d5db; }
    /* Tujuh sel pantauan: satu baris di layar lebar; di layar kecil sel ganjil terakhir memenuhi baris supaya tidak ada petak abu-abu kosong. */
    .sa-last { grid-column: 1 / -1; }
    @media (min-width: 1280px) { .sa-cells { grid-template-columns: repeat(7, minmax(0, 1fr)); } .sa-last { grid-column: auto; } }
    .sa-tool { align-items: flex-start; padding: 12px 14px; }
    /* Di HP kartu alat dua kolom tanpa deskripsi (deskripsi tetap jadi tooltip). */
    .sa-tool-desc { display: none; }
    @media (min-width: 640px) { .sa-tool-desc { display: block; } }
    .sa-tool-icon { width: 20px; margin-top: 2px; text-align: center; font-size: 15px; }
    /* Tabel tugas: di HP hanya Task dan Status; jadwal dan terakhir selesai pindah ke bawah nama (tabel Tailwind statis tidak punya sm:table-cell). */
    .sa-sm-cell { display: none; }
    @media (min-width: 640px) { .sa-sm-cell { display: table-cell; } }
    .sa-chip-sm { padding: 4px 10px; font-size: 12px; font-weight: 500; }
    .sa-dot { display: inline-block; width: 7px; height: 7px; border-radius: 9999px; }
    .sa-accent-bad { border-left: 4px solid #dc2626; }
    .sa-accent-warn { border-left: 4px solid #d97706; }
    .sa-accent-ok { border-left: 4px solid #059669; }
    /* Di HP strip status memakai satu baris penuh (chip tidak terjepit di sebelah jam); mulai layar sm bersisian. */
    .sa-strip-main { flex: 1 1 100%; }
    @media (min-width: 640px) { .sa-strip-main { flex: 1 1 0%; } }
</style>
