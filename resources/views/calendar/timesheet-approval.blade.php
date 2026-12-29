@extends('dashboard')

@section('title', 'Timesheet Approval')
@section('page-title', 'Timesheet Approval')

@section('content')
<style>
    /* Dropdown yang diperindah memakai lebar pembungkusnya, jadi lebar diatur di sini agar nama project panjang terbaca. */
    #tpaFilters .tpaW-project .se-wrap { width: 17rem; }
    #tpaFilters .tpaW-period .se-wrap, #tpaFilters .tpaW-result .se-wrap { width: 9.5rem; }
    #tpaFilters .se-btn { height: 2.25rem; width: 100%; }
</style>
<div id="tpa" class="w-full space-y-4">
    <div class="bg-white rounded-xl border border-gray-200 p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-2xl font-bold text-gray-900">Timesheet Approval</h2>
                <p class="text-sm text-gray-500 mt-1 max-w-2xl">Project timesheets are approved per package: one employee, one project, one period. You only see packages assigned to you: waiting ones under Waiting for me, finished ones under History.</p>
            </div>
            <span id="tpaBadge" class="inline-flex items-center gap-1.5 text-sm font-medium rounded-full px-3 py-1 {{ $waiting ? 'bg-amber-100 text-amber-800' : 'bg-green-100 text-green-800' }}">{{ $waiting ? $waiting . ' waiting for you' : 'Nothing waiting' }}</span>
        </div>
        <div class="flex gap-6 mt-5 border-b border-gray-200">
            <a href="{{ route('calendar.timesheet-approval.index') }}" class="pb-2 text-sm font-medium" style="border-bottom:2px solid {{ $tab === 'queue' ? 'var(--primary-color)' : 'transparent' }};color:{{ $tab === 'queue' ? 'var(--primary-color)' : '#6b7280' }}">Waiting for me</a>
            <a href="{{ route('calendar.timesheet-approval.index', ['tab' => 'history']) }}" class="pb-2 text-sm font-medium" style="border-bottom:2px solid {{ $tab === 'history' ? 'var(--primary-color)' : 'transparent' }};color:{{ $tab === 'history' ? 'var(--primary-color)' : '#6b7280' }}">History</a>
        </div>
    </div>

    <div id="tpaMsg" class="hidden rounded-lg px-4 py-3 text-sm"></div>

    <div class="bg-white rounded-xl border border-gray-200 p-4">
        <form id="tpaFilters" class="flex flex-wrap items-end gap-3 mb-4" onsubmit="return false">
            <label class="flex flex-col text-xs font-medium text-gray-500 gap-1">Search
                <input type="search" name="q" value="{{ $f['q'] }}" placeholder="Employee, ECI, project or IO number" autocomplete="off" class="h-9 px-3 text-sm border border-gray-300 rounded-lg w-72">
            </label>
            <label class="tpaW-project flex flex-col text-xs font-medium text-gray-500 gap-1">Project
                <select name="project" class="h-9 px-2 text-sm border border-gray-300 rounded-lg w-64" data-searchable="true">
                    <option value="">All projects</option>
                    @foreach($options['projects'] as $p)<option value="{{ $p['id'] }}" @selected($f['project'] === $p['id'])>{{ $p['name'] }}</option>@endforeach
                </select>
            </label>
            <label class="tpaW-period flex flex-col text-xs font-medium text-gray-500 gap-1">Period
                <select name="period" class="h-9 px-2 text-sm border border-gray-300 rounded-lg w-40">
                    <option value="">All periods</option>
                    @foreach($options['periods'] as $pe)<option value="{{ $pe }}" @selected($f['period'] === $pe)>{{ $pe }}</option>@endforeach
                </select>
            </label>
            @if($tab === 'history')
            <label class="tpaW-result flex flex-col text-xs font-medium text-gray-500 gap-1">Result
                <select name="result" class="h-9 px-2 text-sm border border-gray-300 rounded-lg w-40">
                    <option value="">All results</option>
                    @foreach(['approved' => 'Approved', 'rejected' => 'Rejected', 'pending' => 'Still in progress', 'cancelled' => 'Cancelled'] as $k => $v)<option value="{{ $k }}" @selected($f['result'] === $k)>{{ $v }}</option>@endforeach
                </select>
            </label>
            @endif
            <button type="button" id="tpaClear" class="h-9 px-3 text-sm text-blue-700 hover:underline">Clear filters</button>
            @if($tab === 'queue')
            <button type="button" id="tpaBulk" class="h-9 px-4 text-sm font-medium text-white rounded-lg ml-auto" style="background:var(--primary-color);opacity:.5" disabled>Approve selected</button>
            @endif
        </form>
        <div id="tpaList">@include('calendar.partials.approval-list')</div>
    </div>
</div>

{{-- Details --}}
<div id="tpaDetail" class="hidden fixed inset-0 z-50 flex items-start justify-center p-6 overflow-auto" style="background:rgba(0,0,0,.4)">
    <div class="bg-white rounded-xl shadow-xl w-full p-5" style="max-width:56rem">
        <div class="flex items-start justify-between mb-3">
            <h3 class="text-lg font-semibold text-gray-900" id="tpaDetailTitle">Details</h3>
            <button type="button" class="tpaClose text-gray-500 hover:text-gray-800" aria-label="Close"><i class="fas fa-times"></i></button>
        </div>
        <div class="overflow-x-auto border border-gray-200 rounded-lg" style="max-height:60vh;overflow-y:auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50"><tr>
                    <th class="px-3 py-2 text-left">Date</th><th class="px-3 py-2 text-left">Time</th><th class="px-3 py-2 text-right">Hours</th>
                    <th class="px-3 py-2 text-left">Presence</th><th class="px-3 py-2 text-left">Location</th><th class="px-3 py-2 text-left">Activity</th><th class="px-3 py-2 text-left">Status</th>
                </tr></thead>
                <tbody id="tpaDetailBody" class="divide-y divide-gray-100"></tbody>
            </table>
        </div>
    </div>
</div>

{{-- Reject --}}
<div id="tpaRejectBox" class="hidden fixed inset-0 z-50 flex items-start justify-center p-6 overflow-auto" style="background:rgba(0,0,0,.4)">
    <div class="bg-white rounded-xl shadow-xl w-full p-5" style="max-width:32rem">
        <h3 class="text-lg font-semibold text-gray-900 mb-1">Reject this package</h3>
        <p class="text-sm text-gray-600 mb-3">The employee sees your reason and can correct and submit again. The package is closed.</p>
        <textarea id="tpaReason" rows="4" maxlength="500" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg" placeholder="Reason (required)"></textarea>
        <p id="tpaReasonErr" class="hidden text-xs text-red-600" role="alert">Please write a reason. The employee needs it to correct the timesheet.</p>
        <div class="flex justify-end gap-2 mt-4">
            <button type="button" class="tpaClose h-9 px-3 text-sm border border-gray-300 rounded-lg">Cancel</button>
            <button type="button" id="tpaRejectGo" class="h-9 px-4 text-sm font-medium text-white rounded-lg" style="background:#dc2626">Reject</button>
        </div>
    </div>
</div>

<script>
(function () {
    var base = @json(url('/calendar/timesheet-approval'));
    var tab = @json($tab);
    var token = document.querySelector('meta[name="csrf-token"]');
    var msg = document.getElementById('tpaMsg');
    var list = document.getElementById('tpaList');
    var form = document.getElementById('tpaFilters');
    var rejectId = null, page = 1, timer = null, seq = 0;

    function say(text, ok) {
        msg.textContent = text;
        msg.className = 'rounded-lg px-4 py-3 text-sm ' + (ok ? 'bg-green-50 text-green-800 border border-green-200' : 'bg-red-50 text-red-800 border border-red-200');
    }
    function post(url, body) {
        return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token ? token.content : '' }, body: JSON.stringify(body || {}) })
            .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); });
    }
    function params() {
        var p = new URLSearchParams(new FormData(form));
        p.set('tab', tab);
        if (page > 1) { p.set('page', page); }
        return p;
    }
    // Memuat ulang hanya daftar. Jawaban lama yang datang terlambat diabaikan.
    var waitingNow = null;
    function badge(n) {
        var b = document.getElementById('tpaBadge');
        if (!b || n === null) { return; }
        n = parseInt(n, 10) || 0;
        b.textContent = n ? n + ' waiting for you' : 'Nothing waiting';
        b.className = 'inline-flex items-center gap-1.5 text-sm font-medium rounded-full px-3 py-1 ' + (n ? 'bg-amber-100 text-amber-800' : 'bg-green-100 text-green-800');
        // Lencana di sidebar ikut diperbarui tanpa memuat ulang halaman.
        ['sidebarTsApprovalBadge', 'sidebarCalendarBadge'].forEach(function (id) {
            var s = document.getElementById(id);
            if (s) { s.textContent = n > 99 ? '99+' : n; s.classList.toggle('hidden', n < 1); }
        });
    }
    function load(keepMsg) {
        var mine = ++seq, p = params();
        list.style.opacity = '.5';
        fetch(base + '?' + p.toString(), { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' } })
            .then(function (r) { if (!r.ok) { throw new Error(r.status); } waitingNow = r.headers.get('X-Waiting-Count'); return r.text(); })
            .then(function (html) {
                if (mine !== seq) { return; }
                badge(waitingNow);
                list.innerHTML = html; list.style.opacity = '1'; refresh();
                p.delete('tab'); history.replaceState(null, '', location.pathname + '?' + new URLSearchParams(Object.assign(Object.fromEntries(p), { tab: tab })).toString());
            })
            .catch(function () { if (mine === seq) { list.style.opacity = '1'; say('Could not refresh the list. Reload the page.', false); } });
    }
    function done(x) {
        if (!x.ok || !x.j.success) { say((x.j && x.j.message) || 'Could not complete the action.', false); return; }
        say(x.j.message, true);
        load(true);
    }
    function show(id) { document.getElementById(id).classList.remove('hidden'); }
    function hideAll() { ['tpaDetail', 'tpaRejectBox'].forEach(function (i) { document.getElementById(i).classList.add('hidden'); }); }
    document.querySelectorAll('.tpaClose').forEach(function (b) { b.addEventListener('click', hideAll); });

    // Filter dan pencarian: langsung berganti, pencarian menunggu 350 ms setelah berhenti mengetik.
    form.addEventListener('input', function (e) { if (e.target.name === 'q') { clearTimeout(timer); timer = setTimeout(function () { page = 1; load(); }, 350); } });
    form.addEventListener('change', function (e) { if (e.target.name !== 'q') { page = 1; load(); } });
    document.getElementById('tpaClear').addEventListener('click', function () {
        form.reset(); form.querySelectorAll('select').forEach(function (s) { s.value = ''; s.dispatchEvent(new Event('change', { bubbles: true })); }); page = 1; load();
    });

    // Tombol di dalam daftar memakai delegasi, karena daftar diganti setiap kali filter berubah.
    list.addEventListener('click', function (e) {
        var b = e.target.closest('button'); if (!b) { return; }
        if (b.classList.contains('tpaApprove')) { b.disabled = true; post(base + '/' + b.dataset.id + '/approve').then(function (x) { b.disabled = false; done(x); }); }
        else if (b.classList.contains('tpaReject')) { rejectId = b.dataset.id; document.getElementById('tpaReason').value = ''; document.getElementById('tpaReasonErr').classList.add('hidden'); show('tpaRejectBox'); }
        else if (b.classList.contains('tpaView')) { view(b); }
        else if (b.classList.contains('tpaPage')) { page = parseInt(b.dataset.page, 10) || 1; load(); }
    });
    list.addEventListener('change', function (e) {
        if (e.target.id === 'tpaAll') { list.querySelectorAll('.tpaPick').forEach(function (c) { c.checked = e.target.checked; }); }
        if (e.target.id === 'tpaAll' || e.target.classList.contains('tpaPick')) { refresh(); }
    });

    document.getElementById('tpaRejectGo').addEventListener('click', function () {
        var reason = document.getElementById('tpaReason').value.trim();
        var err = document.getElementById('tpaReasonErr');
        if (!reason) { err.classList.remove('hidden'); document.getElementById('tpaReason').focus(); return; }
        err.classList.add('hidden');
        post(base + '/' + rejectId + '/reject', { reason: reason }).then(function (x) { hideAll(); done(x); });
    });
    function view(b) {
        document.getElementById('tpaDetailTitle').textContent = b.dataset.title;
        var body = document.getElementById('tpaDetailBody');
        body.textContent = '';
        show('tpaDetail');
        fetch(base + '/' + b.dataset.id + '/entries', { headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (j) {
            (j.data || []).forEach(function (e) {
                var tr = document.createElement('tr');
                [e.date, e.time, e.hours, e.presence, e.location || '', e.description || '', e.status].forEach(function (v, i) {
                    var td = document.createElement('td'); td.className = 'px-3 py-2' + (i === 2 ? ' text-right' : ''); td.textContent = v; tr.appendChild(td);
                });
                body.appendChild(tr);
            });
            if (!(j.data || []).length) { var tr = document.createElement('tr'), td = document.createElement('td'); td.colSpan = 7; td.className = 'px-3 py-4 text-gray-500'; td.textContent = 'No entries.'; tr.appendChild(td); body.appendChild(tr); }
        });
    }

    var bulk = document.getElementById('tpaBulk');
    function picks() { return Array.prototype.slice.call(list.querySelectorAll('.tpaPick:checked')); }
    function refresh() { var n = picks().length; if (bulk) { bulk.disabled = n === 0; bulk.style.opacity = n ? 1 : .5; bulk.textContent = n ? 'Approve selected (' + n + ')' : 'Approve selected'; } }
    if (bulk) {
        bulk.addEventListener('click', function () {
            var ids = picks().map(function (c) { return c.value; });
            if (!ids.length || !confirm('Approve ' + ids.length + ' package(s)? Each one moves to its next level, or is fully approved if you are the last level.')) { return; }
            bulk.disabled = true;
            post(base + '/bulk', { ids: ids }).then(function (x) {
                if (x.j && x.j.failed && x.j.failed.length) { say(x.j.message + ' ' + x.j.failed.join(' '), x.ok); load(true); return; }
                done(x);
            });
        });
    }
})();
</script>
@endsection
