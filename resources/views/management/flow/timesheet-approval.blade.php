@extends('dashboard')

@section('title', 'Timesheet Approval')
@section('page-title', 'Timesheet Approval')

@section('content')
<div class="max-w-5xl mx-auto">
    <div class="bg-white rounded-xl p-6 shadow-sm mb-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-2xl font-bold text-gray-900">Timesheet Approval Flow</h2>
                <p class="text-sm text-gray-500 mt-1 max-w-2xl">
                    Project timesheets are approved per package: one employee, one project, one period. Each package goes through the levels below, top to bottom.
                </p>
            </div>
            @if($settings['enabled'])
                <span class="inline-flex items-center gap-1.5 text-sm font-medium rounded-full px-3 py-1 bg-green-100 text-green-800"><span class="w-2 h-2 rounded-full bg-green-500"></span>Active</span>
            @else
                <span class="inline-flex items-center gap-1.5 text-sm font-medium rounded-full px-3 py-1 bg-gray-100 text-gray-700"><span class="w-2 h-2 rounded-full bg-gray-400"></span>Off, the current approval is used</span>
            @endif
        </div>
        @if($openCount > 0)
            <p class="mt-3 text-sm text-amber-700"><i class="fas fa-info-circle mr-1"></i>{{ $openCount }} package(s) are waiting for approval. They keep the levels they were created with.</p>
        @endif
    </div>

    @if($errors->any())
        <div class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <p class="font-semibold mb-1">The flow was not saved.</p>
            <ul class="list-disc" style="margin-left:20px">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif
    @if(session('success'))
        <div class="mb-5 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>
    @endif

    <form method="POST" action="{{ route('management.flow.timesheet-approval.save') }}" id="tafForm">
        @csrf

        {{-- 1. Activation --}}
        <section class="bg-white rounded-xl p-6 shadow-sm mb-5">
            <h3 class="text-base font-semibold text-gray-900">1. Activation</h3>
            <p class="text-sm text-gray-500 mb-4">The new flow only applies to the pilot projects below, for timesheets submitted on or after the start date. Everything else keeps the current approval.</p>
            <div class="grid md:grid-cols-2 gap-4">
                <label class="flex items-start gap-3 rounded-lg border border-gray-200 p-3 cursor-pointer">
                    <input type="checkbox" name="enabled" value="1" class="mt-1" @checked(old('enabled', $settings['enabled']))>
                    <span><span class="block text-sm font-medium text-gray-900">Use the multi-level flow</span><span class="block text-xs text-gray-500">Turn this off at any time to return to the current approval.</span></span>
                </label>
                <label class="flex flex-col gap-1 text-sm text-gray-700">Start date
                    <input type="date" name="start_date" value="{{ old('start_date', $settings['start_date']) }}" class="h-10 px-3 border border-gray-300 rounded-lg max-w-[220px]">
                    <span class="text-xs text-gray-500">The first period of the pilot starts on 21 December 2026.</span>
                </label>
            </div>
        </section>

        {{-- 2. Levels --}}
        <section class="bg-white rounded-xl p-6 shadow-sm mb-5">
            <h3 class="text-base font-semibold text-gray-900">2. Approval levels</h3>
            <p class="text-sm text-gray-500 mb-4">Up to {{ $maxLevels }} levels. A level set to <strong>Inform only</strong> notifies the person but does not wait for them. At least one level must approve.</p>
            <div id="tafLevels" class="space-y-3"></div>
            <button type="button" id="tafAdd" class="mt-3 h-9 px-3 text-sm border border-gray-300 rounded-lg hover:bg-gray-50"><i class="fas fa-plus mr-1 text-xs"></i>Add level</button>
        </section>

        {{-- 3. Rules --}}
        <section class="bg-white rounded-xl p-6 shadow-sm mb-5">
            <h3 class="text-base font-semibold text-gray-900">3. Rules</h3>
            <div class="grid md:grid-cols-2 gap-5 mt-3">
                <label class="flex items-start gap-3 rounded-lg border border-gray-200 p-3 cursor-pointer">
                    <input type="checkbox" name="self_approve" value="1" class="mt-1" @checked(old('self_approve', $settings['self_approve']))>
                    <span><span class="block text-sm font-medium text-gray-900">Allow approving your own timesheet</span><span class="block text-xs text-gray-500">When the approver of a level is the person who submitted, that level is approved automatically. Off means the fallback approver takes over.</span></span>
                </label>
                <div>
                    <label class="text-sm font-medium text-gray-900">If a level has no approver</label>
                    <select name="fallback" id="tafFallback" class="mt-1 h-10 px-3 w-full border border-gray-300 rounded-lg text-sm">
                        <option value="owner" @selected(old('fallback', $settings['fallback']) === 'owner')>Use the Project Owner of the project</option>
                        <option value="person" @selected(old('fallback', $settings['fallback']) === 'person')>Use a specific person</option>
                    </select>
                    <select name="fallback_employee_id" id="tafFallbackPerson" class="mt-2 h-10 px-3 w-full border border-gray-300 rounded-lg text-sm">
                        <option value="">Choose a person</option>
                        @foreach($employees as $e)
                            <option value="{{ $e['id'] }}" @selected((int) old('fallback_employee_id', $settings['fallback_employee_id']) === $e['id'])>{{ $e['name'] }}</option>
                        @endforeach
                    </select>
                    <p class="text-xs text-gray-500 mt-1">With no Project Manager, the Project Owner approves. When both are the same person, there is one step.</p>
                </div>
                <div class="md:col-span-2">
                    <label class="text-sm font-medium text-gray-900">When an approved timesheet is edited</label>
                    <select name="edit_after_approval" class="mt-1 h-10 px-3 w-full border border-gray-300 rounded-lg text-sm" style="max-width:24rem">
                        <option value="follow" @selected(old('edit_after_approval', $settings['edit_after_approval']) === 'follow')>Follow the current setting of Timesheet Review</option>
                        <option value="reapprove" @selected(old('edit_after_approval', $settings['edit_after_approval']) === 'reapprove')>Needs approval again from level 1</option>
                        <option value="keep" @selected(old('edit_after_approval', $settings['edit_after_approval']) === 'keep')>Stay approved</option>
                    </select>
                </div>
            </div>
        </section>

        {{-- 4. Pilot projects --}}
        <section class="bg-white rounded-xl p-6 shadow-sm mb-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-base font-semibold text-gray-900">4. Pilot projects <span id="tafPilotCount" class="ml-1 text-xs font-medium rounded-full px-2 py-0.5 bg-blue-100 text-blue-800"></span></h3>
                <input type="search" id="tafProjectSearch" placeholder="Search project" class="h-9 px-3 text-sm border border-gray-300 rounded-lg w-64">
            </div>
            <p class="text-sm text-gray-500 mb-3">Only the checked projects use the new flow.</p>
            <div class="max-h-72 overflow-auto border border-gray-200 rounded-lg divide-y divide-gray-100" id="tafProjects">
                @foreach($projects as $p)
                    <label class="flex items-center gap-3 px-3 py-2 text-sm hover:bg-gray-50 cursor-pointer" data-name="{{ mb_strtolower($p['name']) }}">
                        <input type="checkbox" name="pilot_projects[]" value="{{ $p['id'] }}" @checked(in_array($p['id'], array_map('intval', (array) old('pilot_projects', $settings['pilot_projects'])), true))>
                        <span class="flex-1">{{ $p['name'] }}</span>
                        <span class="text-xs text-gray-500">Owner: {{ $p['owner'] !== '' ? $p['owner'] : 'not set' }}</span>
                    </label>
                @endforeach
            </div>
        </section>

        {{-- 5. Preview --}}
        <section class="bg-white rounded-xl p-6 shadow-sm" style="margin-bottom:96px">
            <h3 class="text-base font-semibold text-gray-900">5. Who approves each pilot project</h3>
            <p class="text-sm text-gray-500 mb-3">This is how the saved settings resolve today. Save to refresh it after changes.</p>
            @forelse($previews as $pv)
                <div class="border border-gray-200 rounded-lg p-3 mb-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-sm font-semibold text-gray-900">{{ $pv['project']['name'] }}</span>
                        @if($pv['warnings'])
                            <span class="text-xs font-medium rounded-full px-2 py-0.5 bg-amber-100 text-amber-800">Needs attention</span>
                        @else
                            <span class="text-xs font-medium rounded-full px-2 py-0.5 bg-green-100 text-green-800">Ready</span>
                        @endif
                    </div>
                    <ol class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                        @foreach($pv['steps'] as $st)
                            <li class="flex items-center gap-2">
                                @if(!$loop->first)<i class="fas fa-arrow-right text-gray-300 text-xs"></i>@endif
                                <span class="rounded-lg border px-2.5 py-1 {{ $st['unresolved'] ? 'border-amber-300 bg-amber-50 text-amber-800' : 'border-gray-200 bg-gray-50 text-gray-800' }}">
                                    <span class="text-xs text-gray-500">L{{ $st['level'] }} {{ $roles[$st['role']] }}{{ $st['mode'] === 'inform' ? ', inform only' : '' }}</span><br>
                                    {{ $st['approver_name'] ?? 'No approver' }}
                                </span>
                            </li>
                        @endforeach
                    </ol>
                    @foreach($pv['warnings'] as $w)
                        <p class="mt-2 text-xs text-amber-700"><i class="fas fa-exclamation-triangle mr-1"></i>{{ $w }}</p>
                    @endforeach
                </div>
            @empty
                <p class="text-sm text-gray-500">No pilot project is saved yet.</p>
            @endforelse
        </section>

        <div class="fixed bottom-0 left-0 right-0 z-30 border-t border-gray-200 py-3 px-6 flex justify-end gap-3 taf-bar">
            <a href="{{ route('management.flow.timesheet-approval.index') }}" class="h-10 px-4 inline-flex items-center text-sm border border-gray-300 rounded-lg hover:bg-gray-50">Discard changes</a>
            <button type="submit" class="h-10 px-5 inline-flex items-center text-sm font-semibold text-white rounded-lg primary-gradient hover:opacity-90"><i class="fas fa-save mr-2"></i>Save flow</button>
        </div>
    </form>
</div>

<style>
    .taf-row { display: grid; grid-template-columns: 80px 1.4fr 1.4fr 1fr 44px; gap: 12px; align-items: end; }
    .taf-row > * { min-width: 0; }
    .taf-row select { width: 100%; }
    .taf-row .taf-c1:first-child { align-self: center; }
    @media (max-width: 767px) { .taf-row { grid-template-columns: 1fr; } }
    .taf-bar { position: fixed; bottom: 0; left: 0; right: 0; z-index: 30; background: rgba(255,255,255,.96); }
    @media (min-width: 768px) { .taf-bar { left: 280px; } }
</style>
<script>
(function () {
    var roles = {!! json_encode($roles) !!};
    var employees = {!! json_encode($employees) !!};
    var max = {{ (int) $maxLevels }};
    var levels = {!! json_encode(old('levels') ? array_values(old('levels')) : $settings['levels']) !!};
    var box = document.getElementById('tafLevels');

    function opt(v, t, sel) { return '<option value="' + v + '"' + (sel ? ' selected' : '') + '>' + t + '</option>'; }
    function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;'); }

    function render() {
        box.innerHTML = '';
        levels.forEach(function (l, i) {
            var row = document.createElement('div');
            row.className = 'taf-row rounded-lg border border-gray-200 p-3';
            var roleOpts = Object.keys(roles).map(function (k) { return opt(k, roles[k], l.role === k); }).join('');
            var emp = '<option value="">Choose a person</option>' + employees.map(function (e) { return opt(e.id, esc(e.name), String(l.employee_id) === String(e.id)); }).join('');
            row.innerHTML =
                '<div class="taf-c1 text-sm font-semibold text-gray-700">Level ' + (i + 1) + '</div>' +
                '<label class="taf-c3 text-xs text-gray-600 flex flex-col gap-1">Approver<select name="levels[' + i + '][role]" data-role class="h-10 px-2 text-sm border border-gray-300 rounded-lg">' + roleOpts + '</select></label>' +
                '<label class="taf-c4 text-xs text-gray-600 flex flex-col gap-1" style="' + (l.role === 'person' ? '' : 'visibility:hidden') + '">Person<select name="levels[' + i + '][employee_id]" class="h-10 px-2 text-sm border border-gray-300 rounded-lg">' + emp + '</select></label>' +
                '<label class="taf-c3 text-xs text-gray-600 flex flex-col gap-1">What they do<select name="levels[' + i + '][mode]" class="h-10 px-2 text-sm border border-gray-300 rounded-lg">' + opt('approve', 'Approve', l.mode !== 'inform') + opt('inform', 'Inform only', l.mode === 'inform') + '</select></label>' +
                '<div class="taf-c1 text-right">' + (levels.length > 1 ? '<button type="button" data-del class="h-10 w-10 text-gray-500 hover:text-red-600" title="Remove level"><i class="fas fa-trash"></i></button>' : '') + '</div>';
            row.querySelector('[data-role]').addEventListener('change', function (ev) { sync(); levels[i].role = ev.target.value; render(); });
            var del = row.querySelector('[data-del]');
            if (del) { del.addEventListener('click', function () { sync(); levels.splice(i, 1); render(); }); }
            box.appendChild(row);
        });
        document.getElementById('tafAdd').style.display = levels.length >= max ? 'none' : '';
    }
    function sync() {
        box.querySelectorAll('.taf-row').forEach(function (row, i) {
            var s = row.querySelectorAll('select');
            levels[i] = { role: s[0].value, employee_id: s[1].value, mode: s[2].value };
        });
    }
    document.getElementById('tafAdd').addEventListener('click', function () { sync(); if (levels.length < max) { levels.push({ role: 'owner', mode: 'approve', employee_id: '' }); render(); } });
    render();

    var fb = document.getElementById('tafFallback'), fbp = document.getElementById('tafFallbackPerson');
    function fbSync() { fbp.style.display = fb.value === 'person' ? '' : 'none'; }
    fb.addEventListener('change', fbSync); fbSync();

    var list = document.getElementById('tafProjects'), count = document.getElementById('tafPilotCount');
    function recount() { count.textContent = list.querySelectorAll('input:checked').length + ' selected'; }
    list.addEventListener('change', recount); recount();
    document.getElementById('tafProjectSearch').addEventListener('input', function (ev) {
        var q = ev.target.value.trim().toLowerCase();
        list.querySelectorAll('label').forEach(function (l) { l.style.display = !q || l.dataset.name.indexOf(q) !== -1 ? '' : 'none'; });
    });
})();
</script>
@endsection
