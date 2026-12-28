@extends('dashboard')
@section('title', 'Timesheet Recap')
@section('page-title', 'Timesheet Recap')
@section('page-subtitle', 'Recap of approved project timesheets and the rate matrix behind it')

@section('content')
@php
    $dark = ($preferences['theme'] ?? 'light') === 'dark';
    $presets = [
        'thousands' => ['label' => 'Thousands of Rupiah (default)', 'symbol' => 'Rp', 'multiplier' => 1000, 'decimals' => 0, 'hint' => 'Matrix numbers follow the Excel template, for example 15 shows as Rp 15.000.'],
        'full'      => ['label' => 'Full Rupiah', 'symbol' => 'Rp', 'multiplier' => 1, 'decimals' => 0, 'hint' => 'Type the full amount in the matrix, for example 15000 shows as Rp 15.000.'],
        'millions'  => ['label' => 'Millions of Rupiah', 'symbol' => 'Rp', 'multiplier' => 1000000, 'decimals' => 0, 'hint' => 'For large amounts, for example 1.5 shows as Rp 1.500.000.'],
    ];
    $activePreset = 'custom';
    foreach ($presets as $k => $p) {
        if ($p['symbol'] === $settings['currency_symbol'] && $p['multiplier'] === (int) $settings['multiplier'] && $p['decimals'] === (int) $settings['decimals']) {
            $activePreset = $k;
        }
    }
    $presetsJs = [];
    foreach ($presets as $k => $p) {
        $presetsJs[$k] = ['symbol' => $p['symbol'], 'multiplier' => $p['multiplier'], 'decimals' => $p['decimals'], 'hint' => $p['hint']];
    }
    $hasRatesJs = isset($versions) ? $versions->count() > 0 : true;
    $example15 = \App\Services\TimesheetRecapSettings::money(15.0, $settings);
@endphp
<style>
    .tr-card { background:#fff; border-radius:.75rem; box-shadow:0 1px 2px rgba(0,0,0,.06); padding:1.5rem; }
    .tr-head { display:flex; align-items:flex-start; justify-content:space-between; gap:1rem; flex-wrap:wrap; padding-bottom:1rem; margin-bottom:1rem; border-bottom:2px solid #f3f4f6; }
    .tr-head h2 { margin:0; font-size:1.5rem; font-weight:700; color:#111827; }
    .tr-head p { margin:.15rem 0 0; font-size:.875rem; color:#6b7280; }
    .tr-tabs { display:flex; gap:.25rem; border-bottom:1px solid #e5e7eb; margin-bottom:1.25rem; }
    .tr-tab { padding:.55rem 1rem; font-size:.875rem; font-weight:500; border-bottom:2px solid transparent; margin-bottom:-1px; color:#6b7280; text-decoration:none; }
    .tr-tab:hover { color:#111827; }
    .tr-tab.on { color:var(--primary-color); border-color:var(--primary-color); font-weight:600; }
    .tr-info { border:1px solid #bfdbfe; background:#eff6ff; color:#1e3a8a; border-radius:.6rem; padding:.7rem 1rem; font-size:.85rem; margin-bottom:1rem; }
    .tr-ok { border:1px solid #bbf7d0; background:#f0fdf4; color:#166534; border-radius:.6rem; padding:.7rem 1rem; font-size:.85rem; margin-bottom:1rem; }
    .tr-err { border:1px solid #fecaca; background:#fef2f2; color:#991b1b; border-radius:.6rem; padding:.7rem 1rem; font-size:.85rem; margin-bottom:1rem; }

    .tr-filters { display:grid; grid-template-columns:minmax(17rem,1.3fr) minmax(18rem,2fr) minmax(11rem,1fr) minmax(11rem,1fr) minmax(12rem,1.2fr) auto; gap:.75rem; align-items:end; margin-bottom:1rem; }
    @media (max-width: 1280px) { .tr-filters { grid-template-columns:repeat(3,minmax(0,1fr)); } }
    @media (max-width: 720px) { .tr-filters { grid-template-columns:minmax(0,1fr); } }
    .tr-field { display:flex; flex-direction:column; gap:.3rem; min-width:0; }
    .tr-field > label { font-size:.7rem; font-weight:700; letter-spacing:.04em; text-transform:uppercase; color:#6b7280; }
    .tr-input { height:2.5rem; width:100%; border:1px solid #d1d5db; border-radius:.5rem; padding:0 .75rem; font-size:.875rem; color:#111827; background:#fff; box-sizing:border-box; }
    .tr-input:focus { outline:none; border-color:transparent; box-shadow:0 0 0 2px #991b1b; }
    .tr-search { position:relative; }
    .tr-search svg { position:absolute; left:.7rem; top:50%; transform:translateY(-50%); width:1rem; height:1rem; color:#9ca3af; pointer-events:none; }
    .tr-search .tr-input { padding-left:2.1rem; }
    .tr-reset { height:2.5rem; display:none; align-items:center; padding:0 .25rem; font-size:.8rem; font-weight:600; color:#2563eb; background:none; border:0; cursor:pointer; white-space:nowrap; }
    .tr-reset.show { display:inline-flex; }
    .tr-reset:hover { text-decoration:underline; }

    .tr-bar { display:flex; align-items:center; gap:.75rem; flex-wrap:wrap; margin-bottom:.9rem; }
    .tr-bar .tr-spacer { flex:1; }
    .tr-btn { display:inline-flex; align-items:center; gap:.5rem; height:2.5rem; padding:0 1rem; border:1px solid #d1d5db; background:#fff; color:#374151; font-size:.875rem; font-weight:600; border-radius:.5rem; cursor:pointer; transition:background .15s; }
    .tr-btn:hover { background:#f9fafb; }
    .tr-btn[disabled] { opacity:.5; cursor:not-allowed; }
    .tr-btn-primary { border:0; color:#fff; background:linear-gradient(135deg, rgb(var(--primary-dark-rgb,153,27,27)), rgb(var(--primary-rgb,220,38,38))); }
    .tr-btn-primary:hover { background:linear-gradient(135deg, rgb(var(--primary-dark-rgb,153,27,27)), rgb(var(--primary-rgb,220,38,38))); opacity:.92; }
    .tr-menu-wrap { position:relative; }
    .tr-menu { display:none; position:absolute; right:0; top:calc(100% + .4rem); width:18rem; background:#fff; border:1px solid #e5e7eb; border-radius:.6rem; box-shadow:0 12px 28px rgba(0,0,0,.14); z-index:30; padding:.25rem 0; }
    .tr-menu.open { display:block; }
    .tr-menu button { display:block; width:100%; text-align:left; padding:.6rem 1rem; background:none; border:0; cursor:pointer; }
    .tr-menu button + button { border-top:1px solid #f3f4f6; }
    .tr-menu button:hover { background:#f9fafb; }
    .tr-menu b { display:block; font-size:.875rem; color:#1f2937; }
    .tr-menu small { display:block; font-size:.75rem; color:#6b7280; margin-top:.1rem; }
    .tr-approver { font-size:.8rem; color:#6b7280; }

    .tr-stats { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:.75rem; margin-bottom:.9rem; }
    @media (max-width: 720px) { .tr-stats { grid-template-columns:repeat(2,minmax(0,1fr)); } }
    .tr-stat { border:1px solid #e5e7eb; border-radius:.6rem; padding:.6rem .9rem; background:#fff; }
    .tr-stat span { display:block; font-size:.7rem; font-weight:700; letter-spacing:.04em; text-transform:uppercase; color:#6b7280; }
    .tr-stat strong { display:block; font-size:1.15rem; color:#111827; margin-top:.1rem; }
    .tr-stat.tr-warn { border-color:#fde68a; background:#fffbeb; }
    .tr-stat.tr-warn strong { color:#92400e; }
    .tr-stat.tr-total strong { color:#166534; }

    .tr-table-wrap { overflow-x:auto; border:1px solid #e5e7eb; border-radius:.6rem; }
    .tr-table { width:100%; border-collapse:collapse; font-size:.875rem; }
    .tr-table th { background:#f9fafb; text-align:left; padding:.6rem .75rem; font-weight:600; color:#374151; white-space:nowrap; border-bottom:1px solid #e5e7eb; }
    .tr-table td { padding:.55rem .75rem; border-top:1px solid #f3f4f6; vertical-align:top; color:#111827; }
    .tr-table tbody tr:hover td { background:#fafafa; }
    .tr-table tfoot td { background:#f9fafb; font-weight:700; border-top:2px solid #e5e7eb; }
    .tr-r { text-align:right !important; }
    .tr-num { font-variant-numeric:tabular-nums; white-space:nowrap; }
    .tr-muted { color:#9ca3af; }
    .tr-sub { display:block; font-size:.75rem; color:#6b7280; }
    .tr-empty { text-align:center; padding:2rem; color:#6b7280; }
    .tr-badge { display:inline-block; font-size:.7rem; font-weight:600; border-radius:.35rem; padding:.1rem .45rem; margin-left:.35rem; vertical-align:middle; }
    .tr-red { background:#fee2e2; color:#991b1b; }
    .tr-amber { background:#fef3c7; color:#92400e; }
    .tr-blue { background:#dbeafe; color:#1e40af; }
    .tr-green { background:#dcfce7; color:#166534; }
    .tr-gray { background:#f3f4f6; color:#4b5563; }
    .tr-note { margin:.6rem 0 0; font-size:.75rem; color:#6b7280; }
    #recapResults { transition:opacity .15s; }
    #recapResults.tr-loading { opacity:.45; pointer-events:none; }

    .tr-rate-layout { display:grid; grid-template-columns:16rem minmax(0,1fr); gap:1.5rem; align-items:start; }
    @media (max-width: 1024px) { .tr-rate-layout { grid-template-columns:minmax(0,1fr); } }
    .tr-ver-title { margin:0 0 .5rem; font-size:.7rem; font-weight:700; letter-spacing:.04em; text-transform:uppercase; color:#6b7280; }
    .tr-ver { display:block; border:1px solid #e5e7eb; border-radius:.6rem; padding:.6rem .8rem; margin-bottom:.5rem; text-decoration:none; background:#fff; }
    .tr-ver:hover { background:#f9fafb; }
    .tr-ver.on { border-color:var(--primary-color); box-shadow:0 0 0 1px var(--primary-color); }
    .tr-ver b { font-size:.875rem; color:#111827; }
    .tr-ver small { display:block; font-size:.75rem; color:#6b7280; margin-top:.15rem; }
    .tr-unit { display:flex; align-items:center; justify-content:space-between; gap:1rem; flex-wrap:wrap; border:1px solid #e5e7eb; background:#f9fafb; border-radius:.6rem; padding:.6rem .9rem; margin-bottom:.9rem; font-size:.85rem; color:#374151; }
    .tr-legend { display:flex; gap:1rem; flex-wrap:wrap; font-size:.75rem; color:#6b7280; margin-bottom:.6rem; }
    .tr-legend i { display:inline-block; width:.7rem; height:.7rem; border-radius:.15rem; margin-right:.3rem; vertical-align:-.05rem; border:1px solid #d1d5db; }
    .tr-matrix th, .tr-matrix td { white-space:nowrap; }
    .tr-matrix th:first-child, .tr-matrix td:first-child { position:sticky; left:0; background:#fff; z-index:1; box-shadow:1px 0 0 #e5e7eb; }
    .tr-matrix th:first-child { background:#f9fafb; z-index:2; }
    .tr-matrix tbody tr:hover td:first-child { background:#fafafa; }
    .tr-matrix td.tr-cell { padding:.3rem .5rem; text-align:right; }
    .tr-cellin { width:5.5rem; height:2.1rem; padding:0 .55rem; text-align:right; font-size:.875rem; border:1px solid #d1d5db; border-radius:.4rem; background:#fff; color:#111827; font-variant-numeric:tabular-nums; -moz-appearance:textfield; }
    .tr-cellin::-webkit-outer-spin-button, .tr-cellin::-webkit-inner-spin-button { -webkit-appearance:none; margin:0; }
    .tr-cellin:focus { outline:none; border-color:transparent; box-shadow:0 0 0 2px #991b1b; }
    .tr-cellin.changed { background:#fffbeb; border-color:#f59e0b; }
    .tr-cellin.empty { background:#fafafa; }
    .tr-savebar { position:sticky; bottom:0; margin-top:1rem; display:flex; flex-wrap:wrap; align-items:flex-end; gap:.75rem; background:#fff; border:1px solid #e5e7eb; border-radius:.6rem; padding:.8rem 1rem; box-shadow:0 -4px 14px rgba(0,0,0,.05); z-index:5; }
    .tr-savebar .tr-field { flex:none; }
    .tr-savebar .tr-grow { flex:1; min-width:12rem; }
    .tr-dirty { font-size:.8rem; color:#6b7280; align-self:center; margin-left:auto; }
    .tr-dirty.on { color:#92400e; font-weight:600; }

    .tr-modal { display:none; position:fixed; inset:0; z-index:9500; align-items:center; justify-content:center; padding:16px; background:rgba(17,24,39,.55); backdrop-filter:blur(3px); }
    .tr-modal.open { display:flex; }
    .tr-modal-card { background:#fff; width:100%; max-width:560px; max-height:calc(100vh - 32px); display:flex; flex-direction:column; border-radius:16px; box-shadow:0 25px 60px -12px rgba(0,0,0,.35); overflow:hidden; }
    .tr-modal-head { display:flex; align-items:flex-start; gap:12px; padding:18px 22px; border-bottom:1px solid #eef0f3; }
    .tr-modal-icon { flex:none; width:40px; height:40px; border-radius:10px; background:#e8f5ec; color:#1e7e46; display:flex; align-items:center; justify-content:center; }
    .tr-modal-head h3 { margin:0; font-size:15px; font-weight:700; color:#111827; }
    .tr-modal-head p { margin:2px 0 0; font-size:12px; color:#6b7280; }
    .tr-modal-x { margin-left:auto; border:0; background:transparent; color:#9ca3af; cursor:pointer; width:30px; height:30px; border-radius:8px; font-size:20px; line-height:1; }
    .tr-modal-x:hover { background:#f3f4f6; color:#374151; }
    .tr-modal-body { padding:18px 22px; overflow-y:auto; display:flex; flex-direction:column; gap:16px; }
    .tr-modal-foot { display:flex; justify-content:flex-end; gap:8px; padding:14px 22px; border-top:1px solid #eef0f3; }
    .tr-sec { border:1px solid #eef0f3; border-radius:12px; padding:14px; background:#f9fafb; display:flex; flex-direction:column; gap:12px; }
    .tr-sec h4 { margin:0; font-size:13px; font-weight:700; color:#111827; }
    .tr-preview { font-size:.85rem; font-weight:600; color:#166534; background:#f0fdf4; border:1px solid #bbf7d0; border-radius:.5rem; padding:.45rem .7rem; }
    .tr-warnbox { font-size:.78rem; color:#92400e; background:#fffbeb; border:1px solid #fde68a; border-radius:.5rem; padding:.5rem .7rem; line-height:1.45; display:none; }
    .tr-warnbox.show { display:block; }
    .tr-help { font-size:.75rem; color:#6b7280; line-height:1.45; margin:0; }
    .tr-grid3 { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:.6rem; }
    .tr-adv { font-size:.78rem; font-weight:600; color:#2563eb; background:none; border:0; padding:0; cursor:pointer; text-align:left; }
    .tr-adv:hover { text-decoration:underline; }

    @if($dark)
    .tr-card, .tr-stat, .tr-input, .tr-cellin, .tr-ver, .tr-savebar, .tr-menu, .tr-btn, .tr-matrix td:first-child, .tr-modal-card { background:#1f2937 !important; color:#e5e7eb !important; border-color:#374151 !important; }
    .tr-head, .tr-tabs { border-color:#374151 !important; }
    .tr-head h2, .tr-stat strong, .tr-ver b, .tr-menu b, .tr-table td, .tr-modal-head h3, .tr-sec h4 { color:#f3f4f6 !important; }
    .tr-table th, .tr-unit, .tr-sec, .tr-matrix th:first-child { background:#111827 !important; color:#d1d5db !important; border-color:#374151 !important; }
    .tr-table td { border-color:#374151 !important; }
    .tr-table tfoot td { background:#111827 !important; }
    .tr-table tbody tr:hover td, .tr-menu button:hover, .tr-btn:hover, .tr-ver:hover { background:#374151 !important; }
    .tr-table-wrap { border-color:#374151 !important; }
    .tr-cellin.changed { background:#422006 !important; border-color:#f59e0b !important; }
    @endif
</style>

<div class="tr-card">

    <div class="tr-head">
        <div>
            <h2>Timesheet Recap</h2>
            <p>Recap of approved project timesheets and the rate matrix behind it</p>
        </div>
        @if($canSettings)
            <button type="button" class="tr-btn" onclick="trModal('trSettings', true)">
                <i class="fas fa-cog" style="color:#6b7280"></i> Settings
            </button>
        @endif
    </div>

    <div class="tr-tabs" role="tablist">
        <a href="{{ route('reporting.timesheet-recap', ['tab' => 'recap']) }}" role="tab" aria-selected="{{ $tab === 'recap' ? 'true' : 'false' }}" class="tr-tab {{ $tab === 'recap' ? 'on' : '' }}">Recap</a>
        @if($canRates)
            <a href="{{ route('reporting.timesheet-recap', ['tab' => 'rates']) }}" role="tab" aria-selected="{{ $tab === 'rates' ? 'true' : 'false' }}" class="tr-tab {{ $tab === 'rates' ? 'on' : '' }}">Master Rate</a>
        @endif
    </div>

    @if(session('rate_status'))<div class="tr-ok">{{ session('rate_status') }}</div>@endif
    @if(session('rate_error') || $errors->any())<div class="tr-err">{{ session('rate_error') ?? $errors->first() }}</div>@endif

    @if($tab === 'recap')
        <div class="tr-info">This menu only shows project timesheets that are already <strong>Approved</strong>. A person who is missing here has a timesheet that is not approved yet.</div>

        <form id="recapFilters" method="GET" action="{{ route('reporting.timesheet-recap') }}" class="tr-filters" onsubmit="return false">
            <input type="hidden" name="tab" value="recap">
            <div class="tr-field">
                <label for="fPeriod">Period</label>
                <select id="fPeriod" name="period">
                    @foreach($periods as $p)
                        @php $pv = sprintf('%04d-%02d', $p['year'], $p['month']); @endphp
                        <option value="{{ $pv }}" @selected($pv === $period)>{{ $p['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="tr-field">
                <label for="fProject">Project</label>
                <select id="fProject" name="project_id" data-searchable="true">
                    <option value="">All projects</option>
                    @foreach($projects as $pr)
                        <option value="{{ $pr->id }}" @selected((int) $filters['project_id'] === (int) $pr->id)>{{ $pr->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="tr-field">
                <label for="fGrade">Grade</label>
                <select id="fGrade" name="grade_id">
                    <option value="">All grades</option>
                    <option value="none" @selected($filters['grade_id'] === 'none')>Not set</option>
                    @foreach($gradeList as $g)
                        <option value="{{ $g->id }}" @selected($filters['grade_id'] === (string) $g->id)>{{ $g->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="tr-field">
                <label for="fType">Type</label>
                <select id="fType" name="type">
                    <option value="">All types</option>
                    <option value="none" @selected($filters['type'] === 'none')>Not chosen</option>
                    @foreach($typeList as $t)
                        <option value="{{ $t->id }}" @selected($filters['type'] === (string) $t->id)>{{ $t->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="tr-field">
                <label for="fQ">Search name</label>
                <div class="tr-search">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                    <input id="fQ" type="search" name="q" value="{{ $filters['q'] }}" class="tr-input" placeholder="Name or ECI" autocomplete="off">
                </div>
            </div>
            <button type="button" id="recapReset" class="tr-reset" onclick="trResetFilters()">Clear filters</button>
        </form>

        <div class="tr-bar">
            <span class="tr-approver">Approved by: <strong>{{ $approverName ?: 'not set' }}</strong>, {{ $settings['approved_by_title'] }}</span>
            <span class="tr-spacer"></span>
            @if($canExport)
            <div class="tr-menu-wrap" id="recapExportWrap">
                <button type="button" class="tr-btn" id="recapExportBtn" onclick="document.getElementById('recapExportMenu').classList.toggle('open')">
                    <i class="fas fa-file-excel" style="color:#16a34a"></i>
                    Export
                    <i class="fas fa-chevron-down" style="font-size:10px;color:#9ca3af"></i>
                </button>
                <div class="tr-menu" id="recapExportMenu">
                    <button type="button" onclick="trExport('xlsx')"><b>Excel (.xlsx)</b><small>Spreadsheet of the rows below</small></button>
                    <button type="button" onclick="trExport('pdf')"><b>PDF (A4)</b><small>Report with the Approved by signature</small></button>
                    <button type="button" onclick="trExport('preview')"><b>Preview</b><small>Open the report in a new tab</small></button>
                    <button type="button" onclick="trExport('print')"><b>Print</b><small>Open the report and print it</small></button>
                </div>
            </div>
            @endif
        </div>

        <div id="recapResults" aria-live="polite">
            @include('reporting.partials.timesheet-recap-results')
        </div>
    @endif

    @if($tab === 'rates')
        @php
            $fmt = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
            $latestEditable = $isLatest;
            $unitText = match ((int) $settings['multiplier']) {
                1 => 'full ' . $settings['currency_symbol'],
                1000 => 'thousands of ' . $settings['currency_symbol'],
                1000000 => 'millions of ' . $settings['currency_symbol'],
                default => 'units of ' . number_format((int) $settings['multiplier'], 0, ',', '.') . ' ' . $settings['currency_symbol'],
            };
        @endphp
        <div class="tr-rate-layout">
            <aside>
                <h3 class="tr-ver-title">Versions</h3>
                @foreach($versions as $v)
                    @php
                        $state = $v->id === $currentVersionId ? ['In effect', 'tr-green'] : ($v->effective_from->isFuture() ? ['Scheduled', 'tr-blue'] : ['Previous', 'tr-gray']);
                    @endphp
                    <a href="{{ route('reporting.timesheet-recap', ['tab' => 'rates', 'version' => $v->id]) }}" class="tr-ver {{ $selected && $selected->id === $v->id ? 'on' : '' }}">
                        <b>Effective {{ $v->effective_from->format('d M Y') }}</b><span class="tr-badge {{ $state[1] }}">{{ $state[0] }}</span>
                        @if($v->note)<small>{{ $v->note }}</small>@endif
                    </a>
                @endforeach
                <p class="tr-help">Saving changes always creates a new version. Older versions are kept, and each timesheet uses the version in effect on its date.</p>
            </aside>

            <section style="min-width:0">
                <div class="tr-unit">
                    <span>Amounts are in <strong>{{ $unitText }}</strong>. Example: <strong>15</strong> shows as <strong>{{ $example15 }}</strong> in the recap.</span>
                    @if($canSettings)<button type="button" class="tr-adv" onclick="trModal('trSettings', true)">Change unit</button>@endif
                </div>

                @if($latestEditable)
                    <div class="tr-legend">
                        <span><i style="background:#fff"></i>Rate</span>
                        <span><i style="background:#fafafa"></i>Empty: no rate yet, the recap flags it</span>
                        <span><i style="background:#fffbeb;border-color:#f59e0b"></i>Changed, not saved yet</span>
                        <span><strong>0</strong> means not entitled</span>
                    </div>
                @else
                    <div class="tr-info">You are viewing an older version. It is read only. <a href="{{ route('reporting.timesheet-recap', ['tab' => 'rates']) }}" style="font-weight:600;text-decoration:underline">Open the latest version</a> to make changes.</div>
                @endif

                <form method="POST" action="{{ route('reporting.timesheet-recap.rates.save') }}" id="rateForm">
                    @csrf
                    <div class="tr-table-wrap">
                        <table class="tr-table tr-matrix">
                            <thead>
                                <tr>
                                    <th>Incentive Type</th>
                                    <th>Unit</th>
                                    @foreach($grades as $g)<th class="tr-r">{{ $g->name }}</th>@endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($types as $t)
                                <tr>
                                    <td>
                                        {{ $t->name }}
                                        @unless($t->is_selectable)<span class="tr-sub">Not selectable in the recap yet</span>@endunless
                                    </td>
                                    <td class="tr-muted">per {{ $t->unit === 'hour' ? 'hour' : 'day' }}</td>
                                    @foreach($grades as $g)
                                        @php
                                            $val = $matrix[$t->id][$g->id] ?? null;
                                            $orig = $fmt($val);
                                        @endphp
                                        <td class="tr-cell tr-r tr-num">
                                            @if($latestEditable)
                                                <input type="number" min="0" max="99999999.99" step="0.01" inputmode="decimal"
                                                       name="cells[{{ $t->id }}][{{ $g->id }}]" data-orig="{{ $orig }}"
                                                       value="{{ old('cells.' . $t->id . '.' . $g->id, $orig) }}"
                                                       aria-label="{{ $t->name }}, {{ $g->name }}"
                                                       class="tr-cellin {{ $orig === '' ? 'empty' : '' }}">
                                            @else
                                                {{ $orig }}
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if($latestEditable)
                    <div class="tr-savebar">
                        <div class="tr-field">
                            <label for="rEff">Effective from</label>
                            <input id="rEff" class="tr-input" type="date" name="effective_from" required value="{{ old('effective_from', now()->toDateString()) }}" style="width:11rem">
                        </div>
                        <div class="tr-field tr-grow">
                            <label for="rNote">Note (optional)</label>
                            <input id="rNote" class="tr-input" type="text" name="note" maxlength="255" value="{{ old('note') }}" placeholder="For example: annual adjustment">
                        </div>
                        <button type="submit" id="rateSave" class="tr-btn tr-btn-primary" disabled>Save as new version</button>
                        <span class="tr-dirty" id="rateDirty">No changes yet</span>
                    </div>
                    @endif
                </form>
            </section>
        </div>
    @endif
</div>

@if($canSettings)
<div id="trSettings" class="tr-modal" onclick="if(event.target===this)trModal('trSettings', false)" role="dialog" aria-modal="true" aria-labelledby="trSettingsTitle">
    <form method="POST" action="{{ route('reporting.timesheet-recap.settings.save') }}" class="tr-modal-card" id="trSettingsForm">
        @csrf
        <input type="hidden" name="back_tab" value="{{ $tab }}">
        @if($tab === 'recap')
            @foreach(['period' => $period, 'project_id' => $filters['project_id'] ?: null, 'grade_id' => $filters['grade_id'] ?: null, 'type' => $filters['type'] ?: null, 'q' => $filters['q'] ?: null] as $k => $val)
                @if($val !== null)<input type="hidden" name="{{ $k }}" value="{{ $val }}">@endif
            @endforeach
        @endif
        <div class="tr-modal-head">
            <div class="tr-modal-icon" aria-hidden="true"><i class="fas fa-cog"></i></div>
            <div>
                <h3 id="trSettingsTitle">Timesheet Recap Settings</h3>
                <p>How rates are shown, and who signs the report.</p>
            </div>
            <button type="button" class="tr-modal-x" onclick="trModal('trSettings', false)" aria-label="Close">&times;</button>
        </div>
        <div class="tr-modal-body">
            <div class="tr-sec">
                <h4>Rate display</h4>
                <div class="tr-field">
                    <label for="sPreset">Unit of the numbers in Master Rate</label>
                    <select id="sPreset">
                        @foreach($presets as $k => $p)
                            <option value="{{ $k }}" @selected($activePreset === $k)>{{ $p['label'] }}</option>
                        @endforeach
                        <option value="custom" @selected($activePreset === 'custom')>Custom</option>
                    </select>
                </div>
                <p class="tr-help" id="sPresetHint"></p>
                <div class="tr-preview" id="sPreview"></div>
                <button type="button" class="tr-adv" id="sAdvBtn" onclick="trToggleAdv()">Show custom fields</button>
                <div class="tr-grid3" id="sAdv" style="display:none">
                    <div class="tr-field"><label for="sSym">Symbol</label><input id="sSym" class="tr-input" type="text" name="currency_symbol" maxlength="10" value="{{ $settings['currency_symbol'] }}"></div>
                    <div class="tr-field"><label for="sMul">Multiplier</label><input id="sMul" class="tr-input" type="number" name="multiplier" min="1" max="1000000" required value="{{ $settings['multiplier'] }}"></div>
                    <div class="tr-field"><label for="sDec">Decimals</label><input id="sDec" class="tr-input" type="number" name="decimals" min="0" max="2" required value="{{ $settings['decimals'] }}"></div>
                </div>
                <div class="tr-warnbox" id="sWarn"><strong>Heads up:</strong> this only changes how the saved numbers are read, not the numbers themselves. With the new unit, 15 in the matrix would show as <span id="sWarnEx"></span> instead of {{ $example15 }}, and every total changes by the same factor. Change it before rates are in use, or re-enter the matrix as a new version.</div>
            </div>

            <div class="tr-sec">
                <h4>Report signature</h4>
                <div class="tr-field">
                    <label for="sAppr">Approved by</label>
                    <select id="sAppr" name="approved_by_employee_id" data-searchable="true">
                        <option value="">Not set</option>
                        @foreach($employees as $e)
                            <option value="{{ $e['id'] }}" @selected((int) $settings['approved_by_employee_id'] === (int) $e['id'])>{{ $e['name'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="tr-field">
                    <label for="sTitle">Job title</label>
                    <input id="sTitle" class="tr-input" type="text" name="approved_by_title" maxlength="60" value="{{ $settings['approved_by_title'] }}">
                </div>
                <p class="tr-help">The signature image comes from the employee master data. One signature is used on the report.</p>
            </div>
        </div>
        <div class="tr-modal-foot">
            <button type="button" class="tr-btn" onclick="trModal('trSettings', false)">Cancel</button>
            <button type="submit" class="tr-btn tr-btn-primary">Save settings</button>
        </div>
    </form>
</div>
@endif

<script>
(function () {
    var BASE = @json(route('reporting.timesheet-recap'));

    window.trModal = function (id, open) {
        var el = document.getElementById(id);
        if (el) el.classList.toggle('open', !!open);
    };
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('.tr-modal.open').forEach(function (m) { m.classList.remove('open'); });
            var menu = document.getElementById('recapExportMenu'); if (menu) menu.classList.remove('open');
        }
    });
    document.addEventListener('click', function (e) {
        var wrap = document.getElementById('recapExportWrap');
        if (wrap && !wrap.contains(e.target)) document.getElementById('recapExportMenu').classList.remove('open');
    });
    function toast(msg, type) { if (typeof showToast === 'function') showToast(msg, type || 'error'); else alert(msg); }

    var form = document.getElementById('recapFilters');
    if (form) {
        var box = document.getElementById('recapResults');
        var ctrl = null, timer = null, suspend = false, seq = 0;
        var reset = document.getElementById('recapReset');

        function query() {
            var p = new URLSearchParams();
            new FormData(form).forEach(function (v, k) { if (String(v) !== '') p.append(k, v); });
            return p;
        }
        function refreshReset() {
            var active = ['project_id', 'grade_id', 'type', 'q'].some(function (n) { var f = form.elements[n]; return f && f.value !== ''; });
            reset.classList.toggle('show', active);
        }
        function load() {
            clearTimeout(timer);
            if (ctrl) ctrl.abort();
            ctrl = new AbortController();
            var mine = ++seq, q = query();
            box.classList.add('tr-loading');
            fetch(BASE + '?' + q.toString(), {headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html'}, credentials: 'same-origin', signal: ctrl.signal})
                .then(function (r) { if (!r.ok) throw new Error('http'); return r.text(); })
                .then(function (html) {
                    if (mine !== seq) return;
                    box.innerHTML = html;
                    if (window.enhanceSelects) window.enhanceSelects(box);
                    history.replaceState(null, '', BASE + '?' + q.toString());
                    refreshReset();
                })
                .catch(function (e) { if (e && e.name === 'AbortError') return; toast('Could not refresh the recap. Please try again.'); })
                .finally(function () { if (mine === seq) box.classList.remove('tr-loading'); });
        }
        form.querySelectorAll('select').forEach(function (s) { s.addEventListener('change', function () { if (!suspend) load(); }); });
        var qi = document.getElementById('fQ');
        qi.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(load, 350); refreshReset(); });
        qi.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); load(); } });
        window.trResetFilters = function () {
            suspend = true;
            ['project_id', 'grade_id', 'type'].forEach(function (n) {
                var f = form.elements[n]; f.value = ''; f.dispatchEvent(new Event('change', {bubbles: true}));
            });
            qi.value = '';
            suspend = false;
            load();
        };
        refreshReset();

        var token = document.querySelector('meta[name="csrf-token"]');
        box.addEventListener('change', function (e) {
            var el = e.target;
            if (!el.classList || !el.classList.contains('recap-type')) return;
            el.disabled = true;
            fetch(@json(route('reporting.timesheet-recap.type')), {
                method: 'POST',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token ? token.content : @json(csrf_token())},
                body: JSON.stringify({period: form.elements.period.value, employee_id: el.dataset.employee, project_id: el.dataset.project, presence: el.dataset.presence, type_id: el.value === '' ? null : el.value})
            }).then(function (r) { return r.json().then(function (j) { return {ok: r.ok, j: j}; }); })
              .then(function (x) {
                  if (!x.ok || !x.j.success) { toast((x.j && x.j.message) || 'Could not save the type.'); el.disabled = false; return; }
                  load();
              })
              .catch(function () { toast('Could not save the type.'); el.disabled = false; });
        });

        window.trExport = function (action) {
            document.getElementById('recapExportMenu').classList.remove('open');
            var titles = {xlsx: 'Export Timesheet Recap (Excel)', pdf: 'Export Timesheet Recap (PDF)', preview: 'Preview Timesheet Recap', print: 'Print Timesheet Recap'};
            ExportPicker.open({
                type: 'timesheet_recap',
                title: titles[action],
                onConfirm: function (cols) {
                    var p = query(); p.delete('tab');
                    ExportPicker.appendTo(p, cols);
                    var url = @json(route('reporting.timesheet-recap.export'));
                    if (action === 'xlsx' || action === 'pdf') {
                        p.set('format', action);
                        window.location.href = url + '?' + p.toString();
                        return;
                    }
                    p.set('format', 'preview');
                    if (action === 'print') p.set('autoprint', '1');
                    window.open(url + '?' + p.toString(), '_blank');
                },
            });
        };
    }

    var rf = document.getElementById('rateForm');
    if (rf) {
        var inputs = rf.querySelectorAll('.tr-cellin'), save = document.getElementById('rateSave'), dirty = document.getElementById('rateDirty');
        function norm(v) { v = String(v).trim().replace(',', '.'); if (v === '') return ''; var n = parseFloat(v); return isNaN(n) ? v : String(n); }
        function refresh() {
            var n = 0;
            inputs.forEach(function (i) {
                var ch = norm(i.value) !== norm(i.dataset.orig);
                i.classList.toggle('changed', ch);
                i.classList.toggle('empty', !ch && i.value === '');
                if (ch) n++;
            });
            if (save) save.disabled = n === 0;
            if (dirty) { dirty.textContent = n === 0 ? 'No changes yet' : n + (n === 1 ? ' cell changed' : ' cells changed') + ', not saved yet'; dirty.classList.toggle('on', n > 0); }
        }
        inputs.forEach(function (i) { i.addEventListener('input', refresh); i.addEventListener('focus', function () { i.select(); }); });
        refresh();
        rf.addEventListener('submit', function (e) { if (save && save.disabled) { e.preventDefault(); return; } rf.dataset.sent = '1'; });
        window.addEventListener('beforeunload', function (e) { if (save && !save.disabled && !rf.dataset.sent) { e.preventDefault(); e.returnValue = ''; } });
    }

    var preset = document.getElementById('sPreset');
    if (preset) {
        var P = @json($presetsJs);
        var sym = document.getElementById('sSym'), mul = document.getElementById('sMul'), dec = document.getElementById('sDec');
        var initial = {symbol: sym.value, multiplier: parseInt(mul.value, 10), decimals: parseInt(dec.value, 10)};
        var hasRates = @json($hasRatesJs);
        function fmtMoney(amount, s, m, d) {
            var n = new Intl.NumberFormat('id-ID', {minimumFractionDigits: d, maximumFractionDigits: d}).format(amount * m);
            return (s + ' ' + n).trim();
        }
        function paint() {
            var m = parseInt(mul.value, 10) || 1, d = Math.max(0, Math.min(2, parseInt(dec.value, 10) || 0));
            document.getElementById('sPreview').textContent = 'Preview: 15 in the matrix shows as ' + fmtMoney(15, sym.value, m, d);
            document.getElementById('sPresetHint').textContent = P[preset.value] ? P[preset.value].hint : 'Set your own symbol, multiplier and decimals.';
            var changed = sym.value !== initial.symbol || m !== initial.multiplier || d !== initial.decimals;
            document.getElementById('sWarn').classList.toggle('show', changed && hasRates);
            document.getElementById('sWarnEx').textContent = fmtMoney(15, sym.value, m, d);
        }
        window.trToggleAdv = function (forceOpen) {
            var adv = document.getElementById('sAdv'), open = forceOpen === true ? true : adv.style.display === 'none';
            adv.style.display = open ? 'grid' : 'none';
            document.getElementById('sAdvBtn').textContent = open ? 'Hide custom fields' : 'Show custom fields';
        };
        preset.addEventListener('change', function () {
            var p = P[preset.value];
            if (p) { sym.value = p.symbol; mul.value = p.multiplier; dec.value = p.decimals; }
            else { window.trToggleAdv(true); }
            paint();
        });
        [sym, mul, dec].forEach(function (el) {
            el.addEventListener('input', function () {
                var m = parseInt(mul.value, 10), d = parseInt(dec.value, 10), match = 'custom';
                Object.keys(P).forEach(function (k) { if (P[k].symbol === sym.value && P[k].multiplier === m && P[k].decimals === d) match = k; });
                preset.value = match;
                paint();
            });
        });
        if (preset.value === 'custom') window.trToggleAdv(true);
        paint();
    }
})();
</script>
@endsection
