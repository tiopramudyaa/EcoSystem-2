@extends('dashboard')

@section('title', 'Reimbursement - Create from Timesheet')
@section('page-title', 'Reimbursement')
@section('page-subtitle', 'Create from timesheets')

@section('content')
@php
    $input = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-800 bg-white';
    $label = 'block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5';
    $th    = 'px-3 py-2.5 text-left text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap border-b border-gray-200';
    $people   = collect($entries)->pluck('name', 'emp')->sort(SORT_NATURAL | SORT_FLAG_CASE);
    $projects = collect($entries)->whereNotNull('project')->pluck('charged', 'project')->sort(SORT_NATURAL | SORT_FLAG_CASE);
@endphp

@include('hr-general.reimbursement.components.hub-tabs')

<div class="space-y-4" data-ts>
    @if(array_sum($rates) <= 0)
        <p class="text-sm text-amber-900 bg-amber-50 border border-amber-200 rounded-lg px-4 py-3">No daily rate is set. Fill it in under Reimbursement Settings, Rules.</p>
    @endif
    @if($truncated)
        <p class="text-sm text-amber-900 bg-amber-50 border border-amber-200 rounded-lg px-4 py-3">Only the newest {{ number_format(count($entries)) }} entries are listed. Create reimbursements for them to see older ones.</p>
    @endif

    <div class="bg-white rounded-xl p-5 shadow-sm border border-gray-200">
        <p class="text-sm text-gray-500 mb-3">Step 1 of 2. Choose the approved entries to pay. Entries already in a reimbursement are not listed.</p>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div class="md:col-span-2">
                <label class="{{ $label }}" for="f_search">Search</label>
                <input type="search" id="f_search" data-filter class="{{ $input }}" placeholder="Employee, project, ticket or description" autocomplete="off">
            </div>
            <div>
                <label class="{{ $label }}" for="f_emp">Employee</label>
                <select id="f_emp" data-filter data-searchable="true" data-search-placeholder="Search employee…" class="{{ $input }}">
                    <option value="">All</option>
                    @foreach($people as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="{{ $label }}" for="f_project">Project</label>
                <select id="f_project" data-filter data-searchable="true" data-search-placeholder="Search project…" class="{{ $input }}">
                    <option value="">All</option>
                    @foreach($projects as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="{{ $label }}" for="f_type">Type</label>
                <select id="f_type" data-filter class="{{ $input }}">
                    <option value="">All</option>
                    <option value="project">Project</option>
                    <option value="non_project">Non Project</option>
                    <option value="office">Office</option>
                    <option value="support">Support</option>
                </select>
            </div>
            <div>
                <label class="{{ $label }}" for="f_status">Show</label>
                <select id="f_status" data-filter class="{{ $input }}">
                    <option value="payable">Can be paid</option>
                    <option value="blocked">Cannot be paid</option>
                    <option value="">All</option>
                </select>
            </div>
            <div>
                <label class="{{ $label }}" for="f_period">Period</label>
                <select id="f_period" data-filter class="{{ $input }}">
                    <option value="">All dates</option>
                    @foreach($periods as $p)
                        <option value="{{ $p['from']->toDateString() }}|{{ $p['to']->toDateString() }}">{{ $p['label'] }}</option>
                    @endforeach
                    <option value="custom">Custom range</option>
                </select>
            </div>
            <div class="flex items-end">
                <button type="button" id="f_reset" class="px-4 py-2 border border-gray-300 rounded-lg text-sm font-semibold text-gray-700 hover:bg-gray-50">Reset filters</button>
            </div>
            <div data-custom hidden>
                <label class="{{ $label }}" for="f_from">From</label>
                <input type="date" id="f_from" data-filter class="{{ $input }}">
            </div>
            <div data-custom hidden>
                <label class="{{ $label }}" for="f_to">To</label>
                <input type="date" id="f_to" data-filter class="{{ $input }}">
            </div>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="{{ $th }}"><input type="checkbox" id="pickAll" aria-label="Select all entries that match the filters"></th>
                    <th class="{{ $th }}">Date</th>
                    <th class="{{ $th }}">Employee</th>
                    <th class="{{ $th }}">Charged to</th>
                    <th class="{{ $th }}">Description</th>
                    <th class="{{ $th }} text-right">Hours</th>
                    <th class="{{ $th }}">Presence</th>
                </tr>
            </thead>
            <tbody id="rows"></tbody>
        </table>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
        <p class="text-gray-500" id="shown" aria-live="polite"></p>
        <div class="flex items-center gap-2">
            <button type="button" id="prev" class="px-3 py-1.5 border border-gray-300 rounded-lg disabled:opacity-40">Prev</button>
            <span id="pageNo" class="text-gray-600"></span>
            <button type="button" id="next" class="px-3 py-1.5 border border-gray-300 rounded-lg disabled:opacity-40">Next</button>
        </div>
    </div>

    <form method="POST" action="{{ route('general.reimbursement.from-timesheet.select') }}" class="sticky bottom-0 bg-white border border-gray-200 rounded-xl shadow-sm px-5 py-3 flex flex-wrap items-center justify-between gap-3">
        @csrf
        <input type="hidden" name="entry_ids" id="entry_ids">
        <p class="text-sm text-gray-900" aria-live="polite">
            <span class="font-semibold" id="summary"></span>
            <button type="button" id="clear" class="ml-2 underline text-gray-500" hidden>Clear selection</button>
        </p>
        <button type="submit" id="review" class="px-5 py-2.5 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all disabled:opacity-50" disabled>Review and create</button>
    </form>
</div>
@endsection

@push('scripts')
<style>[data-custom][hidden] { display: none !important; }</style>
<script>
(function () {
    const PER_PAGE = 50;
    const entries  = @json($entries);
    const rates    = @json($rates);
    const reasons  = {
        not_approved: 'Not approved yet', presence: 'Presence not paid', non_working: 'Non-working day',
        short_day: 'Below the minimum hours', date_paid: 'Date already paid', no_rate: 'Type without a daily rate',
        support: 'Support: use Claim Mandays',
    };
    const types    = { project: 'Project', non_project: 'Non Project', office: 'Office', support: 'Support' };
    const $        = id => document.getElementById(id);
    const payable  = entries.filter(e => !e.reason);
    const dayKey   = e => e.emp + '|' + e.date;
    const byDay    = new Map();
    payable.forEach(e => { byDay.set(dayKey(e), [...(byDay.get(dayKey(e)) || []), e]); });
    const restored = new Set(@json(array_values($selected)));
    const picked   = new Set(payable.filter(e => restored.has(e.id)).map(e => e.id));
    entries.forEach(e => { e.text = [e.name, e.charged, types[e.type], e.note].join(' ').toLowerCase(); });

    let page = 1;
    let filtered = [];

    // Satu tanggal dibayar sekali: seluruh entri tanggal itu dipilih atau dilepas bersama.
    const setDay = (entry, on) => byDay.get(dayKey(entry)).forEach(e => on ? picked.add(e.id) : picked.delete(e.id));

    const money = n => 'Rp ' + Math.round(n).toLocaleString('id-ID');
    const day   = d => new Date(d + 'T00:00:00').toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });

    function filter() {
        const words  = $('f_search').value.toLowerCase().split(/\s+/).filter(Boolean);
        const period = $('f_period').value;
        document.querySelectorAll('[data-custom]').forEach(el => { el.hidden = period !== 'custom'; });
        const [from, to] = period === 'custom' ? [$('f_from').value, $('f_to').value] : period.split('|');
        const emp = $('f_emp').value, project = $('f_project').value, type = $('f_type').value;
        // Support tidak pernah bisa ditagih di sini, jadi saringan "Can be paid" akan selalu mengosongkannya.
        const status = type === 'support' ? '' : $('f_status').value;

        filtered = entries.filter(e =>
            (!status || (status === 'payable') === !e.reason)
            && (!type || e.type === type)
            && (!emp || String(e.emp) === emp)
            && (!project || String(e.project) === project)
            && (!from || e.date >= from)
            && (!to || e.date <= to)
            && words.every(w => e.text.includes(w)));
        page = 1;
        render();
    }

    function cell(text, classes, sub) {
        const td = document.createElement('td');
        td.className = 'px-3 py-2.5 text-sm text-gray-700 border-b border-gray-100 align-top ' + (classes || '');
        td.textContent = text;
        if (sub) {
            const small = document.createElement('span');
            small.className = 'block text-xs ' + sub[1];
            small.textContent = sub[0];
            td.appendChild(small);
        }
        return td;
    }

    function render() {
        const pages = Math.max(1, Math.ceil(filtered.length / PER_PAGE));
        page = Math.min(page, pages);
        const body = $('rows');
        body.replaceChildren(...filtered.slice((page - 1) * PER_PAGE, page * PER_PAGE).map(e => {
            const tr = document.createElement('tr');
            const box = document.createElement('input');
            box.type = 'checkbox';
            box.checked = picked.has(e.id);
            box.disabled = !!e.reason;
            box.setAttribute('aria-label', 'Select ' + e.name + ' ' + day(e.date));
            box.addEventListener('change', () => { setDay(e, box.checked); render(); });
            const first = cell('');
            first.appendChild(box);
            tr.append(
                first,
                cell(day(e.date), 'whitespace-nowrap'),
                cell(e.name, 'font-semibold text-gray-900', e.reason ? [reasons[e.reason], 'text-amber-700'] : null),
                cell(e.charged || types[e.type], '', e.charged ? [types[e.type], 'text-gray-400'] : null),
                cell(e.note || '-'),
                cell((e.minutes / 60).toLocaleString('en-GB', { maximumFractionDigits: 2 }), 'text-right'),
                cell(e.presence === 'onsite' ? 'On site' : (e.presence ? 'Remote' : '-'), 'whitespace-nowrap'),
            );
            if (e.reason) tr.classList.add('opacity-60');
            return tr;
        }));
        if (!filtered.length) {
            const tr = document.createElement('tr');
            const td = cell(entries.length ? 'No entries match these filters.' : 'There are no approved entries waiting to be paid.', 'text-center text-gray-500 py-10');
            td.colSpan = 7;
            tr.appendChild(td);
            body.appendChild(tr);
        }

        const open = filtered.filter(e => !e.reason);
        $('pickAll').disabled = !open.length;
        $('pickAll').checked = open.length > 0 && open.every(e => picked.has(e.id));
        $('pickAll').indeterminate = !$('pickAll').checked && open.some(e => picked.has(e.id));
        $('shown').textContent = filtered.length + ' entries match, ' + open.length + ' can be paid';
        $('pageNo').textContent = page + ' / ' + pages;
        $('prev').disabled = page <= 1;
        $('next').disabled = page >= pages;
        summarise();
    }

    // Perkiraan memakai aturan server: satu hari per karyawan, tarif dari tipe atau project dengan jam terbanyak.
    function summarise() {
        const chosen = payable.filter(e => picked.has(e.id));
        const days = new Map();
        chosen.forEach(e => {
            const minutes = days.get(dayKey(e)) || {};
            const key = e.type + '|' + (e.project || 0);
            minutes[key] = (minutes[key] || 0) + e.minutes;
            days.set(dayKey(e), minutes);
        });
        let total = 0;
        days.forEach(minutes => { total += rates[Object.entries(minutes).sort((a, b) => b[1] - a[1])[0][0].split('|')[0]]; });

        const hidden = chosen.length - chosen.filter(e => filtered.includes(e)).length;
        $('summary').textContent = chosen.length + ' entries selected, ' + days.size + ' paid day(s), estimate ' + money(total)
            + (hidden ? ' (' + hidden + ' not shown by the filters)' : '');
        $('clear').hidden = !chosen.length;
        $('entry_ids').value = chosen.map(e => e.id).join(',');
        $('review').disabled = !chosen.length;
    }

    document.querySelectorAll('[data-filter]').forEach(el => el.addEventListener(el.type === 'search' ? 'input' : 'change', filter));
    $('f_reset').addEventListener('click', () => {
        document.querySelectorAll('[data-filter]').forEach(el => {
            el.value = el.id === 'f_status' ? 'payable' : '';
            if (el.tagName === 'SELECT') el.dispatchEvent(new Event('change'));
        });
        filter();
    });
    $('pickAll').addEventListener('change', () => { filtered.filter(e => !e.reason).forEach(e => setDay(e, $('pickAll').checked)); render(); });
    $('clear').addEventListener('click', () => { picked.clear(); render(); });
    $('prev').addEventListener('click', () => { page--; render(); });
    $('next').addEventListener('click', () => { page++; render(); });
    filter();
})();
</script>
@endpush
