@extends('dashboard')
@section('title', 'Timesheet Signature')
@section('page-title', 'Timesheet Signature')
@section('page-subtitle', 'Sign your project timesheets and the ones waiting for your approval')

@section('content')
<div class="space-y-5" id="tsg" data-url="{{ url('/calendar/timesheet-signature') }}">
    @include('partials.ts-dialogs')
    <div class="rounded-xl border p-3 text-sm flex items-center justify-between gap-3 flex-wrap {{ $hasSignature ? 'bg-white border-gray-200 text-gray-700' : 'bg-amber-50 border-amber-200 text-amber-900' }}">
        <span>{{ $hasSignature ? 'Your signature is on file in your employee data.' : 'You have no signature yet. Add it in your employee data before you sign.' }}</span>
        <a href="{{ route('profile.my') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 bg-white text-xs font-semibold text-gray-700">{{ $hasSignature ? 'Change in My Profile' : 'Add in My Profile' }}</a>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 p-4 overflow-x-auto">
        <h2 class="text-sm font-bold text-gray-800 mb-2">My timesheets (Prepared By)</h2>
        <table class="w-full text-sm" style="min-width:820px">
            <thead><tr class="text-left text-xs text-gray-600 border-b"><th class="py-2 pr-2">Period</th><th class="pr-2">Project</th><th class="pr-2 text-right">Days</th><th class="pr-2 text-right">Hours</th><th class="pr-2">Prepared By</th><th class="pr-2">Approved By</th><th></th></tr></thead>
            <tbody id="mineBody"><tr><td colspan="7" class="py-6 text-center text-gray-500">Loading...</td></tr></tbody>
        </table>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 p-4 overflow-x-auto">
        <h2 class="text-sm font-bold text-gray-800 mb-2">Waiting for my approval signature (Approved By)</h2>
        <table class="w-full text-sm" style="min-width:720px">
            <thead><tr class="text-left text-xs text-gray-600 border-b"><th class="py-2 pr-2">Employee</th><th class="pr-2">Period</th><th class="pr-2">Project</th><th class="pr-2">Approved By</th><th></th></tr></thead>
            <tbody id="apprBody"><tr><td colspan="5" class="py-6 text-center text-gray-500">Loading...</td></tr></tbody>
        </table>
    </div>
</div>

<script>
(function () {
    const base = document.getElementById('tsg').dataset.url;
    const $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const q = r => new URLSearchParams({employee_id: r.employee_id, project_id: r.project_id, year: r.year, month: r.month});
    const badge = s => s.signed ? `<span class="px-2 py-0.5 rounded-full text-[11px] bg-green-100 text-green-800">Signed ${esc(s.signed_at)}</span>`
        : `<span class="px-2 py-0.5 rounded-full text-[11px] bg-gray-100 text-gray-700">${esc(s.reason_text)}</span>`;
    const btn = (cls, act, role, label, off) => `<button type="button" data-act="${act}" data-role="${role}" ${off ? 'disabled title="' + esc(off) + '"' : ''} class="text-xs px-2.5 py-1 rounded-lg ${cls} disabled:opacity-40 disabled:cursor-not-allowed">${label}</button>`;
    const viewBtn = r => `<a class="text-xs px-2.5 py-1 rounded-lg border border-gray-300 text-gray-700" target="_blank" rel="noopener" href="${base}/preview?${q(r)}">View PDF</a>`;

    function fill(body, rows, cols, empty, html) {
        const el = $(body);
        if (!rows.length) { el.innerHTML = `<tr><td colspan="${cols}" class="py-6 text-center text-gray-500">${empty}</td></tr>`; return; }
        el.innerHTML = rows.map((r, i) => `<tr class="border-b" data-i="${i}">${html(r)}</tr>`).join('');
        el.querySelectorAll('button[data-act]').forEach(b => b.addEventListener('click', () => act(rows[+b.closest('tr').dataset.i], b.dataset.act, b.dataset.role)));
    }

    async function load() {
        const r = await fetch(base + '/list', {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
        if (!r.ok) { tsToast('Could not load your timesheets.', 'error'); return; }
        const j = await r.json();
        fill('mineBody', j.mine, 7, 'No project timesheets in the last 12 months.', r => `
            <td class="py-2 pr-2 whitespace-nowrap">${esc(r.period_label)}</td><td class="pr-2">${esc(r.project)}<div class="text-[11px] text-gray-500">Approver: ${esc(r.approver || 'none')}; ${r.approved_entries}/${r.entries} entries approved</div></td>
            <td class="pr-2 text-right">${r.days}</td><td class="pr-2 text-right">${r.hours}</td><td class="pr-2">${badge(r.prepared)}</td><td class="pr-2">${badge(r.approved_sign)}</td>
            <td class="whitespace-nowrap text-right space-x-1">${viewBtn(r)} ${r.prepared.signed ? btn('border border-red-300 text-red-700', 'revoke', 'prepared', 'Remove signature') : btn('bg-blue-600 text-white', 'sign', 'prepared', 'Sign')}</td>`);
        fill('apprBody', j.approvals, 5, 'Nothing is waiting for your signature.', r => `
            <td class="py-2 pr-2">${esc(r.employee)}</td><td class="pr-2 whitespace-nowrap">${esc(r.period_label)}</td><td class="pr-2">${esc(r.project)}</td>
            <td class="pr-2">${badge(r.approved_sign)}</td>
            <td class="whitespace-nowrap text-right space-x-1">${viewBtn(r)} ${r.approved_sign.signed ? btn('border border-red-300 text-red-700', 'revoke', 'approved', 'Remove signature')
                : btn('bg-blue-600 text-white', 'sign', 'approved', 'Sign', !r.prepared.signed ? 'The employee has to sign again first' : (r.not_approved ? r.not_approved + ' entries are not approved yet' : ''))}</td>`);
    }

    async function act(r, action, role) {
        const who = role === 'prepared' ? 'Prepared By' : 'Approved By';
        const ok = await tsConfirm(action === 'sign'
            ? {title: `Sign as ${who}?`, okText: 'Sign', html: `<b>${esc(r.project)}</b>, ${esc(r.period_label)}${r.employee ? ', ' + esc(r.employee) : ''}.<br><br>By signing you confirm that you have reviewed this timesheet and that its content is correct. If the timesheet changes afterwards, the signature no longer applies.`}
            : {title: 'Remove your signature?', okText: 'Remove', danger: true, html: `The ${who} signature of ${esc(r.project)}, ${esc(r.period_label)} will be removed.${role === 'prepared' ? ' The approval signature of this timesheet is removed as well.' : ''}`});
        if (!ok) return;
        const res = await fetch(base + '/' + action, {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf()},
            body: JSON.stringify({employee_id: r.employee_id, project_id: r.project_id, year: r.year, month: r.month, role, version: r.version})});
        const j = await res.json().catch(() => ({}));
        if (!res.ok) { tsToast(j.message || 'Request failed (' + res.status + ')', 'error'); load(); return; }
        tsToast(action === 'sign' ? 'Timesheet signed' : 'Signature removed');
        load();
    }
    load();
})();
</script>
@endsection
