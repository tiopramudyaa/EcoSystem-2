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

// MD claimed beyond the hours of the selected timesheets: worth a look before approving.
// Only a claim that still waits is flagged, a decided one cannot change any more.
const clmOver = c => c.status === 'submitted' && Number(c.md_consumed) > Number(c.total_days) + 1e-9;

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
    clmSelected.clear();
    fillClaimPeriodOptions();
    fillClaimPeopleOptions();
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
    setCustomDropdownValue('clmColStatus', status);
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

// ── Table header: filters and sorting, laid out like the Ticket list ─────

const CLM_CHEVRON    = '<svg class="w-3.5 h-3.5 text-gray-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>';
const CLM_DD_CHEVRON = '<svg class="custom-dd-arrow w-3.5 h-3.5 text-gray-500 transition-all duration-200 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>';
const clmFunnel      = id => `<svg id="${id}" class="w-3.5 h-3.5 text-gray-300 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 011 1v1.586a1 1 0 01-.293.707l-4.121 4.121A1 1 0 0012 12.121V15.5l-4 1.5v-4.879a1 1 0 00-.293-.707L3.586 7.293A1 1 0 013.293 6.586L3 5z" clip-rule="evenodd"/></svg>`;

const CLM_TH     = 'p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50';
const CLM_LABEL  = 'text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap';
const CLM_BTN    = 'w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors';
// Fixed, placed under its header button when opened: the table scrolls sideways, which would clip an absolute panel.
const CLM_PANEL  = 'clm-panel hidden fixed bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] p-3';
const CLM_INPUT  = 'w-full px-3 py-2 border border-gray-300 rounded-md text-sm font-normal text-gray-700 focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400';
const CLM_SORTBT = 'flex-1 flex items-center justify-center gap-1 px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50 transition-colors';
const CLM_DDITEM = 'custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50';
const CLM_SMALL  = 'block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1';

// Sort arrow shown in every sortable header; clicking it flips the direction.
const clmSortIcon = key => `<span id="clmSort_${key}" onclick="event.stopPropagation(); sortClaims('${key}')" title="Click to sort (ascending, then descending)" class="cursor-pointer text-[10px] text-gray-300 font-bold shrink-0 ml-auto hover:text-red-500 transition-colors">⇅</span>`;

const clmSortBlock = key => `
    <div class="border-t border-gray-100 mt-3 pt-3">
        <label class="${CLM_SMALL} mb-2">Sort</label>
        <div class="flex gap-2">
            <button type="button" onclick="sortClaims('${key}', 'asc')" class="${CLM_SORTBT}">↑ Ascending</button>
            <button type="button" onclick="sortClaims('${key}', 'desc')" class="${CLM_SORTBT}">↓ Descending</button>
        </div>
    </div>`;

// Column with a text filter panel (search box, sort, clear).
function clmTextTh(key, label, inputId, hint, minWidth) {
    return `<th class="${CLM_TH}" style="min-width:${minWidth}px; position:relative;">
        <button type="button" onclick="toggleClmPanel(event, '${key}')" class="${CLM_BTN}">
            <span class="${CLM_LABEL}">${label}</span>${CLM_CHEVRON}${clmFunnel('clmIcon_' + key)}${clmSortIcon(key)}
        </button>
        <div id="clmPanel_${key}" class="${CLM_PANEL}" style="min-width:220px;">
            <label class="${CLM_SMALL}">Search ${hint.label}</label>
            <input type="text" id="${inputId}" placeholder="${hint.placeholder}" oninput="renderClaims()" class="${CLM_INPUT}">
            ${clmSortBlock(key)}
            <div class="flex justify-end mt-2">
                <button type="button" onclick="clearClmFilter('${inputId}')" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
            </div>
        </div>
    </th>`;
}

function clmDateTh() {
    return `<th class="${CLM_TH}" style="min-width:140px; position:relative;">
        <button type="button" onclick="toggleClmPanel(event, 'submit_date')" class="${CLM_BTN}">
            <span class="${CLM_LABEL}">Submit Date</span>${CLM_CHEVRON}${clmFunnel('clmIcon_submit_date')}${clmSortIcon('submit_date')}
        </button>
        <div id="clmPanel_submit_date" class="${CLM_PANEL}" style="min-width:240px;">
            <div class="space-y-2">
                <div>
                    <label class="${CLM_SMALL}">From</label>
                    <input type="date" id="clmColFrom" oninput="renderClaims()" class="${CLM_INPUT}">
                </div>
                <div>
                    <label class="${CLM_SMALL}">To</label>
                    <input type="date" id="clmColTo" oninput="renderClaims()" class="${CLM_INPUT}">
                </div>
            </div>
            ${clmSortBlock('submit_date')}
            <div class="flex justify-end mt-2">
                <button type="button" onclick="clearClmFilter('clmColFrom', 'clmColTo')" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
            </div>
        </div>
    </th>`;
}

// Number column: no filter, a click sorts (ascending first, then flips).
function clmNumTh(key, label, minWidth) {
    return `<th class="${CLM_TH}" style="min-width:${minWidth}px;">
        <button type="button" onclick="sortClaims('${key}')" class="${CLM_BTN}" title="Sort by ${label}">
            <span class="${CLM_LABEL}">${label}</span>${clmSortIcon(key)}
        </button>
    </th>`;
}

// Column with a list of choices (Period, Status), same dropdown as the other lists.
function clmDropdownTh(label, ddId, hiddenId, onchange, items, minWidth, searchPlaceholder, sortKey) {
    const searchable = searchPlaceholder ? `data-searchable="true" data-search-placeholder="${searchPlaceholder}"` : 'data-searchable="false"';
    return `<th class="${CLM_TH}" style="min-width:${minWidth}px;">
        <div class="custom-dd relative w-full" id="${ddId}" data-fixed="true" ${searchable} data-onchange="${onchange}">
            <button type="button" class="custom-dd-btn ${CLM_BTN}">
                <span class="${CLM_LABEL}">${label}</span>${CLM_DD_CHEVRON}${sortKey ? clmSortIcon(sortKey) : ''}
            </button>
            <input type="hidden" id="${hiddenId}" value="">
            <div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] py-1.5 overflow-y-auto" style="max-height:240px;min-width:140px;">${items}</div>
        </div>
    </th>`;
}

function renderClaimHead() {
    const head = document.getElementById('clmHead');
    if (!head) return;

    const allItem = `<button type="button" class="${CLM_DDITEM}" data-value="">All</button>`;
    const statusItems = [['', 'All'], ['submitted', 'Submitted'], ['approved', 'Approved'], ['rejected', 'Rejected']]
        .map(([value, text]) => `<button type="button" class="${CLM_DDITEM}" data-value="${value}">${text}</button>`).join('');

    head.innerHTML = '<tr>'
        + (window.claimIsApprover ? `<th class="${CLM_TH}" style="min-width:36px;"><span class="flex items-center px-3 py-2.5"><input type="checkbox" id="clmSelectAllRows" class="w-4 h-4 rounded border-gray-300" title="Select all claims waiting for a decision" onchange="toggleAllClaimRows(this.checked)"></span></th>` : '')
        + clmTextTh('id', 'Claim', 'clmColClaim', { label: 'claim', placeholder: 'e.g. CLM-1609' }, 120)
        + clmDateTh()
        + (window.claimIsApprover ? clmDropdownTh('Name', 'ddClmName', 'clmColName', 'renderClaims', allItem, 160, 'Search name...', 'employee_name') : '')
        + clmTextTh('ticket_number', 'Ticket', 'clmColTicket', { label: 'ticket number', placeholder: 'e.g. 26100311' }, 130)
        + clmDropdownTh('Customer', 'ddClmCustomer', 'clmColCustomer', 'renderClaims', allItem, 150, 'Search customer...', 'customer_name')
        + clmNumTh('quota', 'Quota MD', 100)
        + clmNumTh('remaining', 'Remaining', 100)
        + clmNumTh('md_consumed', 'MD Consumed', 120)
        + clmNumTh('total_days', 'Total Days Selected', 150)
        + clmDropdownTh('Period', 'ddClmPeriod', 'clmColPeriod', 'renderClaims', `<button type="button" class="${CLM_DDITEM}" data-value="">All</button>`, 110)
        + clmDropdownTh('Status', 'ddClmStatus', 'clmColStatus', 'onClaimStatusDd', statusItems, 120)
        + '</tr>';

    if (typeof initCustomDropdowns === 'function') initCustomDropdowns(head);
}

// ── Filters ─────────────────────────────────────────────────────────────

const clmPeriodKey   = c => (c.period_year != null && c.period_month != null) ? `${c.period_year}-${c.period_month}` : '';
const clmPeriodLabel = (y, m) => `${String(m).padStart(2, '0')}/${y}`;
const clmVal         = id => (document.getElementById(id)?.value || '').trim();

// The Period choices come from the loaded claims, newest first; the choice survives a reload.
function fillClaimPeriodOptions() {
    const hidden = document.getElementById('clmColPeriod');
    const dd = hidden?.closest('.custom-dd');
    const panel = dd?.querySelector('.custom-dd-panel') || dd?._ddPanel;
    if (!panel) return;

    const periods = new Map();
    claims.forEach(c => { if (clmPeriodKey(c)) periods.set(clmPeriodKey(c), [c.period_year, c.period_month]); });
    const sorted = [...periods.entries()].sort((a, b) => (b[1][0] - a[1][0]) || (b[1][1] - a[1][1]));

    const keep = hidden.value;
    panel.innerHTML = `<button type="button" class="${CLM_DDITEM}" data-value="">All</button>`
        + sorted.map(([key, [y, m]]) => `<button type="button" class="${CLM_DDITEM}" data-value="${key}">${clmPeriodLabel(y, m)}</button>`).join('');
    setCustomDropdownValue('clmColPeriod', sorted.some(([key]) => key === keep) ? keep : '');
    if (typeof _ddAria === 'function') _ddAria(dd, dd.querySelector('.custom-dd-btn'), panel);
}

// Fills a header dropdown with the distinct values found in the loaded claims. Only the
// items are replaced, the search box the dropdown injected for itself stays.
function fillClaimDropdown(hiddenId, values) {
    const hidden = document.getElementById(hiddenId);
    const dd = hidden?.closest('.custom-dd');
    const panel = dd?._ddPanel || dd?.querySelector('.custom-dd-panel');
    if (!panel) return;

    const keep = hidden.value;
    panel.querySelectorAll('.custom-dd-item').forEach(el => el.remove());
    const fragment = document.createDocumentFragment();
    [['', 'All'], ...values.map(v => [v, v])].forEach(([value, text]) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = CLM_DDITEM;
        btn.dataset.value = value;
        btn.textContent = text;
        fragment.appendChild(btn);
    });
    panel.insertBefore(fragment, panel._ddEmpty || null);
    setCustomDropdownValue(hiddenId, values.includes(keep) ? keep : '');
    if (typeof _ddAria === 'function') _ddAria(dd, dd.querySelector('.custom-dd-btn'), panel);
}

function fillClaimPeopleOptions() {
    const distinct = key => [...new Set(claims.map(c => c[key]).filter(Boolean))].sort((a, b) => a.localeCompare(b));
    if (window.claimIsApprover) fillClaimDropdown('clmColName', distinct('employee_name'));
    fillClaimDropdown('clmColCustomer', distinct('customer_name'));
}

// The claims the table shows: status card plus the column filters.
function filteredClaims() {
    const claimNo  = clmVal('clmColClaim').toLowerCase().replace(/^clm-?/, '');
    const person   = clmVal('clmColName').toLowerCase();
    const ticket   = clmVal('clmColTicket').toLowerCase();
    const customer = clmVal('clmColCustomer').toLowerCase();
    const period   = clmVal('clmColPeriod');
    const from     = clmVal('clmColFrom');
    const to       = clmVal('clmColTo');
    const has      = (value, term) => String(value ?? '').toLowerCase().includes(term);

    return claims.filter(c => {
        if (claimFilter && c.status !== claimFilter) return false;
        if (claimNo && !has(c.id, claimNo)) return false;
        if (person && String(c.employee_name ?? '').toLowerCase() !== person) return false;
        if (ticket && !has(c.ticket_number, ticket)) return false;
        if (customer && String(c.customer_name ?? '').toLowerCase() !== customer) return false;
        if (period && clmPeriodKey(c) !== period) return false;
        if (from && (!c.submit_date || c.submit_date < from)) return false;
        if (to && (!c.submit_date || c.submit_date > to)) return false;
        return true;
    });
}

function onClaimStatusDd() {
    filterClaims(clmVal('clmColStatus'));
}

function clearClmFilter(...ids) {
    ids.forEach(id => { const el = document.getElementById(id); if (el) el.value = ''; });
    renderClaims();
}

// ── Sorting ─────────────────────────────────────────────────────────────

let clmSort = { key: 'id', dir: 'desc' };   // newest claim first, as the list always came

const CLM_VALUE = {
    id:            c => c.id,
    submit_date:   c => c.submit_date || null,
    employee_name: c => (c.employee_name || '').toLowerCase() || null,
    ticket_number: c => String(c.ticket_number || '') || null,
    customer_name: c => (c.customer_name || '').toLowerCase() || null,
    quota:         c => c.quota,
    remaining:     c => c.remaining,
    md_consumed:   c => c.md_consumed,
    total_days:    c => c.total_days,
};

// Blank values go last whichever way the column is sorted; ties keep the newest claim first.
function sortedClaims(rows) {
    const get = CLM_VALUE[clmSort.key] || CLM_VALUE.id;
    const sign = clmSort.dir === 'asc' ? 1 : -1;

    return [...rows].sort((a, b) => {
        const va = get(a), vb = get(b);
        const blankA = va === null || va === undefined, blankB = vb === null || vb === undefined;
        if (blankA !== blankB) return blankA ? 1 : -1;
        if (!blankA) {
            const cmp = typeof va === 'number' && typeof vb === 'number'
                ? va - vb
                : String(va).localeCompare(String(vb), undefined, { numeric: true });
            if (cmp !== 0) return cmp * sign;
        }
        return b.id - a.id;
    });
}

function sortClaims(key, dir) {
    if (dir) {
        clmSort = { key, dir };
    } else if (clmSort.key === key) {
        clmSort.dir = clmSort.dir === 'asc' ? 'desc' : 'asc';
    } else {
        clmSort = { key, dir: 'asc' };
    }
    closeClmPanels();
    renderClaims();
}

// ── Header panels and indicators ────────────────────────────────────────

function toggleClmPanel(event, key) {
    event.stopPropagation();
    const panel = document.getElementById('clmPanel_' + key);
    if (!panel) return;
    const wasHidden = panel.classList.contains('hidden');
    closeClmPanels();
    if (typeof _closeAllDropdowns === 'function') _closeAllDropdowns();
    if (wasHidden) {
        const rect = event.currentTarget.getBoundingClientRect();
        panel.style.top = (rect.bottom + 4) + 'px';
        panel.style.left = Math.max(8, Math.min(rect.left, window.innerWidth - 260)) + 'px';
        panel.classList.remove('hidden');
        const input = panel.querySelector('input');
        if (input) setTimeout(() => input.focus(), 30);
    }
}

function closeClmPanels() {
    document.querySelectorAll('.clm-panel').forEach(p => p.classList.add('hidden'));
}

document.addEventListener('click', e => {
    if (!e.target.closest('.clm-panel')) closeClmPanels();
});
// A fixed panel would stay behind when the page or the table scrolls.
window.addEventListener('scroll', e => { if (!e.target.closest?.('.clm-panel')) closeClmPanels(); }, true);
window.addEventListener('resize', closeClmPanels);

// Red arrow on the sorted column, red funnel on a column that is filtering.
function updateClaimHeader() {
    Object.keys(CLM_VALUE).forEach(key => {
        const icon = document.getElementById('clmSort_' + key);
        if (!icon) return;
        const on = clmSort.key === key;
        icon.textContent = on ? (clmSort.dir === 'asc' ? '↑' : '↓') : '⇅';
        icon.classList.toggle('text-red-500', on);
        icon.classList.toggle('text-gray-300', !on);
    });

    const funnels = {
        id: ['clmColClaim'], submit_date: ['clmColFrom', 'clmColTo'], employee_name: ['clmColName'],
        ticket_number: ['clmColTicket'], customer_name: ['clmColCustomer'],
    };
    Object.entries(funnels).forEach(([key, ids]) => {
        const icon = document.getElementById('clmIcon_' + key);
        if (!icon) return;
        const active = ids.some(id => clmVal(id) !== '');
        icon.classList.toggle('text-red-500', active);
        icon.classList.toggle('text-gray-300', !active);
    });
}

// ── Selection ───────────────────────────────────────────────────────────

const clmSelected = new Set();

function toggleClaimRow(id, on) {
    on ? clmSelected.add(Number(id)) : clmSelected.delete(Number(id));
    updateClaimSelection();
}

// Only a claim that is still waiting for a decision can be ticked, and only by a Head.
const clmPickable = c => !!window.claimIsApprover && c.status === 'submitted';

function toggleAllClaimRows(on) {
    filteredClaims().filter(clmPickable).forEach(c => { on ? clmSelected.add(c.id) : clmSelected.delete(c.id); });
    document.querySelectorAll('.clm-row').forEach(cb => { cb.checked = on; });
    updateClaimSelection();
}

function clearClaimSelection() {
    clmSelected.clear();
    document.querySelectorAll('.clm-row').forEach(cb => { cb.checked = false; });
    updateClaimSelection();
}

function selectedClaims() {
    return claims.filter(c => clmSelected.has(c.id));
}

// Bulk bar, Select all box and the Export button follow the ticked rows.
function updateClaimSelection() {
    const shown   = filteredClaims();
    const picked  = selectedClaims();
    const waiting = picked.filter(c => c.status === 'submitted').length;

    document.getElementById('clmSelCount').textContent = picked.length;
    const pickedMd = clmMd(picked.reduce((total, c) => total + Number(c.md_consumed || 0), 0));
    document.getElementById('clmSelWaiting').textContent = window.claimIsApprover ? ` (${waiting} waiting for a decision, ${pickedMd} MD)` : '';
    const bar = document.getElementById('clmBulkBar');
    bar.classList.toggle('hidden', picked.length === 0);
    bar.classList.toggle('flex', picked.length > 0);

    ['clmBulkApproveBtn', 'clmBulkRejectBtn'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.disabled = waiting === 0;
    });

    const all = document.getElementById('clmSelectAllRows');
    const pickable = shown.filter(clmPickable);
    if (all) all.checked = pickable.length > 0 && pickable.every(c => clmSelected.has(c.id));

    document.getElementById('clmExportLabel').textContent = picked.length ? `Export Selected (${picked.length})` : 'Export Claims';
}

function renderClaims() {
    const body = document.getElementById('clmBody');
    if (!body) return;

    const rows = sortedClaims(filteredClaims());

    // A filter change can hide ticked rows: they are no longer selected.
    const visible = new Set(rows.filter(clmPickable).map(c => c.id));
    [...clmSelected].forEach(id => { if (!visible.has(id)) clmSelected.delete(id); });

    const cols = window.claimIsApprover ? 12 : 10;
    if (!rows.length) {
        body.innerHTML = `<tr><td colspan="${cols}" class="px-3 py-10 text-center text-sm text-gray-400">No claims to show.</td></tr>`;
        updateClaimHeader();
        updateClaimSelection();
        renderClaimSummary(rows);
        return;
    }

    body.innerHTML = rows.map(c => `
        <tr class="hover:bg-purple-50/30 transition-colors cursor-pointer" onclick="openClaimDetail(${c.id})">
            ${window.claimIsApprover ? `<td class="px-3 py-2.5 border-b border-gray-100" onclick="event.stopPropagation()">${clmPickable(c)
                ? `<input type="checkbox" class="clm-row w-4 h-4 rounded border-gray-300" value="${c.id}" ${clmSelected.has(c.id) ? 'checked' : ''} onchange="toggleClaimRow(${c.id}, this.checked)">`
                : `<span class="text-gray-300"><i class="fas fa-lock text-xs" title="Already ${c.status}"></i></span>`}</td>` : ''}
            <td class="px-3 py-2.5 border-b border-gray-100 whitespace-nowrap text-xs font-semibold text-purple-700">CLM-${c.id}</td>
            <td class="px-3 py-2.5 border-b border-gray-100 whitespace-nowrap text-xs text-gray-700">${clmDate(c.submit_date)}</td>
            ${window.claimIsApprover ? `<td class="px-3 py-2.5 border-b border-gray-100 text-xs text-gray-800 font-medium">${clmEsc(c.employee_name)}</td>` : ''}
            <td class="px-3 py-2.5 border-b border-gray-100 whitespace-nowrap text-xs font-semibold text-purple-700">
                <a href="/ticket/${c.ticket_id}" onclick="event.stopPropagation()" class="hover:underline">${clmEsc(c.ticket_number)}</a>
            </td>
            <td class="px-3 py-2.5 border-b border-gray-100 text-xs text-gray-700">${clmEsc(c.customer_name || '-')}</td>
            <td class="px-3 py-2.5 border-b border-gray-100 text-xs text-gray-700 text-right">${c.quota == null ? '-' : clmMd(c.quota)}</td>
            <td class="px-3 py-2.5 border-b border-gray-100 text-xs text-right ${c.remaining != null && c.remaining < 0 ? 'text-red-600 font-semibold' : 'text-gray-700'}">${c.remaining == null ? '-' : clmMd(c.remaining)}</td>
            <td class="px-3 py-2.5 border-b border-gray-100 text-xs font-semibold text-gray-800 text-right whitespace-nowrap">${clmOver(c) ? `<i class="fas fa-triangle-exclamation text-yellow-600 mr-1" title="MD Consumed is higher than the Total Days Selected"></i>` : ''}${clmMd(c.md_consumed)}</td>
            <td class="px-3 py-2.5 border-b border-gray-100 text-xs text-gray-700 text-right">${clmMd(c.total_days)}</td>
            <td class="px-3 py-2.5 border-b border-gray-100 whitespace-nowrap text-xs text-gray-700">${clmPeriodKey(c) ? clmPeriodLabel(c.period_year, c.period_month) : '-'}</td>
            <td class="px-3 py-2.5 border-b border-gray-100 whitespace-nowrap">${clmPill(c.status)}</td>
        </tr>`).join('');
    updateClaimHeader();
    updateClaimSelection();
    renderClaimSummary(rows);
}

// MD totals of the rows in view, for the recap. A rejected claim consumes nothing.
function renderClaimSummary(rows) {
    const box = document.getElementById('clmSummary');
    if (!box) return;
    const sum = (list, key) => clmMd(list.reduce((total, c) => total + Number(c[key] || 0), 0));
    const of = status => rows.filter(c => c.status === status);
    const live = rows.filter(c => c.status !== 'rejected');
    const item = (label, value) => `<span>${label} <strong class="text-gray-800">${value}</strong></span>`;

    box.innerHTML = item('Claims shown', rows.length)
        + item('Total MD Consumed', sum(live, 'md_consumed'))
        + item('Approved', sum(of('approved'), 'md_consumed'))
        + item('Waiting', sum(of('submitted'), 'md_consumed'))
        + item('Rejected (not counted)', sum(of('rejected'), 'md_consumed'))
        + item('Total Days Selected', sum(live, 'total_days'));
}

// ── Bulk approve / reject ───────────────────────────────────────────────

let clmBulkMode = null;   // 'approve' | 'reject'

function openClaimBulk(mode) {
    const waiting = selectedClaims().filter(c => c.status === 'submitted');
    if (!waiting.length) {
        showNotification('Select at least one claim that is waiting for a decision.', 'error');
        return;
    }
    clmBulkMode = mode;
    const skipped = selectedClaims().length - waiting.length;
    const n = `${waiting.length} claim${waiting.length === 1 ? '' : 's'}`;

    document.getElementById('clmBulkTitle').textContent = mode === 'approve' ? 'Approve claims' : 'Reject claims';
    document.getElementById('clmBulkText').textContent = (mode === 'approve' ? `Approve ${n}?` : `Reject ${n}?`)
        + (skipped ? ` ${skipped} selected claim${skipped === 1 ? ' is' : 's are'} not waiting and will be left as they are.` : '');
    const over = waiting.filter(clmOver).length;
    if (mode === 'approve' && over) {
        document.getElementById('clmBulkText').textContent += ` Check first: ${over} of them claim more MD than the days selected.`;
    }
    document.getElementById('clmBulkReasonBox').classList.toggle('hidden', mode !== 'reject');
    document.getElementById('clmBulkReason').value = '';
    const result = document.getElementById('clmBulkResult');
    result.textContent = '';
    result.classList.add('hidden');
    const btn = document.getElementById('clmBulkConfirm');
    btn.disabled = false;
    btn.classList.remove('hidden');
    btn.textContent = mode === 'approve' ? 'Approve' : 'Reject';

    const modal = document.getElementById('clmBulkModal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
}

function closeClaimBulk() {
    const modal = document.getElementById('clmBulkModal');
    if (!modal) return;
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    clmBulkMode = null;
}

// One request per claim, so each claim is checked on its own (quota, status) like a single decision.
async function confirmClaimBulk() {
    const mode = clmBulkMode;
    if (!mode) return;

    const reason = document.getElementById('clmBulkReason').value.trim();
    if (mode === 'reject' && !reason) {
        showNotification('Please enter a reason for the rejection.', 'error');
        return;
    }

    const btn = document.getElementById('clmBulkConfirm');
    btn.disabled = true;
    btn.textContent = 'Working…';

    const targets = selectedClaims().filter(c => c.status === 'submitted');
    const failed = [];
    let done = 0;
    for (const c of targets) {
        const { ok, json } = await clmFetch(`/api/mandays-claims/${c.id}/${mode}`, {
            method: 'POST',
            body: mode === 'reject' ? JSON.stringify({ rejection_reason: reason }) : undefined,
        });
        if (ok) done++;
        else failed.push(`CLM-${c.id}: ${clmMessage(json, 'could not be updated')}`);
    }

    await loadClaims();

    const verb = mode === 'approve' ? 'approved' : 'rejected';
    if (!failed.length) {
        closeClaimBulk();
        showNotification(`${done} claim${done === 1 ? '' : 's'} ${verb}.`, 'success');
        return;
    }

    // Keep the window open so the reasons can be read; the claims that went through are already updated.
    const result = document.getElementById('clmBulkResult');
    result.textContent = `${done} ${verb}, ${failed.length} not ${verb}:\n` + failed.join('\n');
    result.classList.remove('hidden');
    document.getElementById('clmBulkReasonBox').classList.add('hidden');
    document.getElementById('clmBulkText').textContent = '';
    btn.classList.add('hidden');
    showNotification(`${failed.length} claim${failed.length === 1 ? '' : 's'} could not be ${verb}.`, 'error');
}

// ── Export ──────────────────────────────────────────────────────────────

// Ticked rows when there are any, otherwise every row the filters show.
function openClaimExport() {
    const rows = clmSelected.size ? selectedClaims() : filteredClaims();
    if (!rows.length) {
        showNotification('No claims to export for the current filters.', 'error');
        return;
    }
    ExportPicker.open({
        type: 'mandays_claim',
        title: 'Export Claim Mandays',
        onConfirm: cols => doClaimExport(rows.map(c => c.id), cols),
    });
}

async function doClaimExport(ids, cols) {
    const btn = document.getElementById('clmExportBtn');
    const original = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin text-xs"></i> Preparing…';

    try {
        const res = await fetch('/api/mandays-claims/export', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': clmCsrf() },
            body: JSON.stringify({ ids, cols: cols || [] }),
        });
        if (!res.ok) {
            let message = 'Export failed.';
            try { message = (await res.json()).message || message; } catch (e) { /* not JSON */ }
            throw new Error(message);
        }
        const blob = await res.blob();
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'CLAIM_MANDAYS_' + new Date().toLocaleDateString('id-ID').replace(/\//g, '') + '.xlsx';
        a.click();
        URL.revokeObjectURL(a.href);
        showNotification('Export downloaded.', 'success');
    } catch (e) {
        showNotification(e.message || 'Export failed.', 'error');
    } finally {
        btn.disabled = false;
        btn.innerHTML = original;
    }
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
    const period = json.meta?.period;
    document.getElementById('clmPeriod').textContent = period ? `Goes into period ${clmPeriodLabel(period.year, period.month)}` : '';

    const hint = document.getElementById('clmTicketHint');
    if (!claimable.length) {
        select.innerHTML = '<option value="">No Support timesheets yet</option>';
        hint.textContent = 'Log a Support timesheet first.';
        return;
    }
    hint.textContent = 'Every ticket with your Support timesheets is listed.';
    select.innerHTML = '<option value="">Select a Ticket</option>'
        + claimable.map(t => {
            const label = [t.ticket_number, t.customer_name, t.description].filter(Boolean).join(' - ');
            const none = t.claimable_count ? '' : ' (nothing left to claim)';
            return `<option value="${t.ticket_id}">${clmEsc(label.length > 110 ? label.slice(0, 107) + '...' : label)}${none}</option>`;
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
    rem.className = 'text-sm font-bold text-gray-700';
    const all = document.getElementById('clmSelectAll');
    all.checked = false;
    all.disabled = false;
    document.getElementById('clmTsCount').textContent = '';
    document.getElementById('clmTsBody').innerHTML = '<tr><td colspan="8" class="px-3 py-10 text-center text-xs text-gray-400">Select a ticket to see its timesheets.</td></tr>';
    document.getElementById('clmTotalDays').textContent = '0';
    updateClaimAfter();
}

// What would be left after this claim, and a note when the MD is above the days selected.
function updateClaimAfter() {
    const t = selectedClaimTicket();
    const md = parseFloat(document.getElementById('clmMd').value) || 0;
    const days = parseFloat(document.getElementById('clmTotalDays').textContent) || 0;

    const after = document.getElementById('clmAfter');
    if (!t || t.remaining == null) {
        after.textContent = '-';
        after.className = 'text-sm font-bold text-gray-700';
    } else {
        const left = t.remaining - md;
        after.textContent = clmMd(left);
        after.className = `text-sm font-bold ${left < 0 ? 'text-red-600' : 'text-gray-700'}`;
    }

    const warn = document.getElementById('clmMdWarn');
    const over = days > 0 && md > days + 1e-9;
    warn.textContent = over ? `MD Consumed is higher than the Total Days Selected (${clmMd(days)}). Explain why in Notes.` : '';
    warn.classList.toggle('hidden', !over);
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
        rem.className = `text-sm font-bold ${t.remaining <= 0 ? 'text-red-600' : 'text-green-600'}`;
    }

    document.getElementById('clmTsBody').innerHTML = t.timesheets.map(clmPickRow).join('');
    document.getElementById('clmTsCount').textContent = `${t.claimable_count} of ${t.timesheets.length} can be claimed`;
    document.getElementById('clmSelectAll').disabled = !t.claimable_count;
    updateClaimTotals();
}

// What holds a timesheet that cannot be ticked: the claim it is in, or else its own status.
function clmLockLabel(ts) {
    if (ts.claim_id) return `CLM-${ts.claim_id} ${clmPill(ts.claim_status)}`;
    if (ts.status === 'rejected') return `${clmPill('rejected')} edit it in Timesheets first`;
    return clmPill(ts.status);
}

// One row of the New Claim list. A locked entry is greyed out, with a lock instead of the box.
function clmPickRow(ts, i) {
    const cell = 'px-3 py-3 border-t border-gray-200 text-xs align-top';
    const text = ts.claimable ? 'text-gray-700' : 'text-gray-400';
    const pick = ts.claimable
        ? `<input type="checkbox" class="clm-ts w-4 h-4 rounded border-gray-300" value="${ts.id}" data-minutes="${ts.duration_minutes}" onchange="updateClaimTotals()">`
        : '<i class="fas fa-lock text-xs text-gray-400" title="Already claimed or not claimable"></i>';

    return `
        <tr class="${ts.claimable ? 'hover:bg-gray-50' : 'bg-gray-100'}">
            <td class="${cell}">${pick}</td>
            <td class="${cell} text-right text-gray-400">${i + 1}</td>
            <td class="${cell} ${text} whitespace-nowrap">${clmDate(ts.activity_date)}</td>
            <td class="${cell} ${text} whitespace-nowrap">${clmEsc(ts.start_time)} - ${clmEsc(ts.end_time)}</td>
            <td class="${cell} ${text} whitespace-nowrap">${clmHm(ts.duration_minutes)}</td>
            <td class="${cell} ${text} whitespace-nowrap font-semibold text-right">${clmMd(ts.days)}</td>
            <td class="${cell} ${text} min-w-[220px]">${clmEsc(ts.description || '-')}</td>
            <td class="${cell} text-gray-500 whitespace-nowrap">${ts.claimable ? 'Not claimed' : clmLockLabel(ts)}</td>
        </tr>`;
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
    updateClaimAfter();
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

    const facts = [
        clmFact('Submit Date', clmDate(c.submit_date)),
        clmFact('Submitted At', clmEsc(c.created_at || '-')),
        clmFact('Period', clmPeriodKey(c) ? clmPeriodLabel(c.period_year, c.period_month) : '-'),
        clmFact('Customer', clmEsc(c.customer_name || '-')),
        clmFact('MD Consumed', clmMd(c.md_consumed)),
        clmFact('Total Days Selected', clmMd(c.total_days)),
    ];
    if (c.status === 'approved') {
        facts.push(clmFact('Approved by', clmEsc(c.approver_name || '-')));
        facts.push(clmFact('Approved at', clmEsc(c.approved_at || '-')));
    }
    // Six facts fit one row on a wide screen; an approved claim has eight, so two rows of four.
    const factGrid = document.getElementById('cdFacts');
    factGrid.className = `grid grid-cols-2 gap-3 ${facts.length > 6 ? 'md:grid-cols-4' : 'md:grid-cols-3 lg:grid-cols-6'}`;
    factGrid.innerHTML = facts.join('');

    const flag = document.getElementById('cdFlag');
    flag.classList.toggle('hidden', !clmOver(c));
    flag.textContent = clmOver(c)
        ? `MD Consumed (${clmMd(c.md_consumed)}) is ${clmMd(c.md_consumed - c.total_days)} higher than the Total Days Selected (${clmMd(c.total_days)}). Check the notes before approving.`
        : '';

    document.getElementById('cdNotesBox').classList.toggle('hidden', !c.notes);
    document.getElementById('cdNotes').textContent = c.notes || '';

    const rejected = c.status === 'rejected' && c.rejection_reason;
    document.getElementById('cdRejectBox').classList.toggle('hidden', !rejected);
    document.getElementById('cdRejectReason').textContent = c.rejection_reason || '';

    // Shown at once from the list; ticket, quota, places and history follow from the server.
    renderClaimTicket(c, null);
    renderClaimQuota(null);
    renderClaimEntries(c.timesheets || [], null);
    renderClaimHistory(null);
    loadClaimExtras(c.id);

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

const clmFact = (label, value) => `<div class="bg-gray-50 rounded-lg border border-gray-200 p-2.5">
    <p class="text-xs font-semibold text-gray-400 mb-0.5">${label}</p>
    <p class="text-xs font-semibold text-gray-700">${value}</p></div>`;

async function loadClaimExtras(id) {
    const { ok, json } = await clmFetch(`/api/mandays-claims/${id}`);
    if (Number(currentClaim?.id) !== Number(id)) return;   // another claim was opened meanwhile
    const detail = json?.data?.detail;
    if (!ok || !detail) {
        showNotification(clmMessage(json, 'Failed to load the claim details'), 'error');
        return;
    }
    renderClaimTicket(currentClaim, detail.ticket);
    renderClaimQuota(detail.quota);
    renderClaimEntries(detail.timesheets, true);
    renderClaimHistory(detail.history);
}

function renderClaimTicket(c, ticket) {
    const tag = text => text ? `<span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-600">${clmEsc(text)}</span>` : '';
    document.getElementById('cdTicket').innerHTML = `
        <div class="flex flex-wrap items-center gap-2 mb-1">
            <a href="/ticket/${c.ticket_id}" target="_blank" rel="noopener" class="text-sm font-bold text-purple-700 hover:underline">Ticket ${clmEsc(c.ticket_number)}</a>
            ${tag(ticket?.type)}${tag(ticket?.status)}
        </div>
        <p class="text-sm text-gray-700">${clmEsc((ticket ? ticket.title : c.ticket_description) || '-')}</p>`;
}

// How the quota is used up. "Remaining After" is what is left once this claim counts.
function renderClaimQuota(q) {
    const box = document.getElementById('cdQuota');
    const num = value => value == null ? '-' : clmMd(value);
    if (!q) {
        box.innerHTML = ['Quota MD', 'Already Approved', 'Other Claims Waiting', 'This Claim', 'Remaining After'].map(l => clmFact(l, '...')).join('');
        return;
    }
    const after = q.after != null && q.after < 0 ? `<span class="text-red-600">${num(q.after)}</span>` : num(q.after);
    box.innerHTML = clmFact('Quota MD', num(q.quota))
        + clmFact('Already Approved', num(q.approved_other))
        + clmFact('Other Claims Waiting', num(q.waiting_other))
        + clmFact(q.counted ? 'This Claim' : 'This Claim (rejected, not counted)', num(q.this_claim))
        + clmFact('Remaining After', after);
}

// On Site or Remote, the typed place and the GPS fix of the device.
function clmWhere(ts) {
    const presence = ts.presence === 'onsite' ? 'On Site' : (ts.presence === 'remote' ? 'Remote' : ts.presence);
    const hasGps = ts.gps_latitude != null && ts.gps_longitude != null;
    const map = hasGps
        ? `<a href="https://www.google.com/maps?q=${Number(ts.gps_latitude)},${Number(ts.gps_longitude)}" target="_blank" rel="noopener" class="block text-blue-600 hover:underline">${clmEsc(ts.gps_address || 'View on map')}</a>`
        : '<span class="block text-gray-400">No GPS</span>';
    return `<span class="font-semibold text-gray-700">${clmEsc(presence || '-')}</span>${ts.location ? ` <span class="text-gray-600">${clmEsc(ts.location)}</span>` : ''}${map}`;
}

function renderClaimEntries(entries, full) {
    const cell = 'px-4 py-3 border-t border-gray-100 align-top text-xs';
    document.getElementById('cdTsBody').innerHTML = entries.map((ts, i) => `
        <tr>
            <td class="${cell} text-right text-gray-400">${i + 1}</td>
            <td class="${cell} whitespace-nowrap text-gray-700">${clmDate(ts.activity_date)}</td>
            <td class="${cell} whitespace-nowrap text-gray-700">${clmEsc(ts.start_time)} - ${clmEsc(ts.end_time)}</td>
            <td class="${cell} whitespace-nowrap text-gray-700">${clmHm(ts.duration_minutes)}</td>
            <td class="${cell} whitespace-nowrap font-semibold text-gray-800 text-right">${clmMd(ts.days)}</td>
            <td class="${cell} min-w-[220px]">${full ? clmWhere(ts) : '<span class="text-gray-400">...</span>'}</td>
            <td class="${cell} text-gray-600 min-w-[220px]">${clmEsc(ts.description || '-')}${ts.notes ? `<span class="block mt-1 text-gray-400">Note: ${clmEsc(ts.notes)}</span>` : ''}</td>
        </tr>`).join('') || '<tr><td colspan="7" class="px-3 py-6 text-center text-xs text-gray-400">No timesheets.</td></tr>';

    const minutes = entries.reduce((total, ts) => total + Number(ts.duration_minutes || 0), 0);
    document.getElementById('cdTsFoot').innerHTML = entries.length ? `
        <tr class="text-xs font-bold text-gray-800">
            <td class="px-4 py-2.5 border-t border-gray-200 whitespace-nowrap" colspan="3">Total</td>
            <td class="px-4 py-2.5 border-t border-gray-200 whitespace-nowrap">${clmHm(minutes)}</td>
            <td class="px-4 py-2.5 border-t border-gray-200 text-right">${clmMd(minutes / 480)}</td>
            <td class="px-4 py-2.5 border-t border-gray-200" colspan="2"></td>
        </tr>` : '';
}

function renderClaimHistory(history) {
    const box = document.getElementById('cdHistory');
    if (!history) {
        box.innerHTML = '<p class="text-xs text-gray-400">...</p>';
        return;
    }
    if (!history.length) {
        box.innerHTML = '<p class="text-xs text-gray-400">No other claim on this ticket.</p>';
        return;
    }
    const cell = 'px-4 py-2.5 border-t border-gray-100 text-xs text-gray-700 whitespace-nowrap';
    box.innerHTML = `<div class="border border-gray-200 rounded-lg overflow-auto" style="max-height:220px;">
        <table class="min-w-full text-left">
            <thead class="bg-gray-50 sticky top-0">
                <tr class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest">
                    <th class="px-4 py-2.5">Claim</th><th class="px-4 py-2.5">Name</th><th class="px-4 py-2.5 whitespace-nowrap">Submit Date</th>
                    <th class="px-4 py-2.5 whitespace-nowrap text-right">MD Consumed</th><th class="px-4 py-2.5 whitespace-nowrap text-right">Total Days Selected</th><th class="px-4 py-2.5">Status</th>
                </tr>
            </thead>
            <tbody>${history.map(h => `
                <tr>
                    <td class="${cell} font-semibold text-purple-700">CLM-${h.id}</td>
                    <td class="${cell}">${clmEsc(h.employee_name)}</td>
                    <td class="${cell}">${clmDate(h.submit_date)}</td>
                    <td class="${cell} text-right font-semibold">${clmMd(h.md_consumed)}</td>
                    <td class="${cell} text-right">${clmMd(h.total_days)}</td>
                    <td class="${cell}">${clmPill(h.status)}</td>
                </tr>`).join('')}
            </tbody>
        </table></div>`;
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

document.addEventListener('DOMContentLoaded', () => {
    renderClaimHead();
    loadClaims();
});
