/* Claim Mandays page: list of claims, New Claim modal, claim detail with Approve / Reject.
 * Data comes from /api/mandays-claims. Quota and remaining are computed on the server;
 * the numbers shown here are for guidance only and the server checks them again on submit. */

let claims = [];
let claimFilter = '';
let claimable = [];            // per ticket: quota, remaining, unclaimed Support timesheets
let currentClaim = null;       // claim open in the detail modal

const CLM_STATUS = {
    submitted: ['Submitted', 'bg-yellow-100 text-yellow-700'],
    approved:  ['Approved',  'bg-green-100 text-green-700'],
    rejected:  ['Rejected',  'bg-red-100 text-red-700'],
};

function clmCsrf() {
    return document.querySelector('meta[name="csrf-token"]')?.content;
}

function clmEsc(value) {
    return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function clmMd(value) {
    return parseFloat((Number(value) || 0).toFixed(2)).toString();
}

function clmToday() {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

function clmDate(value) {
    if (!value) return '-';
    return new Date(value + 'T00:00:00').toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

function clmHm(minutes) {
    const m = Math.max(0, Math.round(minutes));
    return `${Math.floor(m / 60)}h ${String(m % 60).padStart(2, '0')}m`;
}

function clmPill(status) {
    const [label, cls] = CLM_STATUS[status] || [status, 'bg-gray-100 text-gray-600'];
    return `<span class="px-2 py-0.5 inline-flex text-xs font-semibold rounded-full ${cls}">${clmEsc(label)}</span>`;
}

async function clmFetch(url, options = {}) {
    const res = await fetch(url, {
        credentials: 'same-origin',
        ...options,
        headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': clmCsrf(),
            ...(options.body ? { 'Content-Type': 'application/json' } : {}),
            ...(options.headers || {}),
        },
    });
    let json = null;
    try { json = await res.json(); } catch (e) { /* not JSON */ }
    return { ok: res.ok && json?.success, status: res.status, json };
}

// Validation errors come back as { message, errors: { field: [..] } }.
function clmMessage(json, fallback) {
    const first = json?.errors ? Object.values(json.errors)[0]?.[0] : null;
    return first || json?.message || fallback;
}

// ── List ────────────────────────────────────────────────────────────────

async function loadClaims() {
    const { ok, json } = await clmFetch('/api/mandays-claims');
    if (!ok) {
        showNotification(clmMessage(json, 'Failed to load claims'), 'error');
        return;
    }
    claims = json.data || [];
    renderClaimStats();
    renderClaims();

    // Deep link from a notification or the Timesheet page: ?claim=ID
    const wanted = new URLSearchParams(location.search).get('claim');
    if (wanted && !loadClaims._opened) {
        loadClaims._opened = true;
        const hit = claims.find(c => String(c.id) === String(wanted));
        if (hit) openClaimDetail(hit.id);
    }
}

function renderClaimStats() {
    const count = s => claims.filter(c => c.status === s).length;
    document.getElementById('clmStatTotal').textContent     = claims.length;
    document.getElementById('clmStatSubmitted').textContent = count('submitted');
    document.getElementById('clmStatApproved').textContent  = count('approved');
    document.getElementById('clmStatRejected').textContent  = count('rejected');
}

function filterClaims(status) {
    claimFilter = status;
    const cards = { '': 'clmCardAll', submitted: 'clmCardSubmitted', approved: 'clmCardApproved', rejected: 'clmCardRejected' };
    Object.entries(cards).forEach(([key, id]) => {
        const el = document.getElementById(id);
        if (!el) return;
        const on = key === status;
        el.classList.toggle('border-2', on);
        el.classList.toggle('border-red-600', on);
        el.classList.toggle('border', !on);
        el.classList.toggle('border-gray-200', !on);
    });
    renderClaims();
}

function renderClaims() {
    const body = document.getElementById('clmBody');
    if (!body) return;

    const q = (document.getElementById('clmSearch')?.value || '').trim().toLowerCase();
    const rows = claims.filter(c => {
        if (claimFilter && c.status !== claimFilter) return false;
        if (!q) return true;
        return [c.ticket_number, c.customer_name, c.employee_name, c.ticket_description]
            .some(v => String(v || '').toLowerCase().includes(q));
    });

    document.getElementById('clmCount').textContent = `${rows.length} claim${rows.length === 1 ? '' : 's'}`;

    const cols = window.claimIsApprover ? 10 : 9;
    if (!rows.length) {
        body.innerHTML = `<tr><td colspan="${cols}" class="px-3 py-10 text-center text-sm text-gray-400">No claims to show.</td></tr>`;
        return;
    }

    body.innerHTML = rows.map(c => `
        <tr class="hover:bg-purple-50/30 transition-colors cursor-pointer" onclick="openClaimDetail(${c.id})">
            <td class="px-3 py-2.5 border-b border-gray-100 whitespace-nowrap text-xs font-semibold text-purple-700">CLM-${c.id}</td>
            <td class="px-3 py-2.5 border-b border-gray-100 whitespace-nowrap text-xs text-gray-700">${clmDate(c.submit_date)}</td>
            ${window.claimIsApprover ? `<td class="px-3 py-2.5 border-b border-gray-100 text-xs text-gray-800 font-medium">${clmEsc(c.employee_name)}</td>` : ''}
            <td class="px-3 py-2.5 border-b border-gray-100 whitespace-nowrap text-xs font-semibold text-purple-700">
                <a href="/ticket/${c.ticket_id}" onclick="event.stopPropagation()" class="hover:underline">${clmEsc(c.ticket_number)}</a>
            </td>
            <td class="px-3 py-2.5 border-b border-gray-100 text-xs text-gray-700">${clmEsc(c.customer_name || '-')}</td>
            <td class="px-3 py-2.5 border-b border-gray-100 text-xs text-gray-700 text-right">${c.quota == null ? '-' : clmMd(c.quota)}</td>
            <td class="px-3 py-2.5 border-b border-gray-100 text-xs text-right ${c.remaining != null && c.remaining < 0 ? 'text-red-600 font-semibold' : 'text-gray-700'}">${c.remaining == null ? '-' : clmMd(c.remaining)}</td>
            <td class="px-3 py-2.5 border-b border-gray-100 text-xs font-semibold text-gray-800 text-right">${clmMd(c.md_consumed)}</td>
            <td class="px-3 py-2.5 border-b border-gray-100 text-xs text-gray-700 text-right">${clmMd(c.total_days)}</td>
            <td class="px-3 py-2.5 border-b border-gray-100 whitespace-nowrap">${clmPill(c.status)}</td>
        </tr>`).join('');
}

// ── New Claim ───────────────────────────────────────────────────────────

async function openClaimModal() {
    const modal = document.getElementById('claimModal');
    if (!modal) return;

    document.getElementById('claimForm').reset();
    document.getElementById('clmSubmitDate').value = clmToday();
    document.getElementById('clmMdError').classList.add('hidden');
    resetClaimTicketInfo();
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    document.body.style.overflow = 'hidden';

    const select = document.getElementById('clmTicket');
    select.innerHTML = '<option value="">Loading…</option>';
    const { ok, json } = await clmFetch('/api/mandays-claims/claimable');
    if (!ok) {
        select.innerHTML = '<option value="">Select a Ticket</option>';
        showNotification(clmMessage(json, 'Failed to load tickets'), 'error');
        return;
    }
    claimable = json.data || [];

    const hint = document.getElementById('clmTicketHint');
    if (!claimable.length) {
        select.innerHTML = '<option value="">No ticket with unclaimed timesheets</option>';
        hint.textContent = 'Log a Support timesheet first. Only unclaimed Support timesheets can be claimed.';
        return;
    }
    hint.textContent = 'Only tickets that have unclaimed Support timesheets are listed.';
    select.innerHTML = '<option value="">Select a Ticket</option>'
        + claimable.map(t => {
            const label = [t.ticket_number, t.customer_name, t.description].filter(Boolean).join(' - ');
            return `<option value="${t.ticket_id}">${clmEsc(label.length > 110 ? label.slice(0, 107) + '...' : label)}</option>`;
        }).join('');
}

function closeClaimModal() {
    const modal = document.getElementById('claimModal');
    if (!modal) return;
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    document.body.style.overflow = 'auto';
    const btn = document.getElementById('clmSubmitBtn');
    if (btn) { btn.disabled = false; btn.textContent = 'Submit Claim'; }
}

function resetClaimTicketInfo() {
    document.getElementById('clmCustomer').textContent = '-';
    document.getElementById('clmQuota').textContent = '-';
    const rem = document.getElementById('clmRemaining');
    rem.textContent = '-';
    rem.className = 'text-xs font-bold text-gray-700';
    document.getElementById('clmSelectAll').checked = false;
    document.getElementById('clmTsBody').innerHTML = '<tr><td colspan="6" class="px-3 py-6 text-center text-xs text-gray-400">Select a ticket to see its timesheets.</td></tr>';
    document.getElementById('clmTotalDays').textContent = '0';
}

function selectedClaimTicket() {
    const id = document.getElementById('clmTicket')?.value;
    return claimable.find(t => String(t.ticket_id) === String(id)) || null;
}

function onClaimTicketChange() {
    resetClaimTicketInfo();
    const t = selectedClaimTicket();
    if (!t) return;

    document.getElementById('clmCustomer').textContent = t.customer_name || '-';
    document.getElementById('clmQuota').textContent = t.quota == null ? 'No approved quota' : clmMd(t.quota);
    const rem = document.getElementById('clmRemaining');
    if (t.remaining == null) {
        rem.textContent = '-';
    } else {
        rem.textContent = clmMd(t.remaining);
        rem.className = `text-xs font-bold ${t.remaining <= 0 ? 'text-red-600' : 'text-green-600'}`;
    }

    document.getElementById('clmTsBody').innerHTML = t.timesheets.map(ts => `
        <tr class="hover:bg-gray-50">
            <td class="px-3 py-2 border-t border-gray-100"><input type="checkbox" class="clm-ts w-4 h-4 rounded border-gray-300" value="${ts.id}" data-minutes="${ts.duration_minutes}" onchange="updateClaimTotals()"></td>
            <td class="px-3 py-2 border-t border-gray-100 whitespace-nowrap text-xs text-gray-700">${clmDate(ts.activity_date)}</td>
            <td class="px-3 py-2 border-t border-gray-100 whitespace-nowrap text-xs text-gray-700">${clmEsc(ts.start_time)} - ${clmEsc(ts.end_time)}</td>
            <td class="px-3 py-2 border-t border-gray-100 whitespace-nowrap text-xs text-gray-700">${clmHm(ts.duration_minutes)}</td>
            <td class="px-3 py-2 border-t border-gray-100 whitespace-nowrap text-xs font-semibold text-gray-800 text-right">${clmMd(ts.days)}</td>
            <td class="px-3 py-2 border-t border-gray-100 text-xs text-gray-600" title="${clmEsc(ts.description || '')}">${clmEsc((ts.description || '-').slice(0, 90))}</td>
        </tr>`).join('');
    updateClaimTotals();
}

function toggleAllClaimTimesheets(on) {
    document.querySelectorAll('.clm-ts').forEach(cb => { cb.checked = on; });
    updateClaimTotals();
}

function updateClaimTotals() {
    const boxes = [...document.querySelectorAll('.clm-ts')];
    const minutes = boxes.filter(cb => cb.checked).reduce((sum, cb) => sum + Number(cb.dataset.minutes || 0), 0);
    document.getElementById('clmTotalDays').textContent = clmMd(minutes / 480);

    const all = document.getElementById('clmSelectAll');
    if (all) all.checked = boxes.length > 0 && boxes.every(cb => cb.checked);
}

async function submitClaim(e) {
    e.preventDefault();
    const btn = document.getElementById('clmSubmitBtn');
    const errEl = document.getElementById('clmMdError');
    errEl.classList.add('hidden');

    const t = selectedClaimTicket();
    const ids = [...document.querySelectorAll('.clm-ts:checked')].map(cb => Number(cb.value));
    const md = parseFloat(document.getElementById('clmMd').value);

    const fail = msg => showNotification(msg, 'error');
    if (!t) return fail('Please select a ticket.');
    if (!ids.length) return fail('Select at least one timesheet to claim.');
    if (!(md > 0)) return fail('MD Consumed must be greater than 0.');
    if (t.remaining != null && md > t.remaining + 1e-9) {
        errEl.textContent = `MD Consumed (${clmMd(md)}) is higher than the remaining quota (${clmMd(t.remaining)}).`;
        errEl.classList.remove('hidden');
        return;
    }

    btn.disabled = true;
    btn.textContent = 'Submitting…';
    const { ok, json } = await clmFetch('/api/mandays-claims', {
        method: 'POST',
        body: JSON.stringify({
            ticket_id: t.ticket_id,
            timesheet_ids: ids,
            md_consumed: md,
            notes: document.getElementById('clmNotes').value.trim() || null,
        }),
    });

    if (!ok) {
        btn.disabled = false;
        btn.textContent = 'Submit Claim';
        fail(clmMessage(json, 'Failed to submit the claim'));
        return;
    }

    showNotification(json.message || 'Claim submitted.', 'success');
    closeClaimModal();
    await loadClaims();
}

// ── Detail, approve, reject ─────────────────────────────────────────────

function openClaimDetail(id) {
    const c = claims.find(x => Number(x.id) === Number(id));
    const modal = document.getElementById('claimDetailModal');
    if (!c || !modal) return;
    currentClaim = c;

    document.getElementById('cdTitle').textContent = `CLM-${c.id}`;
    document.getElementById('cdStatus').innerHTML = clmPill(c.status);
    document.getElementById('cdSubtitle').textContent = `${c.employee_name} - Ticket ${c.ticket_number}`;

    const fact = (label, value) => `<div class="bg-gray-50 rounded-lg border border-gray-200 p-2.5">
        <p class="text-xs font-semibold text-gray-400 mb-0.5">${label}</p>
        <p class="text-xs font-semibold text-gray-700">${value}</p></div>`;
    const facts = [
        fact('Submit Date', clmDate(c.submit_date)),
        fact('Customer', clmEsc(c.customer_name || '-')),
        fact('Quota MD', c.quota == null ? '-' : clmMd(c.quota)),
        fact('Remaining', c.remaining == null ? '-' : clmMd(c.remaining)),
        fact('MD Consumed', clmMd(c.md_consumed)),
        fact('Total Days Selected', clmMd(c.total_days)),
    ];
    if (c.status === 'approved') {
        facts.push(fact('Approved by', clmEsc(c.approver_name || '-')));
        facts.push(fact('Approved at', clmEsc(c.approved_at || '-')));
    }
    document.getElementById('cdFacts').innerHTML = facts.join('');

    document.getElementById('cdNotesBox').classList.toggle('hidden', !c.notes);
    document.getElementById('cdNotes').textContent = c.notes || '';

    const rejected = c.status === 'rejected' && c.rejection_reason;
    document.getElementById('cdRejectBox').classList.toggle('hidden', !rejected);
    document.getElementById('cdRejectReason').textContent = c.rejection_reason || '';

    document.getElementById('cdTsBody').innerHTML = (c.timesheets || []).map(ts => `
        <tr>
            <td class="px-3 py-2 border-t border-gray-100 whitespace-nowrap text-xs text-gray-700">${clmDate(ts.activity_date)}</td>
            <td class="px-3 py-2 border-t border-gray-100 whitespace-nowrap text-xs text-gray-700">${clmEsc(ts.start_time)} - ${clmEsc(ts.end_time)}</td>
            <td class="px-3 py-2 border-t border-gray-100 whitespace-nowrap text-xs text-gray-700">${clmHm(ts.duration_minutes)}</td>
            <td class="px-3 py-2 border-t border-gray-100 whitespace-nowrap text-xs font-semibold text-gray-800 text-right">${clmMd(ts.days)}</td>
            <td class="px-3 py-2 border-t border-gray-100 text-xs text-gray-600">${clmEsc(ts.description || '-')}</td>
        </tr>`).join('') || '<tr><td colspan="5" class="px-3 py-6 text-center text-xs text-gray-400">No timesheets.</td></tr>';

    // Approve and Reject: only for approvers, only while the claim waits.
    const canDecide = window.claimIsApprover && c.status === 'submitted';
    const footer = document.getElementById('cdFooter');
    footer.classList.toggle('hidden', !canDecide);
    footer.classList.toggle('flex', canDecide);
    resetRejectForm();

    modal.classList.remove('hidden');
    modal.classList.add('flex');
    document.body.style.overflow = 'hidden';
}

function closeClaimDetail() {
    const modal = document.getElementById('claimDetailModal');
    if (!modal) return;
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    document.body.style.overflow = 'auto';
    currentClaim = null;
}

function resetRejectForm() {
    document.getElementById('cdRejectForm').classList.add('hidden');
    document.getElementById('cdReason').value = '';
    document.getElementById('cdConfirmRejectBtn').classList.add('hidden');
    document.getElementById('cdRejectBtn').classList.remove('hidden');
    document.getElementById('cdApproveBtn').classList.remove('hidden');
}

function startRejectClaim() {
    document.getElementById('cdRejectForm').classList.remove('hidden');
    document.getElementById('cdConfirmRejectBtn').classList.remove('hidden');
    document.getElementById('cdRejectBtn').classList.add('hidden');
    document.getElementById('cdApproveBtn').classList.add('hidden');
    document.getElementById('cdReason').focus();
}

async function decideClaim(path, body) {
    if (!currentClaim) return;
    const buttons = ['cdApproveBtn', 'cdConfirmRejectBtn', 'cdRejectBtn'].map(id => document.getElementById(id));
    buttons.forEach(b => { b.disabled = true; });

    const { ok, json } = await clmFetch(`/api/mandays-claims/${currentClaim.id}/${path}`, {
        method: 'POST',
        body: body ? JSON.stringify(body) : undefined,
    });

    buttons.forEach(b => { b.disabled = false; });
    if (!ok) {
        showNotification(clmMessage(json, 'The claim could not be updated'), 'error');
        return;
    }
    showNotification(json.message || 'Done.', 'success');
    closeClaimDetail();
    await loadClaims();
}

function approveClaim() {
    decideClaim('approve');
}

function confirmRejectClaim() {
    const reason = document.getElementById('cdReason').value.trim();
    if (!reason) {
        showNotification('Please enter a reason for the rejection.', 'error');
        return;
    }
    decideClaim('reject', { rejection_reason: reason });
}

document.addEventListener('DOMContentLoaded', loadClaims);
