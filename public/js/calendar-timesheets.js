// Calendar Timesheets JavaScript
let timesheets = [];
let filteredTimesheets = [];
let selectedTimesheetId = null;
let deleteTimesheetId = null;
let myTicketsCache = []; // cache for support ticket auto-fill
let _pendingTicketPreselect   = null; // ticket_id to preselect when edit opens support modal
let _pendingActivityPreselect = null; // activity_id to preselect when edit opens project modal

const TH = 'px-3 py-2.5 text-left text-xs font-semibold text-gray-600 uppercase tracking-wide whitespace-nowrap border-b border-gray-200';

// Default employee thead HTML (saved once DOM is ready)
let defaultTheadHTML = '';

// Definitive flag: true when support spreadsheet layout is active in the thead.
// Set synchronously wherever the thead is swapped - prevents renderTimesheetRows()
// from falling through to Branch 3 when condition flags mismatch.
let supportLayoutActive = false;

// Support-specific thead - exact same custom-dd / text-panel pattern as blade
// (keep in sync with @elseif($lockedType === 'support') section in timesheets.blade.php)
const CHEVRON_SVG = `<svg class="w-3.5 h-3.5 text-gray-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>`;
const DD_CHEVRON  = `<svg class="custom-dd-arrow w-3.5 h-3.5 text-gray-500 transition-all duration-200 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>`;
const FUNNEL_SVG  = (id) => `<svg id="${id}" class="w-3.5 h-3.5 text-gray-300 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 011 1v1.586a1 1 0 01-.293.707l-4.121 4.121A1 1 0 0012 12.121V15.5l-4 1.5v-4.879a1 1 0 00-.293-.707L3.586 7.293A1 1 0 013.293 6.586L3 5z" clip-rule="evenodd"/></svg>`;
const TH_PLAIN = 'px-3 py-2.5 text-left text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap border-b border-gray-200';
const TH_FILT  = 'p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50';
const DD_ITEM  = 'custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50';

// Support entries mirror their claim (Claim Mandays), so their status words describe the claim.
const SUPPORT_STATUS_LABEL = { draft: 'Not claimed', submitted: 'Claim pending', approved: 'Claimed', rejected: 'Rejected' };
function tsStatusLabel(t) {
    const st = (t && t.status) || 'draft';
    if (_isSupportRow(t) && SUPPORT_STATUS_LABEL[st]) return SUPPORT_STATUS_LABEL[st];
    return st.charAt(0).toUpperCase() + st.slice(1);
}
// Period of a Support entry is the period of its claim: empty until the entry is claimed.
function tsSupportPeriod(t) {
    return (t && t.claim_id && t.period_month != null && t.period_year != null)
        ? { month: Number(t.period_month), year: Number(t.period_year) } : null;
}
function tsSupportPeriodText(t) {
    const p = tsSupportPeriod(t);
    return p ? String(p.month).padStart(2, '0') + '/' + p.year : '-';
}

const _STATUS_DD_ITEMS_SUPPORT = `
    <button type="button" class="${DD_ITEM}" data-value="">All</button>
    <button type="button" class="${DD_ITEM}" data-value="draft">Not claimed</button>
    <button type="button" class="${DD_ITEM}" data-value="submitted">Claim pending</button>
    <button type="button" class="${DD_ITEM}" data-value="approved">Claimed</button>
    <button type="button" class="${DD_ITEM}" data-value="rejected">Rejected</button>`;

const _STATUS_DD_ITEMS = `
    <button type="button" class="${DD_ITEM}" data-value="">All</button>
    <button type="button" class="${DD_ITEM}" data-value="draft">Draft</button>
    <button type="button" class="${DD_ITEM}" data-value="submitted">Submitted</button>
    <button type="button" class="${DD_ITEM}" data-value="approved">Approved</button>
    <button type="button" class="${DD_ITEM}" data-value="rejected">Rejected</button>`;

const _TYPE_DD_ITEMS = `
    <button type="button" class="${DD_ITEM}" data-value="">All</button>
    <button type="button" class="${DD_ITEM}" data-value="internal">Internal</button>
    <button type="button" class="${DD_ITEM}" data-value="non_internal">Non Internal</button>`;

const _ACT_TEXT_PANEL = `<div id="tsTextPanel_ActivityType" class="hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] p-3" style="min-width:220px;">
    <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Search work description</label>
    <input type="text" id="colFilterTsActivityType" placeholder="Type words…" oninput="applyColFilter()" onclick="event.stopPropagation()"
           class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
    <div class="flex justify-end gap-2 mt-2">
        <button type="button" onclick="clearTsTextPanel('ActivityType')" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
    </div>
</div>`;

const _EMP_TEXT_PANEL = `<div id="tsTextPanel_Employee" class="hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] p-3" style="min-width:220px;">
    <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Search name</label>
    <input type="text" id="colFilterTsEmployee" placeholder="Type name…" oninput="applyColFilter()" onclick="event.stopPropagation()"
           class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
    <p class="text-[10px] text-gray-400 mt-1.5">Use the ⇅ icon in the header to sort by name.</p>
    <div class="flex justify-end gap-2 mt-2">
        <button type="button" onclick="clearTsTextPanel('Employee')" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
    </div>
</div>`;

const _TKT_TEXT_PANEL = `<div id="tsTextPanel_Ticket" class="hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] p-3" style="min-width:220px;">
    <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Search ticket</label>
    <input type="text" id="colFilterTsTicket" placeholder="e.g. TKT-001…" oninput="applyColFilter()" onclick="event.stopPropagation()"
           class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
    <div class="flex justify-end gap-2 mt-2">
        <button type="button" onclick="clearTsTextPanel('Ticket')" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
    </div>
</div>`;

const _CUST_TEXT_PANEL = `<div id="tsTextPanel_Customer" class="hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] p-3" style="min-width:220px;">
    <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Search customer</label>
    <input type="text" id="colFilterTsCustomer" placeholder="Type customer…" oninput="applyColFilter()" onclick="event.stopPropagation()"
           class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
    <div class="flex justify-end gap-2 mt-2">
        <button type="button" onclick="clearTsTextPanel('Customer')" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
    </div>
</div>`;

function _mkStatusDd(items) { return `<div class="custom-dd relative w-full" id="ddColFilterTsStatus" data-fixed="true" data-onchange="applyColFilter"><button type="button" class="custom-dd-btn w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors"><span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Status</span>${DD_CHEVRON}</button><input type="hidden" id="colFilterTsStatus" value=""><div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] py-1.5 overflow-y-auto" style="max-height:220px;min-width:150px;">${items || _STATUS_DD_ITEMS}</div></div>`; }
function _mkTypeDd()   { return `<div class="custom-dd relative w-full" id="ddColFilterTsType" data-fixed="true" data-onchange="applyColFilter"><button type="button" class="custom-dd-btn w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors"><span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Type</span>${DD_CHEVRON}</button><input type="hidden" id="colFilterTsType" value=""><div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] py-1.5 overflow-y-auto" style="max-height:150px;min-width:140px;">${_TYPE_DD_ITEMS}</div></div>`; }
// Period dropdown (Support): options are filled from the loaded data, see _populateTsPeriodDd().
function _mkPeriodDd() { return `<div class="custom-dd relative w-full" id="ddColFilterTsPeriod" data-fixed="true" data-onchange="applyColFilter"><button type="button" class="custom-dd-btn w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors"><span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Period</span>${DD_CHEVRON}</button><input type="hidden" id="colFilterTsPeriod" value=""><div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] py-1.5 overflow-y-auto" style="max-height:240px;min-width:120px;"><button type="button" class="${DD_ITEM}" data-value="">All</button></div></div>`; }
function _mkActivityTextTh() { return `<th class="${TH_FILT}" style="min-width:170px; position:relative;"><button type="button" onclick="toggleTsTextPanel(event,'ActivityType')" class="w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors"><span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Work Description</span>${CHEVRON_SVG}${FUNNEL_SVG('tsTextIcon_ActivityType')}</button>${_ACT_TEXT_PANEL}</th>`; }

// Date range filter panel - pola sama dengan view ticket (From/To + Clear/Apply).
const _DATE_FILTER_PANEL = `<div id="tsDateFilterPanel" class="hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] p-3" style="min-width:240px;">
    <div class="space-y-2">
        <div>
            <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">From</label>
            <input type="date" id="tsDateFrom" onclick="event.stopPropagation()" class="w-full px-3 py-1.5 border border-gray-300 rounded-md text-sm font-normal text-gray-700 focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
        </div>
        <div>
            <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">To</label>
            <input type="date" id="tsDateTo" onclick="event.stopPropagation()" class="w-full px-3 py-1.5 border border-gray-300 rounded-md text-sm font-normal text-gray-700 focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
        </div>
        <p id="tsDateFilterError" class="hidden text-xs text-red-500">"To" must be on/after "From".</p>
    </div>
    <div class="flex justify-end gap-2 mt-3">
        <button type="button" onclick="clearTsDateFilter()" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
        <button type="button" onclick="applyTsDateFilter()" class="px-3 py-1.5 text-xs text-white bg-red-700 hover:bg-red-800 rounded-md">Apply</button>
    </div>
</div>`;

const SUPPORT_THEAD_HTML = `<tr>
    <th class="${TH_PLAIN}" style="min-width:36px;"><input type="checkbox" id="selectAll" class="w-4 h-4 rounded border-gray-300"></th>
    <th class="${TH_FILT}" style="min-width:110px; position:relative;"><button type="button" onclick="toggleTsDatePanel(event)" class="w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors"><span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Activity Date</span>${CHEVRON_SVG}${FUNNEL_SVG('tsDateFilterIcon')}<span id="tsSortDateIcon" onclick="event.stopPropagation(); toggleTsDateSort()" title="Click to toggle sort (descending ↔ ascending)" class="cursor-pointer text-[10px] text-red-500 font-bold shrink-0 ml-auto hover:text-red-700 transition-colors">↓</span></button>${_DATE_FILTER_PANEL}</th>
    <th class="${TH_PLAIN}" style="min-width:110px;">Time</th>
    <th class="${TH_PLAIN}" style="min-width:80px;">Duration</th>
    <th class="${TH_FILT}" style="min-width:100px;">${_mkPeriodDd()}</th>
    <th class="${TH_FILT}" style="min-width:150px; position:relative;"><button type="button" onclick="toggleTsTextPanel(event,'Employee')" class="w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors"><span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Name</span>${CHEVRON_SVG}${FUNNEL_SVG('tsTextIcon_Employee')}<span id="tsSortEmpIcon" onclick="event.stopPropagation(); toggleTsEmpSort()" title="Click to toggle sort (A-Z ↔ Z-A)" class="cursor-pointer text-[10px] text-gray-300 font-bold shrink-0 ml-auto hover:text-red-500 transition-colors">⇅</span></button>${_EMP_TEXT_PANEL}</th>
    <th class="${TH_FILT}" style="min-width:120px;">${_mkStatusDd(_STATUS_DD_ITEMS_SUPPORT)}</th>
    <th class="${TH_PLAIN}" style="min-width:90px;">Claim</th>
    <th class="${TH_FILT}" style="min-width:150px; position:relative;"><button type="button" onclick="toggleTsTextPanel(event,'Ticket')" class="w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors"><span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Ticket</span>${CHEVRON_SVG}${FUNNEL_SVG('tsTextIcon_Ticket')}</button>${_TKT_TEXT_PANEL}</th>
    <th class="${TH_PLAIN}" style="min-width:180px;">Ticket Description</th>
    <th class="${TH_FILT}" style="min-width:130px; position:relative;"><button type="button" onclick="toggleTsTextPanel(event,'Customer')" class="w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors"><span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Customer</span>${CHEVRON_SVG}${FUNNEL_SVG('tsTextIcon_Customer')}</button>${_CUST_TEXT_PANEL}</th>
    <th class="${TH_FILT}" style="min-width:110px;">${_mkTypeDd()}</th>
    ${_mkActivityTextTh()}
    <th class="${TH_PLAIN}" style="min-width:70px;">On Site</th>
    <th class="${TH_PLAIN}" style="min-width:140px;">Location</th>
</tr>`;
// ── Project tab thead ─────────────────────────────────────────────────────
// Columns follow the Project timesheet input form: Submit Date, Time, Duration,
// Project, Activity, Presence, Location, Activity Detail (+ Employee for approvers, Status).
let projectLayoutActive = false;
let projectLayoutType = 'project';   // 'project' | 'non_project': Non Project drops the Project and Activity columns

const _PROJ_TEXT_PANEL = `<div id="tsTextPanel_Project" class="hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] p-3" style="min-width:220px;">
    <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Search project</label>
    <input type="text" id="colFilterTsProject" placeholder="Type project name…" oninput="applyColFilter()" onclick="event.stopPropagation()"
           class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
    <div class="flex justify-end gap-2 mt-2">
        <button type="button" onclick="clearTsTextPanel('Project')" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
    </div>
</div>`;

// Reuse a <th> already defined in the support thead (Employee / Date: sort + filter panels).
function _thPick(html, needle) {
    return (html.match(/<th[\s\S]*?<\/th>/g) || []).find(x => x.includes(needle)) || '';
}

function projectTheadHtml(approval, kind) {
    const nonProject = kind === 'non_project';
    const dateTh = _thPick(SUPPORT_THEAD_HTML, 'toggleTsDatePanel').replace(/(<span[^>]*>)[^<]*(<\/span>)/, '$1Submit Date$2');
    // The support thead labels this column "Name"; the other layouts call it "Employee".
    const empTh  = _thPick(SUPPORT_THEAD_HTML, "toggleTsTextPanel(event,'Employee')").replace(/>\s*Name\s*</, '>Employee<');
    const projTh = `<th class="${TH_FILT}" style="min-width:170px; position:relative;"><button type="button" onclick="toggleTsTextPanel(event,'Project')" class="w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors"><span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Project</span>${CHEVRON_SVG}${FUNNEL_SVG('tsTextIcon_Project')}</button>${_PROJ_TEXT_PANEL}</th>`;

    return `<tr>
    <th class="${TH_PLAIN}" style="min-width:36px;"><input type="checkbox" id="selectAll" class="w-4 h-4 rounded border-gray-300"></th>
    ${approval ? empTh : ''}
    ${dateTh}
    <th class="${TH_PLAIN}" style="min-width:120px;">Time</th>
    <th class="${TH_PLAIN}" style="min-width:80px;">Duration</th>
    ${nonProject ? '' : projTh}
    ${nonProject ? '' : `<th class="${TH_PLAIN}" style="min-width:150px;">Activity</th>`}
    <th class="${TH_PLAIN}" style="min-width:90px;">Presence</th>
    <th class="${TH_PLAIN}" style="min-width:200px;">Location</th>
    <th class="${TH_PLAIN}" style="min-width:200px;">Activity Detail</th>
    <th class="${TH_FILT}" style="min-width:120px;">${_mkStatusDd()}</th>
</tr>`;
}

let currentFilters = {
    start_date: null,
    end_date: null,
    status: '',
    activity_type: '',
    type_filter: ''   // '' | 'project' | 'non_project' | 'support' | 'office'
};
let tsSortKey = 'date';
let tsSortDir = 'desc';
let itemsPerPage = 200;
let currentPage = 1;

const activityTypeIcons = {
    development: 'fa-code',
    meeting: 'fa-users',
    documentation: 'fa-file-alt',
    testing: 'fa-vial',
    support: 'fa-headset',
    training: 'fa-graduation-cap',
    other: 'fa-ellipsis-h'
};

const statusColors = {
    draft: { bg: 'bg-gray-100', text: 'text-gray-700', badge: 'bg-gray-500' },
    submitted: { bg: 'bg-yellow-100', text: 'text-yellow-700', badge: 'bg-yellow-500' },
    approved: { bg: 'bg-green-100', text: 'text-green-700', badge: 'bg-green-500' },
    rejected: { bg: 'bg-red-100', text: 'text-red-700', badge: 'bg-red-500' }
};

async function loadTsPeriodBadge() {
    try {
        const res  = await fetch('/api/reporting/current-period', {
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content },
            credentials: 'same-origin'
        });
        const json = await res.json();
        if (!json.success) return;
        const p      = json.data;
        const MONTHS = ['January','February','March','April','May','June','July','August','September','October','November','December'];
        const badge  = document.getElementById('tsPeriodBadge');
        const label  = document.getElementById('tsBadgeLabel');
        const status = document.getElementById('tsBadgeStatus');
        if (!badge) return;

        // No period is globally open at all (RPMO hasn't opened one yet) - distinct
        // from "open" and "closed", so it must not silently render as either.
        if (p.status === 'not_open' || !p.month) {
            label.textContent  = 'No active period';
            status.textContent = '';
            status.className   = 'font-semibold text-gray-500';
            badge.classList.remove('hidden');
            badge.classList.add('flex');
            return;
        }

        label.textContent  = `${MONTHS[p.month - 1]} ${p.year}`;
        status.textContent = p.is_closed ? '(Closed)' : '(Open)';
        status.className   = p.is_closed ? 'font-semibold text-red-500' : 'font-semibold text-green-500';
        badge.classList.remove('hidden');
        badge.classList.add('flex');
    } catch (e) {}
}

// Close text/date panels on outside click
document.addEventListener('click', function(e) {
    if (!e.target.closest('[id^="tsTextPanel_"]') && !e.target.closest('#tsDateFilterPanel') &&
        !e.target.closest('[onclick*="toggleTsTextPanel"]') && !e.target.closest('[onclick*="toggleTsDatePanel"]')) {
        closeTsTextPanelAll();
    }
});

// Tutup panel saat scroll di luar panel atau resize - panel pakai posisi
// absolute terhadap header sehingga scroll bikin tidak sinkron dengan view.
window.addEventListener('scroll', function(e) {
    const t = e.target;
    if (t && t.nodeType === 1 && t.closest && (t.closest('[id^="tsTextPanel_"]') || t.closest('#tsDateFilterPanel'))) return;
    closeTsTextPanelAll();
}, true);
window.addEventListener('resize', closeTsTextPanelAll);

document.addEventListener('DOMContentLoaded', function() {
    if (typeof initCustomDropdowns === 'function') initCustomDropdowns();
    initializeDateFilters();
    loadTsPeriodBadge();
    _updateTsSortVisuals();

    // Save default thead so we can restore it after switching tabs (both modes)
    const thead = document.getElementById('timesheetTableHead');
    if (thead) {
        defaultTheadHTML = thead.innerHTML;
    }

    // Helper: attach selectAll listener (shared by both modes)
    function attachSelectAll() {
        const selectAllCheckbox = document.getElementById('selectAll');
        if (selectAllCheckbox) {
            selectAllCheckbox.addEventListener('change', function() {
                const checkboxes = document.querySelectorAll('.timesheet-checkbox');
                checkboxes.forEach(cb => cb.checked = this.checked);
                updateBulkActionButtons();
            });
        }
    }

    // Auto-select locked type tab if role is restricted
    if (window.lockedType) {
        currentFilters.type_filter = window.lockedType;
    }

    // Roles locked to Project or Non Project have no tabs: use that column layout straight away.
    if ((window.lockedType === 'project' || window.lockedType === 'non_project') && thead) {
        projectLayoutActive = true;
        projectLayoutType = window.lockedType;
        thead.innerHTML = projectTheadHtml(!!(window.isApprovalMode || window.isHoSMode), window.lockedType);
        const projTable = document.getElementById('timesheetTable');
        if (projTable) projTable.style.minWidth = window.lockedType === 'project' ? '1200px' : '1000px';
        attachSelectAll();
        if (typeof initCustomDropdowns === 'function') initCustomDropdowns(thead);
    }

    // Force support spreadsheet layout for support-locked roles (HoS role_id=5 AND Delivery Support User role_id=2)
    if (window.isHoSMode || window.lockedType === 'support') {
        currentFilters.type_filter = 'support';
        supportLayoutActive = true;                                    // ← definitive flag
        const table = document.getElementById('timesheetTable');
        if (table) table.style.minWidth = '1200px';
        const thead = document.getElementById('timesheetTableHead');
        if (thead) {
            thead.innerHTML = SUPPORT_THEAD_HTML;
            const selectAllCb = document.getElementById('selectAll');
            if (selectAllCb) {
                selectAllCb.addEventListener('change', function () {
                    document.querySelectorAll('.timesheet-checkbox').forEach(cb => { cb.checked = this.checked; });
                    updateBulkActionButtons();
                });
            }
            // Re-init custom-dd dropdowns (Month/Year/Status) - the initCustomDropdowns()
            // call above ran before this innerHTML swap, so those handlers were lost.
            if (typeof initCustomDropdowns === 'function') initCustomDropdowns(thead);
        }
    }

    // Check if we are in approval mode (isHoSMode is also an approval mode)
    if (window.isApprovalMode || window.isHoSMode) {
        loadSubmittedTimesheets();
        attachSelectAll();
    } else {
        initializeTimePickers();
        loadTimesheets();
        loadStatistics();

        const form = document.getElementById('timesheetForm');
        if (form) {
            form.addEventListener('submit', handleFormSubmit);
        }

        attachSelectAll();
    }

    // Roles whose types are only Project / Non Project start on the Project tab.
    const _allowedAtInit = window.allowedTypes || [];
    if (!window.lockedType && _allowedAtInit.length && _allowedAtInit.every(t => t === 'project' || t === 'non_project')) {
        filterByType('project');
    }
});

// ==================== APPROVAL MODE FUNCTIONS ====================

// Load submitted timesheets for approval (for heads)
async function loadSubmittedTimesheets() {
    try {
        const params = new URLSearchParams();
        if (currentFilters.start_date) params.append('start_date', currentFilters.start_date);
        if (currentFilters.end_date) params.append('end_date', currentFilters.end_date);
        if (currentFilters.status) params.append('status', currentFilters.status);
        if (currentFilters.type_filter) params.append('type_filter', currentFilters.type_filter);

        const response = await fetch(`/api/timesheets/submitted-for-approval?${params}`);
        const data = await response.json();

        if (data.success) {
            timesheets = data.data;
            currentPage = 1;
            applyStatusFilter();
            updateStatCards(timesheets);
        } else {
            showEmptyState();
            showNotification('Failed to load timesheets', 'error');
        }
    } catch (error) {
        console.error('Error loading submitted timesheets:', error);
        showEmptyState();
        showNotification('An error occurred while loading timesheets', 'error');
    }
}

// Open approve confirmation modal
function openApproveModal(id) {
    const modal = document.getElementById('approveModal');
    const approveTimesheetId = document.getElementById('approveTimesheetId');

    if (approveTimesheetId) approveTimesheetId.value = id;

    if (modal) {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
}

// Close approve modal
function closeApproveModal() {
    const modal = document.getElementById('approveModal');
    if (modal) {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
}

// Switch from approve modal to reject modal (same timesheet ID)
function switchToRejectModal() {
    const id = document.getElementById('approveTimesheetId')?.value;
    closeApproveModal();
    if (id) openRejectModal(id);
}

// Confirm approve
async function confirmApprove() {
    const approveTimesheetId = document.getElementById('approveTimesheetId');
    const id = approveTimesheetId?.value;

    if (!id) return;

    try {
        const response = await fetch(`/api/timesheets/${id}/approve`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
            }
        });

        const data = await response.json();

        if (data.success) {
            showNotification('Timesheet approved successfully!', 'success');
            closeApproveModal();
            await loadSubmittedTimesheets();
        } else {
            showNotification('Failed to approve timesheet: ' + data.message, 'error');
        }
    } catch (error) {
        console.error('Error approving timesheet:', error);
        showNotification('An error occurred while approving timesheet', 'error');
    }
}

// Open reject modal
function openRejectModal(id) {
    const modal = document.getElementById('rejectModal');
    const rejectTimesheetId = document.getElementById('rejectTimesheetId');
    const rejectionReason = document.getElementById('rejectionReason');

    if (rejectTimesheetId) rejectTimesheetId.value = id;
    if (rejectionReason) rejectionReason.value = '';

    if (modal) {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
}

// Close reject modal
function closeRejectModal() {
    const modal = document.getElementById('rejectModal');
    if (modal) {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
}

// Confirm reject
async function confirmReject() {
    const rejectTimesheetId = document.getElementById('rejectTimesheetId');
    const rejectionReason = document.getElementById('rejectionReason');
    const id = rejectTimesheetId?.value;
    const reason = rejectionReason?.value?.trim();

    if (!id) return;

    if (!reason) {
        showNotification('Please provide a rejection reason', 'error');
        return;
    }

    try {
        const response = await fetch(`/api/timesheets/${id}/reject`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
            },
            body: JSON.stringify({ rejection_reason: reason })
        });

        const data = await response.json();

        if (data.success) {
            showNotification('Timesheet rejected successfully!', 'success');
            closeRejectModal();
            await loadSubmittedTimesheets();
        } else {
            showNotification('Failed to reject timesheet: ' + data.message, 'error');
        }
    } catch (error) {
        console.error('Error rejecting timesheet:', error);
        showNotification('An error occurred while rejecting timesheet', 'error');
    }
}

// ==================== END APPROVAL MODE FUNCTIONS ====================

// ── Timesheet time inputs ─────────────────────────────────────────────────────
// #timesheetStartTime / #timesheetEndTime are plain text fields with a custom
// (app-styled) dropdown of preset times - see initTsTimePickers() below and the
// [data-ts-timepicker] markup in timesheets.blade.php. The user can type an HH:MM
// value or pick one from the dropdown; tsNormalizeTimeInput() tidies loose input
// ("8", "830", "8:5") into "HH:MM" on change/blur.

// Parse "HH:MM" / "HH:MM:SS" → { h, m }, or null when malformed / out of range.
function _tsParseTime(v) {
    const match = String(v || '').match(/^(\d{1,2}):(\d{2})/);
    if (!match) return null;
    const h = parseInt(match[1], 10);
    const m = parseInt(match[2], 10);
    if (isNaN(h) || isNaN(m) || h > 23 || m > 59) return null;
    return { h, m };
}

// Time ranges (minutes since midnight, [s, e)) already used by the user's other
// Project, Non Project and Support timesheets on the form's date - set by
// loadProjectFormContext() in project mode and refreshSupportTotalHours() in support mode,
// empty otherwise. Ranges that only touch are allowed
// (08:00-12:00 then 12:00-…).
let _tsBooked = [];

const _tsToMins = p => p.h * 60 + p.m;
const _tsFmtMins = t => `${String(Math.floor(t / 60)).padStart(2, '0')}:${String(t % 60).padStart(2, '0')}`;

// A start time is taken when it falls inside a booked range.
function _tsStartBlocked(t) {
    return _tsBooked.some(b => t >= b.s && t < b.e);
}

// An end time is invalid when it is not after the start, or when [start, t)
// would swallow (part of) a booked range.
function _tsEndBlocked(t, start) {
    if (start == null) return _tsBooked.some(b => t > b.s && t <= b.e);
    if (t <= start) return true;
    return _tsBooked.some(b => b.s < t && b.e > start);
}

// The booked range [start, end) collides with, or null.
function _tsFindOverlap(start, end) {
    return _tsBooked.find(b => b.s < end && b.e > start) || null;
}

// Flag when end ≤ start or the range overlaps an already-used slot: toggles the
// inline error + native validity so the form cannot be submitted.
// Returns true when the range is valid.
function _tsValidateTimeOrder() {
    const startEl = document.getElementById('timesheetStartTime');
    const endEl   = document.getElementById('timesheetEndTime');
    const errEl   = document.getElementById('timesheetTimeError');
    if (!startEl || !endEl) return true;

    const s = _tsParseTime(startEl.value);
    const e = _tsParseTime(endEl.value);

    let msg = '';
    if (s && e) {
        if (_tsToMins(e) <= _tsToMins(s)) {
            msg = 'End time must be later than start time.';
        } else {
            const clash = _tsFindOverlap(_tsToMins(s), _tsToMins(e));
            if (clash) msg = `This time overlaps another timesheet of yours (${_tsFmtMins(clash.s)}-${_tsFmtMins(clash.e)}${clash.label ? ', ' + clash.label : ''}).`;
        }
    }
    const bad = !!msg;

    endEl.setCustomValidity(msg);
    endEl.classList.toggle('border-red-400', bad);
    endEl.classList.toggle('border-gray-200', !bad);
    if (errEl) {
        errEl.textContent = msg;
        errEl.classList.toggle('hidden', !bad);
    }
    return !bad;
}

function tsUpdateDuration() {
    const s = _tsParseTime(document.getElementById('timesheetStartTime')?.value);
    const e = _tsParseTime(document.getElementById('timesheetEndTime')?.value);

    const durationField = document.getElementById('timesheetDuration');
    if (!durationField) return;

    if (!s || !e) {
        if (durationField.tagName === 'INPUT') durationField.value = '-';
        else durationField.textContent = '-';
        return;
    }

    let startMins = s.h * 60 + s.m;
    let endMins   = e.h * 60 + e.m;
    if (endMins < startMins) endMins += 24 * 60;

    const dur   = endMins - startMins;
    const hours = Math.floor(dur / 60);
    const mins  = dur % 60;
    const text  = `${hours}h ${mins}m`;

    if (durationField.tagName === 'INPUT') durationField.value = text;
    else durationField.textContent = text;
    renderSupportTotalHours();
}

// ── Support: Total Working Hours on the activity date (max 16 hours = 2 MD) ──
// The server is the source of truth (daily-hours counts every type, not rejected). The
// number shown is what is already logged that day plus the entry being typed.
const SUPPORT_MAX_DAILY_MINUTES = 960;
let _tsDayLogged = { date: null, minutes: 0 };
let _tsDayHoursSeq = 0;

function _tsFmtHm(totalMinutes) {
    const m = Math.max(0, Math.round(totalMinutes));
    return `${Math.floor(m / 60)}h ${String(m % 60).padStart(2, '0')}m`;
}

function _tsCurrentDurationMinutes() {
    const s = _tsParseTime(document.getElementById('timesheetStartTime')?.value);
    const e = _tsParseTime(document.getElementById('timesheetEndTime')?.value);
    if (!s || !e) return 0;
    const diff = _tsToMins(e) - _tsToMins(s);
    return diff > 0 ? diff : 0;
}

function renderSupportTotalHours() {
    const el = document.getElementById('supportTotalHours');
    const endEl = document.getElementById('timesheetEndTime');
    const isSupport = document.querySelector('input[name="timesheetType"]:checked')?.value === 'support';
    if (!el || !isSupport) return;

    const date = document.getElementById('supportActivityDate')?.value;
    if (!date || _tsDayLogged.date !== date) {
        el.textContent = '-';
        el.className = 'text-xs font-bold text-gray-700';
        return;
    }

    const total = _tsDayLogged.minutes + _tsCurrentDurationMinutes();
    const over  = total > SUPPORT_MAX_DAILY_MINUTES;
    el.textContent = `${_tsFmtHm(total)} of 16h`;
    el.className = `text-xs font-bold ${over ? 'text-red-600' : 'text-gray-700'}`;

    // Same blocking mechanism as the time order check: keep the form from being submitted.
    // _tsValidateTimeOrder owns end-time validity first; touch it only when it is empty or already our cap message.
    const current = endEl?.validationMessage || '';
    if (endEl && (current === '' || current.startsWith('Total working hours'))) {
        const left = Math.max(0, SUPPORT_MAX_DAILY_MINUTES - _tsDayLogged.minutes);
        endEl.setCustomValidity(over ? `Total working hours on this date cannot exceed 16 hours. You can add at most ${_tsFmtHm(left)} more.` : '');
    }
}

async function refreshSupportTotalHours() {
    const date = document.getElementById('supportActivityDate')?.value;
    if (!date) {
        _tsDayLogged = { date: null, minutes: 0 };
        _tsBooked = [];
        renderBookedTimes();
        _tsValidateTimeOrder();
        renderSupportTotalHours();
        return;
    }

    const seq = ++_tsDayHoursSeq;
    const params = new URLSearchParams({ date });
    if (_tsEditing?.id) params.set('exclude_id', _tsEditing.id);
    try {
        const res  = await fetch(`/api/timesheets/daily-hours?${params}`, {
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': _tsCsrf() },
            credentials: 'same-origin'
        });
        const json = await res.json();
        if (seq !== _tsDayHoursSeq) return;   // the date changed meanwhile
        const good = res.ok && json.success;
        _tsDayLogged = { date, minutes: good ? (Number(json.data.logged_minutes) || 0) : 0 };
        // The time ranges your other Project, Non Project and Support entries of that date already
        // use: the time picker blocks them and an overlapping range cannot be saved (the server checks it again).
        _tsBooked = (good ? (json.data.booked || []) : []).map(b => {
            const s = _tsParseTime(b.start), e = _tsParseTime(b.end);
            return s && e ? { s: _tsToMins(s), e: _tsToMins(e), label: b.label || '' } : null;
        }).filter(Boolean);
    } catch (err) {
        console.error('Failed to load daily hours', err);
        if (seq !== _tsDayHoursSeq) return;
        _tsDayLogged = { date, minutes: 0 };
        _tsBooked = [];
    }
    renderBookedTimes();
    _tsValidateTimeOrder();
    renderSupportTotalHours();
}

// ── Start / End suggested from attendance ─────────────────────────────────────
// A new entry starts with the check-in / check-out of its date (GET /api/timesheets/attendance-hint),
// or 08:00 / 17:00 when there is no usable attendance. The values stay editable: once the user
// changes either field to something else, a later date or type change no longer overwrites them.
const TS_DEFAULT_START = '08:00';
const TS_DEFAULT_END   = '17:00';
let _tsAutoTimes   = { start: TS_DEFAULT_START, end: TS_DEFAULT_END };   // what the form last filled in by itself
let _tsTimesTouched = false;
let _tsAttSeq      = 0;

function _tsNoteTimeEdit(side) {
    const el = document.getElementById(`timesheet${side}Time`);
    if (el && el.value !== _tsAutoTimes[side.toLowerCase()]) _tsTimesTouched = true;
}

function tsUpdateStartTime() {
    _tsNoteTimeEdit('Start');
    _tsValidateTimeOrder();
    tsUpdateDuration();
}

function tsUpdateEndTime() {
    _tsNoteTimeEdit('End');
    _tsValidateTimeOrder();
    tsUpdateDuration();
}

function _tsResetAutoTimes() {
    _tsAutoTimes = { start: TS_DEFAULT_START, end: TS_DEFAULT_END };
    _tsTimesTouched = false;
    _tsAttSeq++;
    const hint = document.getElementById('timesheetAttendanceHint');
    if (hint) { hint.textContent = ''; hint.classList.add('hidden'); }
}

// The date the open form is for: Activity Date (Support) or Submit Date (the other types).
function _tsFormDateForAttendance() {
    const type = document.querySelector('input[name="timesheetType"]:checked')?.value;
    const id = type === 'support' ? 'supportActivityDate' : 'timesheetDate';
    return document.getElementById(id)?.value || '';
}

async function tsApplyAttendanceTimes() {
    const hint = document.getElementById('timesheetAttendanceHint');
    const say = text => {
        if (!hint) return;
        hint.textContent = text;
        hint.classList.toggle('hidden', !text);
    };

    const date = _tsFormDateForAttendance();
    if (_tsEditing || !date) { say(''); return; }   // an edit keeps its saved times

    const seq = ++_tsAttSeq;
    let data = null;
    try {
        const res  = await fetch(`/api/timesheets/attendance-hint?${new URLSearchParams({ date })}`, {
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': _tsCsrf() },
            credentials: 'same-origin'
        });
        const json = await res.json();
        data = res.ok && json.success ? json.data : null;
    } catch (err) {
        console.error('Failed to load attendance hint', err);
    }
    if (seq !== _tsAttSeq || _tsEditing) return;   // the date changed meanwhile, or the form switched to an edit

    if (!data || data.state === 'future') { say(''); return; }
    if (_tsTimesTouched) { say(''); return; }      // the user already chose their own times

    let start = TS_DEFAULT_START, end = TS_DEFAULT_END, note;
    if (data.state === 'found') {
        start = data.check_in;
        end   = data.check_out;
        note  = `From attendance ${start} to ${end}. You can still edit the times.`;
    } else if (data.state === 'incomplete') {
        note = `Check-in is ${data.check_in} but there is no usable check-out yet, so the default ${start} to ${end} is shown.`;
    } else {
        note = `No attendance record for this date, so the default ${start} to ${end} is shown.`;
    }

    _tsAutoTimes = { start, end };
    setTimePicker('Start', start);
    setTimePicker('End', end);
    say(note);
}

// Coerce loose input into "HH:MM": "8" → "08:00", "830" → "08:30", "8:5" → "08:05".
// Leaves the field untouched when it can't make sense of it (validation flags that).
function tsNormalizeTimeInput(el) {
    if (!el) return;
    const raw = String(el.value || '').trim();
    if (!raw) return;

    let h, m;
    const colon = raw.match(/^(\d{1,2})\s*:\s*(\d{1,2})$/);
    if (colon) {
        h = parseInt(colon[1], 10);
        m = parseInt(colon[2], 10);
    } else {
        const digits = raw.replace(/\D/g, '');
        if (!digits) return;
        if (digits.length <= 2)      { h = parseInt(digits, 10); m = 0; }
        else if (digits.length === 3) { h = parseInt(digits.slice(0, 1), 10); m = parseInt(digits.slice(1), 10); }
        else                          { h = parseInt(digits.slice(0, 2), 10); m = parseInt(digits.slice(2, 4), 10); }
    }
    if (isNaN(h) || isNaN(m) || h > 23 || m > 59) return;
    el.value = `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}`;
}

// Render a picker panel: an hour column (00-23) and a minute column (00-59).
// Times already used (project mode) are disabled; an hour is disabled when all
// of its minutes are. Picking an hour keeps the panel open for the minute;
// picking a minute commits and closes.
function _tsRenderTimePanel(wrap) {
    const input = wrap.querySelector('input[type="text"]');
    const panel = wrap.querySelector('.ts-tp-panel');
    const side  = wrap.dataset.tsTimepicker; // 'start' | 'end'
    if (!input || !panel) return;

    const startP   = _tsParseTime(document.getElementById('timesheetStartTime')?.value);
    const startMin = startP ? _tsToMins(startP) : null;
    const blocked  = t => side === 'end' ? _tsEndBlocked(t, startMin) : _tsStartBlocked(t);

    const cur    = _tsParseTime(input.value);
    const selH   = wrap._tsPendingHour ?? (cur ? cur.h : null);
    const selM   = cur && cur.h === selH ? cur.m : null;

    const base    = 'ts-tp-item block w-full text-center px-2 py-1 text-sm font-mono';
    const enabled = 'text-gray-700 hover:bg-gray-50';
    const active  = 'bg-red-700 text-white';
    const off     = 'text-gray-300 line-through cursor-not-allowed';

    let hours = '';
    for (let h = 0; h < 24; h++) {
        let all = true;
        for (let m = 0; m < 60 && all; m++) all = blocked(h * 60 + m);
        const cls = all ? off : (h === selH ? active : enabled);
        hours += `<button type="button" data-hour="${h}" ${all ? 'disabled' : ''} class="${base} ${cls}">${String(h).padStart(2, '0')}</button>`;
    }

    let mins = '';
    if (selH == null) {
        mins = '<div class="px-2 py-3 text-xs text-gray-400 text-center">Pick an hour</div>';
    } else {
        for (let m = 0; m < 60; m++) {
            const off_ = blocked(selH * 60 + m);
            const cls  = off_ ? off : (m === selM ? active : enabled);
            mins += `<button type="button" data-minute="${m}" ${off_ ? 'disabled' : ''} class="${base} ${cls}">${String(m).padStart(2, '0')}</button>`;
        }
    }

    panel.innerHTML = `
        <div class="flex divide-x divide-gray-100">
            <div class="ts-tp-hours flex-1 overflow-y-auto py-1" style="max-height:13rem;">${hours}</div>
            <div class="ts-tp-mins flex-1 overflow-y-auto py-1" style="max-height:13rem;">${mins}</div>
        </div>`;

    panel.querySelector('.ts-tp-hours .bg-red-700')?.scrollIntoView({ block: 'nearest' });
    panel.querySelector('.ts-tp-mins .bg-red-700')?.scrollIntoView({ block: 'nearest' });
}

// The panel is position:fixed, placed from the input's on-screen rectangle. Inside the modal's
// scrolling form an absolutely positioned panel was cut off at the form's bottom edge (the Time
// block is the last one in its column). It opens below the field, or above it when there is more
// room there.
function _tsPositionPanel(wrap) {
    const panel = wrap.querySelector('.ts-tp-panel');
    const input = wrap.querySelector('input[type="text"]');
    if (!panel || !input || panel.classList.contains('hidden')) return;

    const r    = input.getBoundingClientRect();
    const w    = Math.max(r.width, 144);
    const left = Math.max(8, Math.min(r.left, window.innerWidth - w - 8));
    Object.assign(panel.style, { position: 'fixed', right: 'auto', marginTop: '0', left: left + 'px', width: w + 'px', top: '0px' });

    const h     = panel.offsetHeight;
    const below = window.innerHeight - r.bottom - 8;
    const above = r.top - 8;
    const top   = (h > below && above > below) ? Math.max(8, r.top - h - 4) : r.bottom + 4;
    panel.style.top = top + 'px';

    panel.querySelector('.ts-tp-hours .bg-red-700')?.scrollIntoView({ block: 'nearest' });
    panel.querySelector('.ts-tp-mins .bg-red-700')?.scrollIntoView({ block: 'nearest' });
}

// Wire the custom time dropdowns: a toggle button + an hour/minute panel that
// writes the picked value into the sibling text input. Idempotent.
function initTsTimePickers() {
    document.querySelectorAll('[data-ts-timepicker]').forEach(wrap => {
        if (wrap._tsTpInit) return;
        wrap._tsTpInit = true;

        const input  = wrap.querySelector('input[type="text"]');
        const toggle = wrap.querySelector('.ts-tp-toggle');
        const panel  = wrap.querySelector('.ts-tp-panel');
        if (!input || !panel) return;

        const openPanel = () => {
            _tsCloseAllTimePanels();
            wrap._tsPendingHour = null;
            _tsRenderTimePanel(wrap);
            panel.classList.remove('hidden');
            _tsPositionPanel(wrap);
        };
        const closePanel = () => { panel.classList.add('hidden'); wrap._tsPendingHour = null; };

        if (toggle) toggle.addEventListener('click', e => {
            e.preventDefault();
            e.stopPropagation();
            panel.classList.contains('hidden') ? (input.focus(), openPanel()) : closePanel();
        });

        input.addEventListener('focus', openPanel);

        // Typing re-renders the panel so it follows the typed hour.
        input.addEventListener('input', () => {
            wrap._tsPendingHour = null;
            _tsRenderTimePanel(wrap);
            if (panel.classList.contains('hidden')) panel.classList.remove('hidden');
            _tsPositionPanel(wrap);
        });

        input.addEventListener('keydown', e => {
            if (e.key === 'Escape' || e.key === 'Enter') closePanel();
        });

        panel.addEventListener('click', e => {
            e.stopPropagation();
            const btn = e.target.closest('button');
            if (!btn || btn.disabled) return;

            if (btn.dataset.hour != null) {
                wrap._tsPendingHour = parseInt(btn.dataset.hour, 10);
                _tsRenderTimePanel(wrap);
                _tsPositionPanel(wrap);
                return;
            }
            if (btn.dataset.minute != null) {
                const cur = _tsParseTime(input.value);
                const h   = wrap._tsPendingHour ?? (cur ? cur.h : 0);
                input.value = _tsFmtMins(h * 60 + parseInt(btn.dataset.minute, 10));
                closePanel();
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });
    });

    // A fixed panel does not follow the form: put it back under its field when the form scrolls or the
    // window resizes, and close it once the field has scrolled out of the form's visible area.
    if (!window._tsTpScrollListener) {
        window._tsTpScrollListener = true;
        const form = document.getElementById('timesheetForm');
        const follow = () => document.querySelectorAll('[data-ts-timepicker]').forEach(wrap => {
            const input = wrap.querySelector('input[type="text"]');
            const panel = wrap.querySelector('.ts-tp-panel');
            if (!input || !panel || panel.classList.contains('hidden')) return;
            const f = form.getBoundingClientRect(), i = input.getBoundingClientRect();
            if (i.bottom < f.top || i.top > f.bottom) panel.classList.add('hidden');
            else _tsPositionPanel(wrap);
        });
        form?.addEventListener('scroll', follow);
        window.addEventListener('resize', follow);
    }

    if (!window._tsTpDocListener) {
        window._tsTpDocListener = true;
        document.addEventListener('click', e => {
            if (!e.target.closest('[data-ts-timepicker]')) _tsCloseAllTimePanels();
        });
    }
}

function _tsCloseAllTimePanels() {
    document.querySelectorAll('.ts-tp-panel:not(.hidden)').forEach(p => p.classList.add('hidden'));
}

// Initialize time inputs with the default working day (08:00 - 17:00)
function initializeTimePickers() {
    const startEl = document.getElementById('timesheetStartTime');
    const endEl   = document.getElementById('timesheetEndTime');
    if (startEl && !startEl.value) startEl.value = '08:00';
    if (endEl && !endEl.value) endEl.value = '17:00';
    initTsTimePickers();
    _tsValidateTimeOrder();
    tsUpdateDuration();
}

// Helper to set a time input from an "HH:mm:ss" / "HH:mm" string
function setTimePicker(type, timeString) {
    const el = document.getElementById(`timesheet${type}Time`);
    if (!el) return;

    const p = _tsParseTime(timeString);
    el.value = p
        ? `${String(p.h).padStart(2, '0')}:${String(p.m).padStart(2, '0')}`
        : '';

    _tsValidateTimeOrder();
    tsUpdateDuration();
}

const TS_MONTHS_SHORT = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];

function tsCurrentPeriod() {
    const now  = new Date();
    const day  = now.getDate();
    const m0   = now.getMonth();   // 0-indexed: Jan=0 … Dec=11
    const year = now.getFullYear();

    if (day >= 21) {
        // On/after the 21st we are in NEXT month's period
        // e.g. Apr 21+ → period ending May 20 → "May period" → month=5
        // +1 converts 0-indexed to 1-indexed; +1 again for next month
        const nextM = m0 + 2;
        return nextM > 12
            ? { month: 1, year: year + 1 }  // Dec 21+ wraps to January of next year
            : { month: nextM, year };
    } else {
        // Before the 21st we are in the CURRENT month's period
        // e.g. Apr 1-20 → period ending Apr 20 → "April period" → month=4
        return { month: m0 + 1, year };
    }
}

function tsPeriodToDateRange(month, year) {
    const sm = month === 1 ? 12 : month - 1;
    const sy = month === 1 ? year - 1 : year;
    return {
        start: `${sy}-${String(sm).padStart(2,'0')}-21`,
        end:   `${year}-${String(month).padStart(2,'0')}-20`,
    };
}

function updateTsPeriodLabel() {
    const month = parseInt(document.getElementById('filterMonth')?.value);
    const year  = parseInt(document.getElementById('filterYear')?.value);
    if (!month || !year) return;
    const sm = month === 1 ? 12 : month - 1;
    const sy = month === 1 ? year - 1 : year;
    const el = document.getElementById('tsPeriodRange');
    if (el) el.textContent = `${21} ${TS_MONTHS_SHORT[sm - 1]} ${sy} - ${20} ${TS_MONTHS_SHORT[month - 1]} ${year}`;
}

function initializeDateFilters() {
    const p = tsCurrentPeriod();
    const yearEl = document.getElementById('filterYear');
    if (yearEl) yearEl.value = p.year;
    if (typeof setCustomDropdownValue === 'function') {
        setCustomDropdownValue('filterMonth', String(p.month));
    } else {
        const monthEl = document.getElementById('filterMonth');
        if (monthEl) monthEl.value = p.month;
    }
    updateTsPeriodLabel();

    // Do NOT restrict by date - load all timesheets by default
    currentFilters.start_date = null;
    currentFilters.end_date   = null;
}

function formatDate(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

// ✅ UPDATED: Dynamic field handling - WITH activity dropdown for Projects
function handleTimesheetTypeChange() {
    const selectedRadio = document.querySelector('input[name="timesheetType"]:checked');
    const selectedType = selectedRadio ? selectedRadio.value : 'support';

    const dynamicFieldsContainer = document.getElementById('dynamicFields');

    if (!dynamicFieldsContainer) {
        console.warn('dynamicFields element not found - skipping type change');
        return;
    }

    let fieldsHTML = '';

    const CHEVRON = `<svg class="custom-dd-arrow w-4 h-4 text-gray-400 transition-transform flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>`;
    const PRESENCE_ITEMS = `
        <button type="button" class="custom-dd-item w-full px-3 py-2 text-left text-sm text-gray-500 hover:bg-gray-50" data-value="">Select...</button>
        <button type="button" class="custom-dd-item w-full px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50" data-value="onsite">On-site</button>
        <button type="button" class="custom-dd-item w-full px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50" data-value="remote">Remote</button>`;

    if (selectedType === 'project' || selectedType === 'non_project') {
        fieldsHTML = `
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1.5">
                    Project <span class="text-red-500">*</span>
                </label>
                <div class="custom-dd w-full" data-fixed="true" data-onchange="onProjectSelected">
                    <button type="button" class="custom-dd-btn w-full px-3 py-2.5 border border-gray-200 rounded-md text-sm bg-gray-50 hover:bg-white transition-colors flex items-center justify-between gap-2">
                        <span class="custom-dd-label text-gray-500 truncate flex-1 text-left">Select a Project</span>
                        ${CHEVRON}
                    </button>
                    <div class="custom-dd-panel hidden bg-white border border-gray-200 rounded-md shadow-lg overflow-y-auto max-h-56">
                        <button type="button" class="custom-dd-item w-full px-3 py-2 text-left text-sm text-gray-500 hover:bg-gray-50" data-value="">Select a Project</button>
                    </div>
                    <input type="hidden" id="timesheetProjectId">
                </div>
                <p class="mt-1 text-xs text-gray-400">Active projects you are a member of</p>
            </div>

            <div id="projectActivityField">
                <label class="block text-xs font-semibold text-gray-600 mb-1.5">
                    Activity <span class="text-red-500">*</span>
                </label>
                <div class="custom-dd w-full" data-fixed="true">
                    <button type="button" class="custom-dd-btn w-full px-3 py-2.5 border border-gray-200 rounded-md text-sm bg-gray-50 hover:bg-white transition-colors flex items-center justify-between gap-2">
                        <span class="custom-dd-label text-gray-500 truncate flex-1 text-left">Select a project first</span>
                        ${CHEVRON}
                    </button>
                    <div class="custom-dd-panel hidden bg-white border border-gray-200 rounded-md shadow-lg overflow-y-auto max-h-56">
                        <button type="button" class="custom-dd-item w-full px-3 py-2 text-left text-sm text-gray-500 hover:bg-gray-50" data-value="">Select a project first</button>
                    </div>
                    <input type="hidden" id="timesheetActivity">
                </div>
                <p id="projectActivityHint" class="mt-1 text-xs text-gray-400">Only activities assigned to you and running on this date</p>
            </div>

            <div id="projectNonWorkingBox" class="hidden p-3 bg-amber-50 border border-amber-200 rounded-md">
                <p class="text-xs text-amber-800">
                    <i class="fas fa-calendar-times mr-1"></i>
                    <span id="projectNonWorkingText">Today is a non-working day, so no project activity is running.</span>
                    You can still log this timesheet without an activity - describe the work in <b>Activity Detail</b>.
                </p>
                <label class="mt-2 flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" id="timesheetWithoutActivity" class="w-4 h-4 text-amber-600 border-gray-300 rounded focus:ring-amber-500">
                    <span class="text-xs font-semibold text-amber-900">Log without activity</span>
                </label>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">
                        Presence <span class="text-red-500">*</span>
                    </label>
                    <div class="custom-dd w-full" data-fixed="true">
                        <button type="button" class="custom-dd-btn w-full px-3 py-2.5 border border-gray-200 rounded-md text-sm bg-gray-50 hover:bg-white transition-colors flex items-center justify-between gap-2">
                            <span class="custom-dd-label text-gray-500 flex-1 text-left">Select...</span>
                            ${CHEVRON}
                        </button>
                        <div class="custom-dd-panel hidden bg-white border border-gray-200 rounded-md shadow-lg overflow-y-auto max-h-48">${PRESENCE_ITEMS}</div>
                        <input type="hidden" id="timesheetPresence">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">
                        Location <span class="text-red-500">*</span>
                    </label>
                    <input type="text" id="timesheetLocation" required class="w-full px-3 py-2.5 border border-gray-200 rounded-md text-sm focus:ring-2 focus:ring-red-700 focus:border-transparent bg-gray-50" placeholder="e.g. Client office">
                </div>
            </div>

            <div id="projectGpsStatus" class="text-xs"></div>
        `;

        // Non Project: the same inputs minus Project / Activity (everything from the Presence row on).
        if (selectedType === 'non_project') {
            fieldsHTML = fieldsHTML.slice(fieldsHTML.indexOf('<div class="grid grid-cols-2 gap-3">'));
        }

    } else if (selectedType === 'support') {
        fieldsHTML = `
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1.5">
                    Ticket <span class="text-red-500">*</span>
                </label>
                <div class="custom-dd w-full" data-fixed="true" data-onchange="onSupportTicketSelected" data-searchable="true" data-search-placeholder="Search ticket number, customer, or description…">
                    <button type="button" class="custom-dd-btn w-full px-3 py-2.5 border border-gray-200 rounded-md text-sm bg-gray-50 hover:bg-white transition-colors flex items-center justify-between gap-2">
                        <span class="custom-dd-label text-gray-500 truncate flex-1 text-left">Select a Ticket</span>
                        ${CHEVRON}
                    </button>
                    <div class="custom-dd-panel hidden bg-white border border-gray-200 rounded-md shadow-lg overflow-y-auto max-h-56">
                        <button type="button" class="custom-dd-item w-full px-3 py-2 text-left text-sm text-gray-500 hover:bg-gray-50" data-value="">Select a Ticket</button>
                    </div>
                    <input type="hidden" id="timesheetTicket">
                </div>
            </div>

            <div class="bg-gray-50 rounded-lg border border-gray-200 p-2.5">
                <p class="text-xs font-semibold text-gray-400 mb-0.5">Customer</p>
                <p class="text-xs font-semibold text-gray-700 truncate" id="supportCustomer">-</p>
            </div>

            <label class="flex items-center gap-2.5 p-2.5 bg-gray-50 border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-100 transition-colors w-full">
                <input type="checkbox" id="supportOnSite"
                    class="w-4 h-4 text-purple-600 border-gray-300 rounded focus:ring-purple-600">
                <span class="text-xs font-semibold text-gray-700">On Site</span>
            </label>

            <div>
                <label for="supportLocation" class="block text-xs font-semibold text-gray-600 mb-1.5">
                    Location <span class="text-red-500">*</span>
                </label>
                <input type="text" id="supportLocation" maxlength="255" autocomplete="off"
                    placeholder="Where did you work? e.g. customer office, city"
                    class="w-full px-3 py-2.5 border border-gray-200 rounded-md text-sm focus:ring-2 focus:ring-red-700 focus:border-transparent bg-gray-50 hover:bg-white transition-colors">
            </div>

            <div id="projectGpsStatus" class="text-xs"></div>

            <p class="text-xs text-gray-400">Quota and Mandays are handled in Claim Mandays. Here you only record the work you did.</p>
        `;


    } else if (selectedType === 'office') {
        fieldsHTML = `
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">
                        Presence <span class="text-red-500">*</span>
                    </label>
                    <div class="custom-dd w-full" data-fixed="true">
                        <button type="button" class="custom-dd-btn w-full px-3 py-2.5 border border-gray-200 rounded-md text-sm bg-gray-50 hover:bg-white transition-colors flex items-center justify-between gap-2">
                            <span class="custom-dd-label text-gray-500 flex-1 text-left">Select...</span>
                            ${CHEVRON}
                        </button>
                        <div class="custom-dd-panel hidden bg-white border border-gray-200 rounded-md shadow-lg overflow-y-auto max-h-48">${PRESENCE_ITEMS}</div>
                        <input type="hidden" id="timesheetPresence">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">
                        Location <span class="text-red-500">*</span>
                    </label>
                    <input type="text" id="timesheetLocation" required class="w-full px-3 py-2.5 border border-gray-200 rounded-md text-sm focus:ring-2 focus:ring-red-700 focus:border-transparent bg-gray-50" placeholder="e.g. Office / Remote">
                </div>
            </div>
        `;

    }

    // Start/end time is now mandatory for every timesheet type (project, support, office).
    const timeBlock = document.getElementById('timesheetTimeBlock');
    if (timeBlock) timeBlock.style.display = '';

    // Support has an Activity Date and Total Working Hours instead of Submit Date / reporting period.
    const isSupportType = selectedType === 'support';
    document.getElementById('timesheetActivityDateBlock')?.classList.toggle('hidden', !isSupportType);
    document.getElementById('timesheetSubmitDateBlock')?.classList.toggle('hidden', isSupportType);
    const periodRow = document.getElementById('periodFieldRow');
    if (periodRow) periodRow.style.display = isSupportType ? 'none' : '';
    const submitDateInput = document.getElementById('timesheetDate');
    if (submitDateInput) submitDateInput.required = !isSupportType;
    const activityDateInput = document.getElementById('supportActivityDate');
    if (activityDateInput) {
        activityDateInput.required = isSupportType;
        activityDateInput.max = formatDate(new Date());
        if (isSupportType && !activityDateInput.value) activityDateInput.value = formatDate(new Date());
        activityDateInput.oninput = refreshSupportTotalHours;
        activityDateInput.onchange = () => { refreshSupportTotalHours(); tsApplyAttendanceTimes(); };
    }
    // Office / Non Project: a date typed or picked here suggests that day's attendance times.
    if (submitDateInput) submitDateInput.onchange = () => tsApplyAttendanceTimes();

    // Inject HTML and init custom dropdowns
    dynamicFieldsContainer.innerHTML = fieldsHTML;
    // On-site shows the project's location as the Location choice (see updateLocationSuggestions).
    document.getElementById('timesheetPresence')?.closest('.custom-dd')?.setAttribute('data-onchange', 'onTimesheetPresenceChange');
    if (typeof initCustomDropdowns === 'function') {
        initCustomDropdowns(dynamicFieldsContainer);
    }

    // Update description label and placeholder based on type
    const descLabel = document.querySelector('label[for="timesheetDescription"]');
    if (descLabel) {
        const labelText = { support: 'Work Description', project: 'Activity Detail', non_project: 'Activity Detail' }[selectedType] || 'Description';
        descLabel.innerHTML = `${labelText} <span class="text-red-500">*</span>`;
    }
    const timesheetDescEl = document.getElementById('timesheetDescription');
    if (timesheetDescEl) {
        timesheetDescEl.placeholder = {
            support: 'Describe what you did in this session',
            project: 'Describe the work you did',
            non_project: 'Describe the work you did (logging for an earlier day? mention the date here)',
        }[selectedType] || 'What did you work on?';
    }

    setTimeout(updateInputLimits, 0);

    // Now load data based on type (after DOM is updated)
    if (selectedType === 'project' || selectedType === 'non_project') {
        initProjectForm();
    } else {
        resetProjectFormState();
        if (selectedType === 'support') {
            loadTicketsForDropdown();
            refreshSupportTotalHours();
            _tsInitSupportGps();
        }
    }

    tsApplyAttendanceTimes();
}

// ── Project timesheet form ────────────────────────────────────────────────────
// Project timesheets are dated today, or on a date approved through Request Late
// Access > Back Date (an edit keeps its original date).
// Flow: context (non-working day + used time slots) → Project → Activity (only
// ones assigned to the user AND running on that date). On a weekend / public
// holiday no activity runs, so the user ticks "Log without activity" instead -
// likewise on a working day when the user is not assigned to any activity of
// the chosen project.
// The device GPS location is mandatory for a new project timesheet; an edit
// keeps the location captured at creation.

let _tsEditing       = null;   // timesheet object being edited (null = new)
let _tsBackdates     = [];     // approved Back Date { date, project_id, ... } for a new project entry
let _tsBackdate      = null;   // selected past date (YYYY-MM-DD) or null = today
let _tsDateFlowSeq   = 0;      // ignores late responses after the form changed
let _tsCtxSeq        = 0;      // same, for the date context request
let _tsProjectSeq    = 0;      // same, for the project list
let _tsProjectCtx    = null;   // { date, is_non_working_day, non_working_reason, booked }
let _tsProjectCtxReq = null;   // pending context promise (onProjectSelected awaits it)
let _tsNotAssigned   = false;  // selected project has no activity assigned to the user (working day)
let _tsGps           = null;   // { lat, lng, accuracy } from the device
let _tsGpsState      = 'idle'; // idle | pending | ok | denied | error | unsupported | kept

function _tsCsrf() {
    return document.querySelector('meta[name="csrf-token"]')?.content;
}

// Project, Non Project and Support all need a fresh device location. Editing keeps the one
// captured at creation: a Project / Non Project entry always has it, a Support entry only
// when it already holds a fix (an older one, or one converted from Office, gets one now).
function _tsNeedsGps(type) {
    if (type === 'support') return !(_tsEditing && _tsEditing.gps_latitude != null);
    return !_tsEditingProjectLike();
}

// Editing a Project or Non Project entry: its captured date and GPS fix are kept.
function _tsEditingProjectLike() {
    return !!(_tsEditing && (_tsEditing.delivery_projects_id || _tsEditing.is_non_project));
}

function _tsDdPanel(hiddenId) {
    const dd = document.getElementById(hiddenId)?.closest('.custom-dd');
    return dd ? (dd.querySelector('.custom-dd-panel') || dd._ddPanel) : null;
}

function _tsDdPlaceholder(hiddenId, text, cls = 'text-gray-500') {
    const panel = _tsDdPanel(hiddenId);
    if (panel) panel.innerHTML = `<button type="button" class="custom-dd-item w-full px-3 py-2 text-left text-sm ${cls} hover:bg-gray-50" data-value="">${escapeHtml(text)}</button>`;
    setCustomDropdownValue(hiddenId, '');
}

// Called by handleTimesheetTypeChange when the Project type is active.
function initProjectForm() {
    const dateField = document.getElementById('timesheetDate');
    const date = _tsEditingProjectLike() ? _tsEditing.date : formatDate(new Date());
    if (dateField) {
        dateField.value = date;
        dateField.readOnly = true;
        dateField.classList.add('cursor-not-allowed', 'text-gray-500');
    }
    document.getElementById('timesheetDateHint')?.classList.toggle('hidden', _tsEditingProjectLike());
    initBackdateField();

    // A late-exception period choice would move the date - not for project.
    const periodSel = document.getElementById('timesheetPeriodSelect');
    if (periodSel) periodSel.value = '';

    loadProjectFormContext(date);
    loadMyProjectsForTimesheet();

    if (_tsNeedsGps()) {
        requestTimesheetGps();
    } else {
        _tsGpsState = 'kept';
        renderGpsStatus();
    }
}

// Support asks for the device location too, the same way as Project.
function _tsInitSupportGps() {
    if (_tsNeedsGps('support')) {
        // A fix taken a moment ago (for example on the Project form) is reused.
        if (_tsGps) { _tsGpsState = 'ok'; renderGpsStatus(); }
        else requestTimesheetGps();
    } else {
        _tsGpsState = 'kept';
        renderGpsStatus();
    }
}

// Leaving project mode: unlock the date, forget used time slots.
function resetProjectFormState() {
    const dateField = document.getElementById('timesheetDate');
    if (dateField && _tsBackdate && !_tsEditing) dateField.value = formatDate(new Date());
    clearBackdateField();
    if (dateField) {
        dateField.readOnly = false;
        dateField.classList.remove('cursor-not-allowed', 'text-gray-500');
    }
    document.getElementById('timesheetDateHint')?.classList.add('hidden');
    _tsBooked = [];
    _tsProjectCtx = null;
    _tsProjectCtxReq = null;
    _tsNotAssigned = false;
    renderBookedTimes();
    _tsValidateTimeOrder();
}

// ── Submit Date: today or an approved Back Date ───────────────────────────
function clearBackdateField() {
    _tsDateFlowSeq++;
    _tsBackdate = null;
    _tsBackdates = [];
    document.getElementById('timesheetDate')?.classList.remove('hidden');
    ['timesheetDateSelectBox', 'timesheetBackdateHint', 'timesheetBackdateBadge', 'timesheetOverlapHint']
        .forEach(id => document.getElementById(id)?.classList.add('hidden'));
}

function _tsShortDate(value) {
    return new Date(value + 'T00:00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });
}

function _tsLongDate(value) {
    const d = new Date(value + 'T00:00:00');
    return `${d.toLocaleDateString('en-GB', { weekday: 'short' })}, ${d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })}`;
}

async function initBackdateField() {
    clearBackdateField();
    const type = document.querySelector('input[name="timesheetType"]:checked')?.value;
    if (type !== 'project') return;

    if (_tsEditing) {
        if (_tsEditing.is_backdated) {
            document.getElementById('timesheetBackdateBadge')?.classList.remove('hidden');
            showOverlapHint(_tsEditing.date);
        }
        return;
    }

    const seq = _tsDateFlowSeq;
    let rows = [];
    try {
        const res  = await fetch('/api/timesheets/backdate/available', { headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': _tsCsrf() }, credentials: 'same-origin' });
        const json = await res.json();
        rows = (res.ok && json.success) ? (json.data || []) : [];
    } catch (err) {
        console.error('Failed to load back date access', err);
    }
    if (seq !== _tsDateFlowSeq || !rows.length) return;

    _tsBackdates = rows;
    const today  = formatDate(new Date());
    const select = document.getElementById('timesheetDateSelect');
    const dates  = [...new Set(rows.map(r => r.date))];
    select.innerHTML = dates.map(d => `<option value="${d}">${_tsLongDate(d)} (back date)</option>`).join('')
        + `<option value="${today}">${_tsLongDate(today)} (today)</option>`;
    select.value = today;
    document.getElementById('timesheetDateSelectBox')?.classList.remove('hidden');
    document.getElementById('timesheetDate')?.classList.add('hidden');
    document.getElementById('timesheetDateHint')?.classList.add('hidden');
    showBackdateHint(null);
}

function showBackdateHint(date) {
    const hint = document.getElementById('timesheetBackdateHint');
    if (!hint) return;
    const shown = date ? _tsBackdates.filter(r => r.date === date) : _tsBackdates;
    const access = [...new Map(shown.map(r => [r.date, r])).values()]
        .map(r => `Access for ${r.date_short} valid until ${r.expires_label}.`).join(' ');
    hint.textContent = `Today plus dates approved via Request Back Date. ${access}`;
    hint.classList.remove('hidden');
}

function showOverlapHint(date) {
    const el = document.getElementById('timesheetOverlapHint');
    if (!el) return;
    el.textContent = date ? `. Must not overlap other entries on ${_tsShortDate(date)}.` : '';
    el.classList.toggle('hidden', !date);
}

function onTsSubmitDateChange(value) {
    _tsBackdate = value && value < formatDate(new Date()) ? value : null;
    const dateField = document.getElementById('timesheetDate');
    if (dateField) dateField.value = value;
    document.getElementById('timesheetBackdateBadge')?.classList.toggle('hidden', !_tsBackdate);
    showBackdateHint(_tsBackdate);
    showOverlapHint(_tsBackdate);

    // Booked times, working day, projects and activities all depend on the date.
    setCustomDropdownValue('timesheetProjectId', '');
    onProjectSelected();
    loadProjectFormContext(value);
    loadMyProjectsForTimesheet();
    tsApplyAttendanceTimes();
}

function loadProjectFormContext(date) {
    const params = new URLSearchParams({ date });
    if (_tsEditing?.id) params.set('exclude_id', _tsEditing.id);

    _tsProjectCtx = null;
    const ctxSeq = ++_tsCtxSeq;
    _tsProjectCtxReq = fetch(`/api/timesheets/project-form-context?${params}`, {
        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': _tsCsrf() },
        credentials: 'same-origin'
    })
        .then(r => r.json())
        .then(json => {
            if (ctxSeq !== _tsCtxSeq) return _tsProjectCtxReq;   // the date changed meanwhile
            _tsProjectCtx = json.success ? json.data : null;
            _tsBooked = (_tsProjectCtx?.booked || []).map(b => {
                const s = _tsParseTime(b.start), e = _tsParseTime(b.end);
                const label = [b.project_name, b.activity_name].filter(Boolean).join(' · ');
                return s && e ? { s: _tsToMins(s), e: _tsToMins(e), label } : null;
            }).filter(Boolean);
            renderBookedTimes();
            _tsValidateTimeOrder();
            return _tsProjectCtx;
        })
        .catch(err => {
            console.error('Failed to load project form context', err);
            _tsProjectCtx = null;
            return null;
        });

    return _tsProjectCtxReq;
}

// "Already used: 08:00-12:00 (Project A · Activity) …" under the time picker.
function renderBookedTimes() {
    const el = document.getElementById('timesheetBookedTimes');
    if (!el) return;
    if (!_tsBooked.length) {
        el.classList.add('hidden');
        el.innerHTML = '';
        return;
    }
    el.innerHTML = '<span class="font-semibold text-gray-600"><i class="fas fa-lock mr-1 text-gray-400"></i>Already used:</span> '
        + _tsBooked.map(b => `<span class="inline-block mr-2">${_tsFmtMins(b.s)}-${_tsFmtMins(b.e)}${b.label ? ` <span class="text-gray-400">(${escapeHtml(b.label)})</span>` : ''}</span>`).join('');
    el.classList.remove('hidden');
}

async function loadMyProjectsForTimesheet() {
    const panel = _tsDdPanel('timesheetProjectId');
    if (!panel) return;
    panel.innerHTML = '<button type="button" class="custom-dd-item w-full px-3 py-2 text-left text-sm text-gray-400 cursor-default" data-value="">Loading projects…</button>';

    const projectSeq = ++_tsProjectSeq;
    const includeId = _tsEditing?.delivery_projects_id;
    const url = '/api/timesheets/my-projects' + (includeId ? `?include_project_id=${encodeURIComponent(includeId)}` : '');

    try {
        const res  = await fetch(url, { headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': _tsCsrf() }, credentials: 'same-origin' });
        const json = await res.json();
        if (projectSeq !== _tsProjectSeq) return;   // the date changed meanwhile
        let projects = (res.ok && json.success) ? (json.data || []) : [];
        // A back date only works for the project it was approved for.
        const allowedIds = _tsBackdate ? _tsBackdates.filter(r => r.date === _tsBackdate).map(r => String(r.project_id)) : null;
        if (allowedIds) projects = projects.filter(p => allowedIds.includes(String(p.id)));

        if (!projects.length) {
            _tsDdPlaceholder('timesheetProjectId', 'No active project you are a member of');
            return;
        }

        _tsProjectsById = Object.fromEntries(projects.map(p => [String(p.id), p]));

        panel.innerHTML = '<button type="button" class="custom-dd-item w-full px-3 py-2 text-left text-sm text-gray-500 hover:bg-gray-50" data-value="">Select a Project</button>'
            + projects.map(p => {
                const client = p.client?.basic_data?.name_1 || '';
                return `<button type="button" class="custom-dd-item w-full px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50" data-value="${p.id}">${escapeHtml(p.name || ('Project #' + p.id))}${client ? ` <span class="text-gray-400">- ${escapeHtml(client)}</span>` : ''}</button>`;
            }).join('');

        if (includeId) {
            setCustomDropdownValue('timesheetProjectId', String(includeId));
            onProjectSelected();
        } else if (allowedIds && projects.length === 1) {
            setCustomDropdownValue('timesheetProjectId', String(projects[0].id));
            onProjectSelected();
        }
    } catch (err) {
        console.error('Failed to load projects', err);
        _tsDdPlaceholder('timesheetProjectId', 'Failed to load projects', 'text-red-500');
    }
}

// Project chosen → either list its activities running on the date, or (weekend /
// public holiday) offer "Log without activity".
async function onProjectSelected() {
    const projectId = document.getElementById('timesheetProjectId')?.value;
    updateLocationSuggestions();
    const actField  = document.getElementById('projectActivityField');
    const nwBox     = document.getElementById('projectNonWorkingBox');
    const actHint   = document.getElementById('projectActivityHint');
    if (!actField || !nwBox) return;

    _tsNotAssigned = false;

    if (!projectId) {
        actField.classList.remove('hidden');
        nwBox.classList.add('hidden');
        _tsDdPlaceholder('timesheetActivity', 'Select a project first');
        return;
    }

    const ctx = _tsProjectCtx || await _tsProjectCtxReq;

    if (ctx?.is_non_working_day) {
        actField.classList.add('hidden');
        setCustomDropdownValue('timesheetActivity', '');
        const txt = document.getElementById('projectNonWorkingText');
        if (txt) txt.textContent = `${formatDisplayDate(ctx.date)} is a non-working day (${ctx.non_working_reason || 'holiday'}), so no project activity is running.`;
        nwBox.classList.remove('hidden');
        const cb = document.getElementById('timesheetWithoutActivity');
        if (cb && _tsEditing?.is_without_activity) cb.checked = true;
        return;
    }

    nwBox.classList.add('hidden');
    actField.classList.remove('hidden');

    const panel = _tsDdPanel('timesheetActivity');
    if (!panel) return;
    panel.innerHTML = '<button type="button" class="custom-dd-item w-full px-3 py-2 text-left text-sm text-gray-400 cursor-default" data-value="">Loading activities…</button>';
    setCustomDropdownValue('timesheetActivity', '');

    const date = document.getElementById('timesheetDate')?.value || formatDate(new Date());
    try {
        const res  = await fetch(`/api/timesheets/my-activities/${encodeURIComponent(projectId)}?date=${encodeURIComponent(date)}`, {
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': _tsCsrf() },
            credentials: 'same-origin'
        });
        const json = await res.json();
        // The user may have switched project while this was loading.
        if (document.getElementById('timesheetProjectId')?.value !== projectId) return;

        const activities = (res.ok && json.success) ? (json.data || []) : [];

        // Not assigned to any activity of this project → no activity to pick,
        // so offer "Log without activity" (same as a non-working day).
        if (res.ok && json.success && json.has_assignment === false) {
            _tsNotAssigned = true;
            actField.classList.add('hidden');
            setCustomDropdownValue('timesheetActivity', '');
            const txt = document.getElementById('projectNonWorkingText');
            if (txt) txt.textContent = 'You are not assigned to any activity in this project.';
            nwBox.classList.remove('hidden');
            const cb = document.getElementById('timesheetWithoutActivity');
            if (cb && _tsEditing?.is_without_activity) cb.checked = true;
            return;
        }

        if (!activities.length) {
            _tsDdPlaceholder('timesheetActivity', 'No activity assigned to you is running on this date');
            if (actHint) actHint.textContent = `No activity of this project assigned to you runs on ${formatDisplayDate(date)}.`;
            return;
        }

        if (actHint) actHint.textContent = `Only activities assigned to you and running on ${formatDisplayDate(date)}`;
        panel.innerHTML = '<button type="button" class="custom-dd-item w-full px-3 py-2 text-left text-sm text-gray-500 hover:bg-gray-50" data-value="">Select an Activity</button>'
            + activities.map(a => {
                let label = escapeHtml(a.name);
                if (a.phase?.name) label += ` - ${escapeHtml(a.phase.name)}`;
                if (a.stage?.name) label += ` &gt; ${escapeHtml(a.stage.name)}`;
                return `<button type="button" class="custom-dd-item w-full px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50" data-value="${a.id}">${label}</button>`;
            }).join('');

        if (_pendingActivityPreselect) {
            setCustomDropdownValue('timesheetActivity', String(_pendingActivityPreselect));
            _pendingActivityPreselect = null;
        }
    } catch (err) {
        console.error('Failed to load activities', err);
        _tsDdPlaceholder('timesheetActivity', 'Failed to load activities', 'text-red-500');
    }
}

// ── Location rules for Project timesheets ─────────────────────────────────
// Remote: pick from a fixed list. On-site: the project's building location
// (Project > Location Information), not editable. Projects without one, and
// other presence values, keep free text. The server applies the same rules.
const TS_REMOTE_LOCATIONS = ['Rumah', 'Kantor EC'];
let _tsProjectsById = {};   // projects of the current user, keyed by id (from my-projects)

function onTimesheetPresenceChange() {
    updateLocationSuggestions();
}

// Penghitung karakter untuk batas isian timesheet Project (diatur di Timesheet Review > Settings).
function updateInputLimits() {
    const limits = window.tsInputLimits || {};
    const isProject = document.querySelector('input[name="timesheetType"]:checked')?.value === 'project';
    [['timesheetDescription', limits.description], ['timesheetLocation', limits.location]].forEach(([id, max]) => {
        const input = document.getElementById(id);
        if (!input) return;
        let counter = document.getElementById(id + 'Counter');
        if (!isProject || !max || input.hidden || input.readOnly) { counter?.remove(); return; }
        if (!counter) {
            counter = document.createElement('p');
            counter.id = id + 'Counter';
            input.insertAdjacentElement('afterend', counter);
        }
        const length = input.value.trim().length;
        counter.className = 'mt-1 text-xs text-right ' + (length > max ? 'text-red-600 font-semibold' : 'text-gray-400');
        counter.textContent = `${length}/${max} characters`;
        if (!input.dataset.limitBound) {
            input.dataset.limitBound = '1';
            input.addEventListener('input', updateInputLimits);
        }
    });
}

// Value saved on the entry being edited, while project and presence are unchanged.
function _tsSavedLocation(projectId, presence) {
    const t = _tsEditing;
    if (!t || String(t.delivery_projects_id) !== projectId || t.presence !== presence) return '';
    return (t.location || '').trim();
}

function updateLocationSuggestions() {
    const input = document.getElementById('timesheetLocation');
    if (!input) return;

    const type      = document.querySelector('input[name="timesheetType"]:checked')?.value;
    const projectId = String(document.getElementById('timesheetProjectId')?.value || '');
    const presence  = document.getElementById('timesheetPresence')?.value || '';
    const isProject = type === 'project' && projectId !== '';
    const building  = (_tsProjectsById[projectId]?.location_name || '').trim();
    const remote    = isProject && presence === 'remote';
    const fixed     = isProject && presence === 'onsite' && building !== '';

    let select = document.getElementById('timesheetLocationRemote');
    if (!select) {
        select = document.createElement('select');
        select.id = 'timesheetLocationRemote';
        select.className = input.className;
        select.addEventListener('change', () => { input.value = select.value; });
        // Wrapped, because select-enhance.js builds its dropdown next to the <select>.
        const holder = document.createElement('div');
        holder.appendChild(select);
        input.insertAdjacentElement('afterend', holder);
    }
    let hint = document.getElementById('timesheetLocationHint');
    if (!hint) {
        hint = document.createElement('p');
        hint.id = 'timesheetLocationHint';
        hint.className = 'mt-1 text-xs text-gray-400';
        select.closest('#timesheetLocation ~ div').insertAdjacentElement('afterend', hint);
    }

    if (remote) {
        // An older entry may hold another text; keep it selectable so editing does not erase it.
        const saved = _tsSavedLocation(projectId, presence);
        const list  = TS_REMOTE_LOCATIONS.concat(saved && !TS_REMOTE_LOCATIONS.includes(saved) ? [saved] : []);
        const current = list.includes(input.value.trim()) ? input.value.trim() : saved;
        select.innerHTML = ['', ...list]
            .map(v => `<option value="${escapeHtml(v)}">${v ? escapeHtml(v) : 'Select...'}</option>`).join('');
        select.value = current;
        input.value  = current;
    } else if (fixed) {
        input.value = _tsSavedLocation(projectId, presence) || building;
    } else if (input.readOnly || input.hidden) {
        input.value = _tsSavedLocation(projectId, presence);
    }

    input.hidden   = remote;
    select.closest('#timesheetLocation ~ div').hidden = !remote;
    input.required = !remote;
    input.readOnly = fixed;
    input.classList.toggle('cursor-not-allowed', fixed);
    input.classList.toggle('text-gray-500', fixed);
    hint.textContent = fixed
        ? 'Taken from the project location.'
        : (isProject && presence === 'onsite' ? 'This project has no Location Name yet, type the building name.' : '');
    updateInputLimits();
}

// Ask the browser for the device position (HTTPS + user permission required).
function requestTimesheetGps() {
    _tsGps = null;
    if (!window.isSecureContext || !navigator.geolocation) {
        _tsGpsState = 'unsupported';
        renderGpsStatus();
        return;
    }
    _tsGpsState = 'pending';
    renderGpsStatus();

    navigator.geolocation.getCurrentPosition(
        pos => {
            _tsGps = {
                lat: pos.coords.latitude,
                lng: pos.coords.longitude,
                accuracy: pos.coords.accuracy != null ? Math.round(pos.coords.accuracy) : null,
            };
            _tsGpsState = 'ok';
            renderGpsStatus();
        },
        err => {
            _tsGpsState = err.code === err.PERMISSION_DENIED ? 'denied' : 'error';
            renderGpsStatus();
        },
        { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 }
    );
}

function renderGpsStatus() {
    const el = document.getElementById('projectGpsStatus');
    if (!el) return;

    const retry = '<button type="button" onclick="requestTimesheetGps()" class="font-semibold underline hover:no-underline">try again</button>';
    let html = '';
    switch (_tsGpsState) {
        case 'pending':
            html = '<div class="flex items-center gap-1.5 text-gray-500"><i class="fas fa-spinner fa-spin"></i>Getting your device location…</div>';
            break;
        case 'ok':
            html = `<div class="flex items-center gap-1.5 text-green-700"><i class="fas fa-map-marker-alt"></i>Device location captured${_tsGps?.accuracy != null ? ` (±${_tsGps.accuracy} m)` : ''}</div>`;
            break;
        case 'kept': {
            const addr = _tsEditing?.gps_address;
            html = `<div class="flex items-start gap-1.5 text-gray-500"><i class="fas fa-map-marker-alt mt-0.5"></i><span>Using the location captured when this timesheet was created${addr ? `: ${escapeHtml(addr)}` : ''}</span></div>`;
            break;
        }
        case 'denied':
            html = `<div class="p-2.5 bg-red-50 border border-red-200 rounded-md text-red-700"><i class="fas fa-map-marker-alt mr-1"></i>
                Location access is blocked. Allow location for this site in your browser (click the lock icon next to the address bar → Location → Allow), then ${retry}.
                <div class="mt-1 text-red-600">A timesheet cannot be saved without your device location.</div></div>`;
            break;
        case 'unsupported':
            html = `<div class="p-2.5 bg-red-50 border border-red-200 rounded-md text-red-700"><i class="fas fa-map-marker-alt mr-1"></i>
                This browser cannot provide your location (location needs a secure HTTPS connection). A timesheet cannot be saved without it.</div>`;
            break;
        case 'error':
            html = `<div class="p-2.5 bg-amber-50 border border-amber-200 rounded-md text-amber-800"><i class="fas fa-exclamation-triangle mr-1"></i>
                Could not get your location. Make sure location (GPS) is turned on for your device, then ${retry}.</div>`;
            break;
    }
    el.innerHTML = html;
}

// Load only USER'S tickets (like support.blade.php)
async function loadTicketsForDropdown() {
    const hidden = document.getElementById('timesheetTicket');
    const dd     = hidden?.closest('.custom-dd');
    const panel  = dd?.querySelector('.custom-dd-panel') || dd?._ddPanel;

    try {
        // Keep the currently-edited ticket selectable even if its remaining MD is now 0
        // (its own consumption is part of that 0) - the endpoint always includes it.
        const includeParam = _pendingTicketPreselect ? `?include_ticket_id=${encodeURIComponent(_pendingTicketPreselect)}` : '';
        const response = await fetch(`/api/tickets/my-for-timesheet${includeParam}`, {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'X-Requested-With': 'XMLHttpRequest'
            },
            credentials: 'same-origin'
        });

        if (response.ok) {
            const data = await response.json();

            if (panel && data.success && data.data) {
                const allTickets = data.data;
                myTicketsCache = allTickets;

                // Sort by ticket_id descending (newest first)
                allTickets.sort((a, b) => b.ticket_id - a.ticket_id);

                let itemsHtml;
                if (allTickets.length === 0) {
                    itemsHtml = '<button type="button" class="custom-dd-item w-full px-3 py-2 text-left text-sm text-gray-500 cursor-default" data-value="">No tickets with approved Mandays quota</button>';
                } else {
                    itemsHtml = '<button type="button" class="custom-dd-item w-full px-3 py-2 text-left text-sm text-gray-500 hover:bg-gray-50" data-value="">Select a Ticket</button>';
                    allTickets.forEach(ticket => {
                        const ticketLabel  = ticket.ticket_number || `#${ticket.ticket_id}`;
                        const customerCode = ticket.customer?.customer_code || ticket.customer?.customer_name || '';
                        const description  = ticket.description || '';
                        const labelText    = `${ticketLabel} - ${customerCode} - ${description}`;
                        itemsHtml += `<button type="button" class="custom-dd-item w-full px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50" data-value="${ticket.ticket_id}">${labelText}</button>`;
                    });
                }

                // Rebuild only the item buttons - a plain `panel.innerHTML = itemsHtml`
                // would also wipe out the sticky search box + empty-state that
                // _injectSearch() wired up at dropdown init, silently killing search
                // the moment tickets finish loading. Preserve those nodes instead.
                const searchWrap = panel.querySelector('.custom-dd-search-wrap');
                const emptyEl    = panel.querySelector('.custom-dd-empty');
                panel.innerHTML = '';
                if (searchWrap) panel.appendChild(searchWrap);
                panel.insertAdjacentHTML('beforeend', itemsHtml);
                if (emptyEl) panel.appendChild(emptyEl);

                if (allTickets.length === 0) return;

                // Pre-select ticket if coming from editTimesheet()
                if (_pendingTicketPreselect) {
                    const preselectId = String(_pendingTicketPreselect);
                    _pendingTicketPreselect = null;
                    setCustomDropdownValue('timesheetTicket', preselectId);
                    if (hidden && hidden.value === preselectId) {
                        onSupportTicketSelected();
                    }
                }
            }
        }
    } catch (error) {
        console.error('Error loading tickets:', error);
        if (panel) {
            panel.innerHTML = '<button type="button" class="custom-dd-item w-full px-3 py-2 text-left text-sm text-red-500 cursor-default" data-value="">Failed to load tickets</button>';
        }
    }
}

// Show the customer of the selected support ticket. Quota and remaining MD are not part of
// the timesheet any more: they live in Claim Mandays.
// Called via data-onchange (no argument) - reads ticket ID from the hidden input.
function onSupportTicketSelected() {
    const ticketId   = document.getElementById('timesheetTicket')?.value || null;
    const customerEl = document.getElementById('supportCustomer');
    if (!customerEl) return;

    const ticket = ticketId ? myTicketsCache.find(t => String(t.ticket_id) === String(ticketId)) : null;
    customerEl.textContent = ticket?.customer?.customer_name || '-';
}

// ── Period selector for late-exception users ──────────────────────────────────

let _cachedLateExceptions = null; // null = not yet fetched

/**
 * Fetch late exceptions for the current user (once per page load) and populate
 * the #periodFieldRow container in the timesheet modal.
 *
 * - If the user has active late exceptions: show a <select> listing each
 *   exception period + the active period (if any). Picking a period pre-fills
 *   the date to the last day of that period so the submission is valid.
 * - Otherwise: show the active period label as read-only info.
 */
async function loadPeriodSelector() {
    const container = document.getElementById('periodFieldRow');
    if (!container) return;

    // Show loading state
    container.innerHTML = '';
    container.classList.add('hidden');

    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;

    try {
        // Fetch exceptions (cache after first load)
        if (_cachedLateExceptions === null) {
            const res  = await fetch('/api/timesheets/my-late-exceptions', {
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                credentials: 'same-origin'
            });
            const json = await res.json();
            _cachedLateExceptions = (res.ok && json.success) ? json.data : [];
        }

        const exceptions = _cachedLateExceptions;

        if (exceptions.length > 0) {
            // Build dropdown: active period + exception periods
            const activePeriod = await fetch('/api/periods/active', {
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                credentials: 'same-origin'
            }).then(r => r.ok ? r.json() : null).then(d => d?.data ?? null).catch(() => null);

            let options = '';
            if (activePeriod) {
                const label = new Date(activePeriod.year, activePeriod.month - 1, 1)
                    .toLocaleString('en', { month: 'long', year: 'numeric' });
                options += `<option value="" data-start="${activePeriod.start_date ?? ''}" data-end="${activePeriod.end_date ?? ''}">
                    ${label} (Active Period)
                </option>`;
            }
            exceptions.forEach(ex => {
                options += `<option value="${ex.period_id}" data-start="${ex.period_start ?? ''}" data-end="${ex.period_end ?? ''}">
                    ${ex.period_label} (Late Access)
                </option>`;
            });

            container.innerHTML = `
                <label class="block text-sm font-medium text-gray-700 mb-1.5">
                    Reporting Period
                    <span class="ml-1.5 text-xs font-normal text-amber-600 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded">Late access granted</span>
                </label>
                <select id="timesheetPeriodSelect"
                    class="w-full px-3 py-2.5 border border-amber-300 rounded-lg text-sm focus:ring-2 focus:ring-amber-500 focus:border-transparent bg-amber-50"
                    onchange="onPeriodSelected(this)">
                    ${options}
                </select>
                <p class="mt-1 text-xs text-gray-500">Select the period you want to log hours into. The date will be adjusted automatically.</p>
            `;
            container.classList.remove('hidden');

        } else {
            // No exceptions - show active period as info
            const activePeriod = await fetch('/api/periods/active', {
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                credentials: 'same-origin'
            }).then(r => r.ok ? r.json() : null).then(d => d?.data ?? null).catch(() => null);

            if (activePeriod) {
                const label = new Date(activePeriod.year, activePeriod.month - 1, 1)
                    .toLocaleString('en', { month: 'long', year: 'numeric' });
                container.innerHTML = `
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Reporting Period</label>
                    <div class="w-full px-3 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-600">
                        <i class="fas fa-calendar-alt mr-1.5 text-gray-400"></i>${label}
                    </div>
                `;
                container.classList.remove('hidden');
            }
        }
    } catch (e) {
        console.error('Failed to load period selector', e);
    }
}

/**
 * When a period is selected from the dropdown, pre-fill the date to
 * the end of that period (since the user is submitting late).
 */
function onPeriodSelected(select) {
    const opt       = select.options[select.selectedIndex];
    const endDate   = opt?.dataset?.end;
    const startDate = opt?.dataset?.start;
    const dateField = document.getElementById('timesheetDate');
    if (!dateField || !endDate) return;

    // Project timesheets are always dated today - a late period doesn't apply.
    if (['project', 'non_project'].includes(document.querySelector('input[name="timesheetType"]:checked')?.value)) {
        select.value = '';
        showNotification('This selector does not apply to Project or Non Project timesheets. To log Project work on an earlier day, use Request Late Access and choose Back Date.', 'info');
        return;
    }

    const today    = formatDate(new Date());
    const isActive = !select.value; // empty value = active period

    if (isActive) {
        // Active period - keep today's date if it falls in the range, else use today
        dateField.value = today;
    } else {
        // Late exception period - set to end date of that period
        dateField.value = endDate;
    }
    tsApplyAttendanceTimes();
}

// ── Server-side paging ──────────────────────────────────────────────────────
// The own-timesheet table asks the server for one page at a time (GET /api/timesheets?page=N) and
// sends every filter and the sort with it, so the cost of opening or filtering the table does not
// grow with the number of timesheets. The approval views (isApprovalMode / isHoSMode) keep loading
// their whole list. In server mode `timesheets` and `filteredTimesheets` both hold only the rows of
// the page on screen; the totals, stat cards and Period options come from the server.
let _tsServerStats   = null;   // { all: {...}, support: {...} } counts over the loaded date range
let _tsServerPeriods = [];     // [{year, month}] claim periods present in that range, newest first
let _tsServerMeta    = { total: 0, page: 1, last_page: 1 };
let _tsReqSeq        = 0;      // a slower, older response never overwrites a newer one
let _tsFetchTimer    = null;

function _tsServerMode() {
    return !(window.isApprovalMode || window.isHoSMode);
}

// The screen's filters as the server understands them (no paging); also what Export sends.
function _tsListParams() {
    const val = id => (document.getElementById(id)?.value || '').trim();
    const p = {};
    if (currentFilters.start_date) p.start_date = currentFilters.start_date;
    if (currentFilters.end_date)   p.end_date   = currentFilters.end_date;
    const type = currentFilters.type_filter || window.lockedType || '';
    if (type)                       p.f_type        = type;
    if (currentFilters.status)      p.f_card_status = currentFilters.status;
    if (val('colFilterTsStatus'))   p.f_status      = val('colFilterTsStatus');
    if (val('colFilterTsEmployee')) p.f_employee    = val('colFilterTsEmployee');
    if (val('colFilterTsActivityType')) p.f_activity = val('colFilterTsActivityType');
    if (val('colFilterTsTicket'))   p.f_ticket      = val('colFilterTsTicket');
    if (val('colFilterTsProject'))  p.f_project     = val('colFilterTsProject');
    if (val('colFilterTsCustomer')) p.f_customer    = val('colFilterTsCustomer');
    if (val('colFilterTsPeriod'))   p.f_period      = val('colFilterTsPeriod');
    if (val('colFilterTsType'))     p.f_ticket_type = val('colFilterTsType');
    if (val('colFilterTsKind'))      p.f_kind        = val('colFilterTsKind');
    if (val('colFilterTsTime'))      p.f_time        = val('colFilterTsTime');
    if (val('colFilterTsDurationMin')) p.f_dur_min   = val('colFilterTsDurationMin');
    if (val('colFilterTsDurationMax')) p.f_dur_max   = val('colFilterTsDurationMax');
    if (val('colFilterTsDesc'))      p.f_desc        = val('colFilterTsDesc');
    if (val('tsDateFrom'))          p.f_date_from   = val('tsDateFrom');
    if (val('tsDateTo'))            p.f_date_to     = val('tsDateTo');
    p.sort = tsSortKey;
    p.dir  = tsSortDir;
    return p;
}

// Print / PDF: the rows the table shows with its current filters and sort (POST /api/timesheets/print).
// The PDF opens in a new tab, where the browser's own viewer prints or saves it. The server limits
// the rows to what this user may see and checks Menu Access > Timesheets > Export Timesheet.
async function printTimesheetsPdf() {
    const serverMode = _tsServerMode();
    const count = serverMode ? (_tsServerMeta.total || 0) : (filteredTimesheets || []).length;
    if (!count) {
        showNotification('No timesheets to print for the current filters.', 'error');
        return;
    }

    const btn = document.getElementById('btnTsPrint');
    const origHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin text-xs"></i> Preparing...';
    }
    const win = window.open('', '_blank');   // opened now, while the click still counts, then pointed at the PDF
    if (win) win.document.title = 'Timesheets';

    const scope = serverMode ? { list: _tsListParams() } : { ids: filteredTimesheets.map(t => t.id) };
    try {
        const res = await fetch('/api/timesheets/print', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json','X-CSRF-TOKEN': _tsCsrf() || '' },
            credentials: 'same-origin',
            body: JSON.stringify(scope),
        });
        if (!res.ok) throw new Error((await res.json().catch(() => ({}))).message || 'Could not create the PDF.');

        const url = URL.createObjectURL(new Blob([await res.blob()], { type: 'application/pdf' }));
        if (win) {
            win.location.href = url;
        } else {
            const a = document.createElement('a');
            a.href = url;
            a.download = 'TIMESHEET_' + new Date().toLocaleDateString('id-ID').replace(/\//g, '') + '.pdf';
            a.click();
        }
        setTimeout(() => URL.revokeObjectURL(url), 60000);
    } catch (e) {
        if (win) win.close();
        showNotification(e.message || 'Could not create the PDF.', 'error');
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    }
}

async function fetchTimesheetPage() {
    const seq = ++_tsReqSeq;
    try {
        const params = new URLSearchParams(_tsListParams());
        params.append('page', currentPage);
        params.append('per_page', itemsPerPage);

        const response = await fetch(`/api/timesheets?${params}`);
        const data = await response.json();
        if (seq !== _tsReqSeq) return;   // a newer request is already on its way

        if (!data.success) {
            showEmptyState();
            showNotification('Failed to load timesheets', 'error');
            return;
        }
        timesheets          = data.data;
        filteredTimesheets  = data.data;
        _tsServerMeta       = data.meta;
        _tsServerStats      = data.stats;
        _tsServerPeriods    = data.periods || [];
        currentPage         = data.meta.page;

        _populateTsPeriodDd();
        updateSupportMdSummary(currentFilters.type_filter || window.lockedType || '');
        updateStatCards(timesheets);
        renderTimesheetRows();
    } catch (error) {
        if (seq !== _tsReqSeq) return;
        showEmptyState();
        showNotification('An error occurred while loading timesheets', 'error');
    }
}

// Filters that change while the user types are batched into one request.
function _tsFetchSoon() {
    clearTimeout(_tsFetchTimer);
    _tsFetchTimer = setTimeout(fetchTimesheetPage, 200);
}

async function loadTimesheets() {
    if (_tsServerMode()) {
        currentPage = 1;
        return fetchTimesheetPage();
    }
    try {
        const params = new URLSearchParams();
        if (currentFilters.start_date) params.append('start_date', currentFilters.start_date);
        if (currentFilters.end_date) params.append('end_date', currentFilters.end_date);
        if (currentFilters.status) params.append('status', currentFilters.status);
        
        const response = await fetch(`/api/timesheets?${params}`);
        const data = await response.json();
        
        if (data.success) {
            timesheets = data.data;
            currentPage = 1;
            applyStatusFilter();
            updateStatCards(timesheets);
        } else {
            showEmptyState();
            showNotification('Failed to load timesheets', 'error');
        }
    } catch (error) {
        showEmptyState();
        showNotification('An error occurred while loading timesheets', 'error');
    }
}

async function loadStatistics() {
    // Stats are computed client-side from the loaded timesheets array
    updateStatCards(timesheets);
}

// Update all stat cards from the full timesheets array (not filtered)
let _statCardsSupport = null;   // true while the Support tab is active (see _syncSupportStatCards)
function updateStatCards(all) {
    let total, draft, submitted, approved, rejected;
    if (_tsServerMode() && _tsServerStats) {
        // The server counted the whole range; Support tab counts Support entries only.
        ({ total, draft, submitted, approved, rejected } = _statCardsSupport ? _tsServerStats.support : _tsServerStats.all);
    } else {
        if (_statCardsSupport) all = all.filter(_isSupportRow);   // Support tab counts Support entries only
        total = all.length;
        draft = all.filter(t => t.status === 'draft').length;
        submitted = all.filter(t => t.status === 'submitted').length;
        approved = all.filter(t => t.status === 'approved').length;
        rejected = all.filter(t => t.status === 'rejected').length;
    }

    const el = id => document.getElementById(id);
    if (el('statTotal'))         el('statTotal').textContent         = total;
    if (el('statDraftCount'))    el('statDraftCount').textContent    = draft;
    if (el('statSubmittedCount'))el('statSubmittedCount').textContent= submitted;
    if (el('statApprovedCount')) el('statApprovedCount').textContent = approved;
    if (el('statRejectedCount')) el('statRejectedCount').textContent = rejected;
}

// Fill the Period dropdown (Support layout) with the distinct claim periods present in the
// loaded data, newest first. Skipped when the set is unchanged; a prior selection is kept.
let _tsPeriodDdSig = '';
function _populateTsPeriodDd() {
    const panel  = document.querySelector('#ddColFilterTsPeriod .custom-dd-panel');
    const hidden = document.getElementById('colFilterTsPeriod');
    if (!panel || !hidden) return; // Period dropdown only exists in the Support layout

    let periods;
    if (_tsServerMode()) {
        periods = _tsServerPeriods;   // already distinct and newest first
    } else {
        const seen = new Map();
        (timesheets || []).forEach(t => {
            const p = tsSupportPeriod(t);
            if (p) seen.set(p.year * 100 + p.month, p);
        });
        periods = [...seen.entries()].sort((a, b) => b[0] - a[0]).map(e => e[1]);
    }

    // A fresh thead swap leaves only the "All" item: repopulate even if the set is unchanged.
    const sig = periods.map(p => p.year + '-' + p.month).join(',');
    if (sig === _tsPeriodDdSig && panel.querySelectorAll('.custom-dd-item').length === periods.length + 1) return;
    _tsPeriodDdSig = sig;

    const prev = hidden.value;
    let html = `<button type="button" class="${DD_ITEM}" data-value="">All</button>`;
    periods.forEach(p => { html += `<button type="button" class="${DD_ITEM}" data-value="${p.year}-${p.month}">${String(p.month).padStart(2, '0')}/${p.year}</button>`; });
    panel.innerHTML = html;
    setCustomDropdownValue('colFilterTsPeriod', (prev && periods.some(p => (p.year + '-' + p.month) === prev)) ? prev : '');
}

// Apply all client-side filters and re-render
function applyStatusFilter() {
    if (_tsServerMode()) {   // the server applies the filters and sort; see fetchTimesheetPage()
        _tsFetchSoon();
        return;
    }
    _populateTsPeriodDd();   // keep Period dropdown options in sync with the loaded data
    let result = timesheets;

    // 1. Type tab filter
    const activeType = currentFilters.type_filter || window.lockedType || '';
    if (activeType === 'project') {
        result = result.filter(t => !!t.delivery_projects_id);
    } else if (activeType === 'non_project') {
        result = result.filter(t => !!t.is_non_project);
    } else if (activeType === 'support') {
        result = result.filter(t => !t.delivery_projects_id && !!t.ticket_id);
    } else if (activeType === 'office') {
        result = result.filter(t => !t.delivery_projects_id && !t.ticket_id && !t.is_non_project);
    }

    // 2. Stat card status filter (overridden by column Status filter when set)
    if (currentFilters.status) {
        result = result.filter(t => t.status === currentFilters.status);
    }

    // 3. Column filters - read from new IDs
    const colEmp      = (document.getElementById('colFilterTsEmployee')?.value    || '').toLowerCase().trim();
    const colStatus   =  document.getElementById('colFilterTsStatus')?.value      || '';
    const colActType  = (document.getElementById('colFilterTsActivityType')?.value || '').toLowerCase().trim();
    const colTicket   = (document.getElementById('colFilterTsTicket')?.value      || '').toLowerCase().trim();
    const colProject  = (document.getElementById('colFilterTsProject')?.value     || '').toLowerCase().trim();
    const colCustomer = (document.getElementById('colFilterTsCustomer')?.value    || '').toLowerCase().trim();
    const colPeriod   =  document.getElementById('colFilterTsPeriod')?.value       || '';
    const colType     =  document.getElementById('colFilterTsType')?.value         || '';

    if (colEmp)      result = result.filter(t => (t.employee_name || '').toLowerCase().includes(colEmp));
    if (colStatus)   result = result.filter(t => t.status === colStatus);
    // Activity column: the search matches what the column shows (presence, place, address, activity, claim).
    if (colActType)  result = result.filter(t => (t.activity_type || '').toLowerCase().includes(colActType)
                                                  || (t.description || '').toLowerCase().includes(colActType)
                                                  || _tsActivityText(t).includes(colActType));
    // Project/Ticket column: the search also matches the project name and the customer shown in it.
    if (colTicket)   result = result.filter(t => [t.ticket_number, t.project_name, t.customer_name].some(v => (v || '').toLowerCase().includes(colTicket)));
    if (colProject)  result = result.filter(t => (t.project_name || '').toLowerCase().includes(colProject));
    if (colCustomer) result = result.filter(t => (t.customer_name || '').toLowerCase().includes(colCustomer));
    if (colPeriod)   result = result.filter(t => { const p = tsSupportPeriod(t); return !!p && (p.year + '-' + p.month) === colPeriod; });
    if (colType)     result = result.filter(t => t.ticket_id && (colType === 'internal' ? t.ticket_type === 'Internal' : t.ticket_type !== 'Internal'));

    // Header filters of the approval table: Type, Time, Duration, Description, Action By.
    const val = id => (document.getElementById(id)?.value || '').trim();
    const colKind = val('colFilterTsKind'), colTime = val('colFilterTsTime').toLowerCase(), colDesc = val('colFilterTsDesc').toLowerCase(), colBy = val('colFilterTsActionBy').toLowerCase();
    const durMin = val('colFilterTsDurationMin'), durMax = val('colFilterTsDurationMax');
    if (colKind) result = result.filter(t => _tsKindOf(t) === colKind);
    if (colTime) result = result.filter(t => tsTimeRange(t).toLowerCase().includes(colTime));
    if (colDesc) result = result.filter(t => (t.description || '').toLowerCase().includes(colDesc));
    if (colBy)   result = result.filter(t => (_tsActionByName(t) || '').toLowerCase().includes(colBy));
    if (durMin !== '' && !isNaN(durMin)) result = result.filter(t => (t.duration_minutes || 0) / 60 >= Number(durMin) - 1e-9);
    if (durMax !== '' && !isNaN(durMax)) result = result.filter(t => (t.duration_minutes || 0) / 60 <= Number(durMax) + 1e-9);

    // Date range filter (Date column From/To - sama seperti view ticket)
    const dateFrom = document.getElementById('tsDateFrom')?.value || '';
    const dateTo   = document.getElementById('tsDateTo')?.value   || '';
    if (dateFrom) result = result.filter(t => (t.date || '').slice(0, 10) >= dateFrom);
    if (dateTo)   result = result.filter(t => (t.date || '').slice(0, 10) <= dateTo);

    // 4. Sort
    // One comparator per sortable column; numbers compare as numbers, text without regard to case.
    const sorters = {
        date:        t => (t.date ? new Date(t.date).getTime() : 0),
        employee:    t => (t.employee_name || '').toLowerCase(),
        kind:        t => _tsKindOf(t),
        time:        t => String(t.start_time || ''),
        duration:    t => Number(t.duration_minutes || 0),
        project:     t => (t.project_name || t.ticket_number || '').toLowerCase(),
        activity:    t => _tsActivityText(t),
        description: t => (t.description || '').toLowerCase(),
        status:      t => String(t.status || ''),
        actionBy:    t => (_tsActionByName(t) || '').toLowerCase(),
    };
    const keyOf = sorters[tsSortKey];
    if (keyOf) {
        const dir = tsSortDir === 'asc' ? 1 : -1;
        result = [...result].sort((a, b) => {
            const x = keyOf(a), y = keyOf(b);
            const c = (typeof x === 'number' && typeof y === 'number') ? x - y : String(x).localeCompare(String(y));
            return dir * c;
        });
    }

    filteredTimesheets = result;
    updateSupportMdSummary(activeType);
    renderTimesheetRows();
}

// Support tab: show the hint that points to Claim Mandays (quota and MD live there now).
function updateSupportMdSummary(activeType) {
    const show = activeType === 'support';
    const wrap = document.getElementById('supportClaimHint');
    if (wrap) {
        wrap.classList.toggle('hidden', !show);
        wrap.classList.toggle('flex', show);
    }
    _syncSupportStatCards(show);
}

// On the Support tab the cards count Support entries only and use claim wording
// (Not claimed / Claim pending / Claimed); other tabs keep the original labels and counts.
function _syncSupportStatCards(show) {
    if (_statCardsSupport === show) return;
    _statCardsSupport = show;
    const map = { cardDraft: 'draft', cardSubmitted: 'submitted', cardApproved: 'approved', cardRejected: 'rejected' };
    Object.keys(map).forEach(id => {
        const p = document.querySelector('#' + id + ' p.uppercase');
        if (!p) return;
        if (!p.dataset.orig) p.dataset.orig = p.textContent.trim();
        p.textContent = show ? SUPPORT_STATUS_LABEL[map[id]] : p.dataset.orig;
    });
    updateStatCards(timesheets || []);
}

// 12 → "12", 12.5 → "12.5", 12.25 → "12.25" - round to 2 decimals first (avoids
// floating-point noise like 12.299999999996) then drop trailing zeros.
function formatMdTrim(num) {
    return parseFloat((Number(num) || 0).toFixed(2)).toString();
}

// Called by custom-dd data-onchange and text panel oninput
function applyColFilter() {
    currentPage = 1;
    // Sync stat card highlight with Status column filter
    const colStatus = document.getElementById('colFilterTsStatus')?.value || '';
    if (colStatus !== currentFilters.status) {
        currentFilters.status = '';
        const cardIds = ['cardAll', 'cardDraft', 'cardSubmitted', 'cardApproved', 'cardRejected'];
        cardIds.forEach(id => {
            const c = document.getElementById(id);
            if (!c) return;
            c.classList.remove('border-2', 'border-red-600');
            c.classList.add('border', 'border-gray-200');
        });
        const mapToCard = { draft: 'cardDraft', submitted: 'cardSubmitted', approved: 'cardApproved', rejected: 'cardRejected' };
        const activeCard = document.getElementById(colStatus ? (mapToCard[colStatus] || 'cardAll') : 'cardAll');
        if (activeCard) {
            activeCard.classList.remove('border', 'border-gray-200');
            activeCard.classList.add('border-2', 'border-red-600');
        }
    }
    _updateTsFilterIcons();
    applyStatusFilter();
}

// ── Sort & panel helpers ────────────────────────────────────────────────────

// Klik header → toggle langsung antara descending (default) ↔ ascending.
function toggleTsSort(key) {
    // Ganti kolom sort → mulai dari ascending; kolom sama → toggle arah.
    if (tsSortKey === key) {
        tsSortDir = tsSortDir === 'asc' ? 'desc' : 'asc';
    } else {
        tsSortKey = key;
        tsSortDir = 'asc';
    }
    _updateTsSortVisuals();
    closeTsTextPanelAll();
    currentPage = 1;
    applyStatusFilter();
}

function toggleTsDateSort() { toggleTsSort('date'); }
function toggleTsEmpSort()  { toggleTsSort('employee'); }

function _updateTsSortVisuals() {
    const dateIcon = document.getElementById('tsSortDateIcon');
    if (dateIcon) {
        dateIcon.textContent = tsSortKey === 'date' ? (tsSortDir === 'asc' ? '↑' : '↓') : '↓';
        dateIcon.classList.toggle('text-red-500', tsSortKey === 'date');
        dateIcon.classList.toggle('text-gray-300', tsSortKey !== 'date');
    }
    document.querySelectorAll('[data-ts-sort]').forEach(el => {
        const on = el.dataset.tsSort === tsSortKey;
        el.textContent = on ? (tsSortDir === 'asc' ? '↑' : '↓') : '⇅';
        el.classList.toggle('text-red-500', on);
        el.classList.toggle('text-gray-300', !on);
    });
    const empIcon = document.getElementById('tsSortEmpIcon');
    if (empIcon) {
        empIcon.textContent = tsSortKey === 'employee' ? (tsSortDir === 'asc' ? '↑' : '↓') : '⇅';
        empIcon.classList.toggle('text-red-500', tsSortKey === 'employee');
        empIcon.classList.toggle('text-gray-300', tsSortKey !== 'employee');
    }
}

function _updateTsFilterIcons() {
    [['Employee', 'colFilterTsEmployee'], ['Ticket', 'colFilterTsTicket'], ['Customer', 'colFilterTsCustomer'], ['ActivityType', 'colFilterTsActivityType'], ['Project', 'colFilterTsProject']].forEach(([key, id]) => {
        const icon  = document.getElementById('tsTextIcon_' + key);
        const input = document.getElementById(id);
        if (!icon) return;
        const active = !!(input?.value);
        icon.classList.toggle('text-red-500', active);
        icon.classList.toggle('text-gray-300', !active);
    });
    // The header filters of the approval table: lit when anything is typed or picked in the panel.
    ['Kind', 'Time', 'Duration', 'Desc', 'ActionBy'].forEach(key => {
        const icon = document.getElementById('tsColIcon_' + key);
        if (!icon) return;
        const active = Array.from(document.querySelectorAll('#tsTextPanel_' + key + ' [data-ts-col-input]')).some(i => !!i.value);
        icon.classList.toggle('text-red-500', active);
        icon.classList.toggle('text-gray-300', !active);
    });
    // Date range indicator
    const dateIcon = document.getElementById('tsDateFilterIcon');
    if (dateIcon) {
        const active = !!(document.getElementById('tsDateFrom')?.value || document.getElementById('tsDateTo')?.value);
        dateIcon.classList.toggle('text-red-500', active);
        dateIcon.classList.toggle('text-gray-300', !active);
    }
}

// ── Date Range Filter (Date column) ──────────────────────────────────────────
function toggleTsDatePanel(event) {
    event.stopPropagation();
    const panel = document.getElementById('tsDateFilterPanel');
    if (!panel) return;
    const wasHidden = panel.classList.contains('hidden');
    closeTsTextPanelAll();
    if (typeof _closeAllDropdowns === 'function') _closeAllDropdowns();
    if (wasHidden) panel.classList.remove('hidden');
}

function applyTsDateFilter() {
    const from = document.getElementById('tsDateFrom')?.value || '';
    const to   = document.getElementById('tsDateTo')?.value   || '';
    const err  = document.getElementById('tsDateFilterError');
    if (from && to && to < from) { if (err) err.classList.remove('hidden'); return; }
    if (err) err.classList.add('hidden');
    document.getElementById('tsDateFilterPanel')?.classList.add('hidden');
    _updateTsFilterIcons();
    currentPage = 1;
    applyStatusFilter();
}

function clearTsDateFilter() {
    const from = document.getElementById('tsDateFrom'); if (from) from.value = '';
    const to   = document.getElementById('tsDateTo');   if (to)   to.value   = '';
    const err  = document.getElementById('tsDateFilterError'); if (err) err.classList.add('hidden');
    _updateTsFilterIcons();
    currentPage = 1;
    applyStatusFilter();
}

function toggleTsTextPanel(event, key) {
    event.stopPropagation();
    const panel = document.getElementById('tsTextPanel_' + key);
    if (!panel) return;
    const wasHidden = panel.classList.contains('hidden');
    closeTsTextPanelAll();
    if (typeof _closeAllDropdowns === 'function') _closeAllDropdowns();
    if (wasHidden) {
        panel.classList.remove('hidden');
        const inp = panel.querySelector('input[type="text"]');
        if (inp) setTimeout(() => inp.focus(), 30);
    }
}

function closeTsTextPanelAll() {
    document.querySelectorAll('[id^="tsTextPanel_"]').forEach(p => p.classList.add('hidden'));
    document.getElementById('tsDateFilterPanel')?.classList.add('hidden');
}

// Which kind of timesheet an entry is, the same way the Type column decides it.
function _tsKindOf(t) {
    if (t.is_non_project) return 'non_project';
    if (t.delivery_projects_id) return 'project';
    if (t.ticket_id) return 'support';
    return 'office';
}

// Who the Action By column names: the approver or rejecter, or the owner while it is a draft or submitted.
function _tsActionByName(t) {
    return t.status === 'approved' ? t.approver_name : (t.status === 'rejected' ? t.rejector_name : t.employee_name);
}

// The words the Activity column shows, lower case, for searching and sorting.
function _tsActivityText(t) {
    const presence = t.presence === 'onsite' ? 'on site' : (t.presence || '');
    return [presence, t.location, t.gps_address, t.activity_name, t.claim_id ? 'clm-' + t.claim_id : '']
        .filter(Boolean).join(' ').toLowerCase();
}

// A short list in a header panel: pick one value, or All.
function pickTsColOption(btn) {
    const panel = btn.closest('[id^="tsTextPanel_"]');
    const input = panel?.querySelector('input[data-ts-col-input]');
    if (!input) return;
    input.value = btn.dataset.value || '';
    panel.querySelectorAll('.ts-col-opt').forEach(b => b.classList.toggle('is-on', b === btn));
    applyColFilter();
}

// Empty every box of one header panel and show the full list again.
function clearTsColPanel(key) {
    const panel = document.getElementById('tsTextPanel_' + key);
    if (!panel) return;
    panel.querySelectorAll('[data-ts-col-input]').forEach(i => { i.value = ''; });
    panel.querySelectorAll('.ts-col-opt').forEach(b => b.classList.toggle('is-on', !b.dataset.value));
    applyColFilter();
}

function clearTsTextPanel(key) {
    const panel = document.getElementById('tsTextPanel_' + key);
    if (!panel) return;
    const inp = document.getElementById('colFilterTs' + key);
    if (inp) { inp.value = ''; applyColFilter(); }
}

// Type tab click handler
function filterByType(type) {
    currentFilters.type_filter = type;
    currentPage = 1;
    if (window.syncLateAccessSwitch) window.syncLateAccessSwitch(type);

    // Update tab visuals
    const tabs = {
        '':        { id: 'typeTabAll',     active: 'border-red-600 bg-red-600 text-white',       inactive: 'border-gray-200 bg-white text-gray-600 hover:border-red-400 hover:text-red-600' },
        'project': { id: 'typeTabProject', active: 'border-blue-600 bg-blue-600 text-white',     inactive: 'border-gray-200 bg-white text-gray-600 hover:border-blue-400 hover:text-blue-600' },
        'non_project': { id: 'typeTabNonProject', active: 'ts-np-tab-active', inactive: 'border-gray-200 bg-white text-gray-600 ts-np-tab-inactive' },
        'support': { id: 'typeTabSupport', active: 'border-purple-600 bg-purple-600 text-white', inactive: 'border-gray-200 bg-white text-gray-600 hover:border-purple-400 hover:text-purple-600' },
        'office':  { id: 'typeTabOffice',  active: 'border-gray-600 bg-gray-600 text-white',     inactive: 'border-gray-200 bg-white text-gray-600 hover:border-gray-400 hover:text-gray-700' },
    };

    Object.entries(tabs).forEach(([key, cfg]) => {
        const btn = document.getElementById(cfg.id);
        if (!btn) return;
        if (key === type) {
            btn.className = `type-tab-btn inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-sm font-semibold border-2 transition-all duration-150 ${cfg.active}`;
        } else {
            btn.className = `type-tab-btn inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-sm font-semibold border-2 transition-all duration-150 ${cfg.inactive}`;
        }
    });

    // Swap thead and table min-width for support (both employee and approval modes)
    const thead = document.getElementById('timesheetTableHead');
    const table = document.getElementById('timesheetTable');
    if (thead) {
        if (type === 'support') {
            supportLayoutActive = true;                                // ← definitive flag ON
            projectLayoutActive = false;
            thead.innerHTML = SUPPORT_THEAD_HTML;
            if (table) table.style.minWidth = '1460px';
        } else if (type === 'project' || type === 'non_project') {
            supportLayoutActive = false;
            projectLayoutActive = true;
            projectLayoutType = type;
            thead.innerHTML = projectTheadHtml(!!(window.isApprovalMode || window.isHoSMode), type);
            if (table) table.style.minWidth = type === 'project' ? '1200px' : '1000px';
        } else {
            supportLayoutActive = false;                               // ← definitive flag OFF
            projectLayoutActive = false;
            thead.innerHTML = defaultTheadHTML;
            if (table) table.style.minWidth = '900px';
        }
        // Re-attach selectAll listener after thead swap
        const selectAllCb = document.getElementById('selectAll');
        if (selectAllCb) {
            selectAllCb.addEventListener('change', function () {
                const checkboxes = document.querySelectorAll('.timesheet-checkbox');
                checkboxes.forEach(cb => { cb.checked = this.checked; });
                updateBulkActionButtons();
            });
        }
        // Init custom-dd dropdowns in the new thead
        if (typeof initCustomDropdowns === 'function') initCustomDropdowns(thead);
        // Restore sort visuals
        _updateTsSortVisuals();
    }

    applyStatusFilter();
}

// Stat card click handler
function filterByStatus(status) {
    currentFilters.status = status;
    currentPage = 1;

    // Update active card visual
    const cardIds = ['cardAll', 'cardDraft', 'cardSubmitted', 'cardApproved', 'cardRejected'];
    const statusMap = { '': 'cardAll', draft: 'cardDraft', submitted: 'cardSubmitted', approved: 'cardApproved', rejected: 'cardRejected' };
    cardIds.forEach(id => {
        const card = document.getElementById(id);
        if (!card) return;
        card.classList.remove('border-2', 'border-red-600');
        card.classList.add('border', 'border-gray-200');
    });
    const activeCard = document.getElementById(statusMap[status] || 'cardAll');
    if (activeCard) {
        activeCard.classList.remove('border', 'border-gray-200');
        activeCard.classList.add('border-2', 'border-red-600');
    }

    // Sync the column Status custom-dd in the thead
    if (typeof setCustomDropdownValue === 'function') {
        setCustomDropdownValue('colFilterTsStatus', status);
    }

    applyStatusFilter();
}

function resetFilters() {
    // 1. Reset current filters state
    currentFilters.status        = '';
    currentFilters.activity_type = '';
    currentFilters.type_filter   = window.lockedType || '';
    currentPage = 1;

    // 2. Reset custom-dd column filters
    if (typeof setCustomDropdownValue === 'function') {
        setCustomDropdownValue('colFilterTsStatus', '');
        setCustomDropdownValue('colFilterTsPeriod', '');
        setCustomDropdownValue('colFilterTsType', '');
    }

    // 3. Clear text search inputs
    ['Employee', 'Ticket', 'Customer', 'ActivityType', 'Project'].forEach(k => {
        const inp = document.getElementById(k === 'ActivityType' ? 'colFilterTsActivityType' : 'colFilterTs' + k);
        if (inp) inp.value = '';
    });
    ['Kind', 'Time', 'Duration', 'Desc', 'ActionBy'].forEach(clearTsColPanelQuiet);
    // 3b. Clear date range filter
    const tsdFrom = document.getElementById('tsDateFrom'); if (tsdFrom) tsdFrom.value = '';
    const tsdTo   = document.getElementById('tsDateTo');   if (tsdTo)   tsdTo.value   = '';
    const tsdErr  = document.getElementById('tsDateFilterError'); if (tsdErr) tsdErr.classList.add('hidden');

    // 4. Reset sort to date desc
    tsSortKey = 'date';
    tsSortDir = 'desc';
    _updateTsSortVisuals();
    _updateTsFilterIcons();

    // 5. Close any open panels
    closeTsTextPanelAll();

    // 2. Reset thead / supportLayoutActive flag without triggering a render
    if (!window.lockedType) {
        // Restore default thead and clear support flag
        const thead = document.getElementById('timesheetTableHead');
        const table = document.getElementById('timesheetTable');
        if (thead) thead.innerHTML = defaultTheadHTML;
        if (table) table.style.minWidth = '900px';
        supportLayoutActive = false;
        projectLayoutActive = false;

        // Re-attach selectAll listener after thead swap
        const selectAllCb = document.getElementById('selectAll');
        if (selectAllCb) {
            selectAllCb.addEventListener('change', function () {
                document.querySelectorAll('.timesheet-checkbox').forEach(cb => { cb.checked = this.checked; });
                updateBulkActionButtons();
            });
        }
        // Re-init custom-dd in restored thead
        if (typeof initCustomDropdowns === 'function') initCustomDropdowns(thead);
        _updateTsSortVisuals();

        // Reset type tab visual to "All"
        const tabs = {
            '':        { id: 'typeTabAll',     active: 'border-red-600 bg-red-600 text-white',       inactive: 'border-gray-200 bg-white text-gray-600 hover:border-red-400 hover:text-red-600' },
            'project': { id: 'typeTabProject', active: 'border-blue-600 bg-blue-600 text-white',     inactive: 'border-gray-200 bg-white text-gray-600 hover:border-blue-400 hover:text-blue-600' },
            'non_project': { id: 'typeTabNonProject', active: 'ts-np-tab-active', inactive: 'border-gray-200 bg-white text-gray-600 ts-np-tab-inactive' },
            'support': { id: 'typeTabSupport', active: 'border-purple-600 bg-purple-600 text-white', inactive: 'border-gray-200 bg-white text-gray-600 hover:border-purple-400 hover:text-purple-600' },
            'office':  { id: 'typeTabOffice',  active: 'border-gray-600 bg-gray-600 text-white',     inactive: 'border-gray-200 bg-white text-gray-600 hover:border-gray-400 hover:text-gray-700' },
        };
        Object.entries(tabs).forEach(([key, cfg]) => {
            const btn = document.getElementById(cfg.id);
            if (!btn) return;
            btn.className = `type-tab-btn inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-sm font-semibold border-2 transition-all duration-150 ${key === '' ? cfg.active : cfg.inactive}`;
        });
    } else if (window.lockedType !== 'support') {
        supportLayoutActive = false;
    }

    // 3. Reset stat card visual to "Total"
    const cardIds  = ['cardAll', 'cardDraft', 'cardSubmitted', 'cardApproved', 'cardRejected'];
    const statusMap = { '': 'cardAll', draft: 'cardDraft', submitted: 'cardSubmitted', approved: 'cardApproved', rejected: 'cardRejected' };
    cardIds.forEach(id => {
        const card = document.getElementById(id);
        if (!card) return;
        card.classList.remove('border-2', 'border-red-600');
        card.classList.add('border', 'border-gray-200');
    });
    const activeCard = document.getElementById('cardAll');
    if (activeCard) {
        activeCard.classList.remove('border', 'border-gray-200');
        activeCard.classList.add('border-2', 'border-red-600');
    }

    // 4. Single fetch - triggers exactly one render via applyStatusFilter()
    if (window.isApprovalMode || window.isHoSMode) {
        loadSubmittedTimesheets();
    } else {
        loadTimesheets();
    }
}

// Apakah ada filter/search kolom yang sedang aktif? Dipakai untuk memilih pesan
// "no result" - kalau ada filter, user butuh tombol Clear Filters, bukan ajakan
// membuat timesheet baru.
function clearTsColPanelQuiet(key) {
    const panel = document.getElementById('tsTextPanel_' + key);
    if (!panel) return;
    panel.querySelectorAll('[data-ts-col-input]').forEach(i => { i.value = ''; });
    panel.querySelectorAll('.ts-col-opt').forEach(b => b.classList.toggle('is-on', !b.dataset.value));
}

function tsHasActiveFilters() {
    const ids = ['colFilterTsKind', 'colFilterTsTime', 'colFilterTsDurationMin', 'colFilterTsDurationMax', 'colFilterTsDesc', 'colFilterTsActionBy', 'colFilterTsEmployee', 'colFilterTsTicket', 'colFilterTsCustomer', 'colFilterTsActivityType', 'colFilterTsProject',
                 'colFilterTsStatus', 'colFilterTsPeriod', 'colFilterTsType', 'tsDateFrom', 'tsDateTo'];
    if (ids.some(id => !!(document.getElementById(id)?.value))) return true;
    return !!(currentFilters.status || currentFilters.activity_type);
}

// Baris "kosong" di dalam <tbody>, lebarnya mengikuti jumlah kolom thead yang
// sedang aktif (thead di-swap saat mode Support / approval).
function renderTimesheetEmptyRow() {
    const colCount = document.querySelectorAll('#timesheetTable thead th').length || 1;
    const filtered = tsHasActiveFilters();

    let title, subtitle, action = '';
    if (filtered) {
        title = 'No timesheets found';
        subtitle = 'Try adjusting your filters or search terms';
        action = `
            <button onclick="resetFilters()"
                class="inline-flex items-center gap-1.5 px-4 py-2 primary-gradient text-white text-xs font-semibold rounded-xl hover:opacity-90 transition-all shadow-sm">
                <i class="fas fa-times text-xs"></i>Clear Filters
            </button>`;
    } else if (window.isApprovalMode || window.isHoSMode) {
        title = 'No Timesheets Pending Approval';
        subtitle = 'All employee timesheets have been reviewed';
    } else {
        title = 'No Timesheets Found';
        subtitle = 'Try adjusting your filters or create a new timesheet';
        if (window.canCreateTimesheet) {
            action = `
                <button onclick="openTimesheetModal()"
                    class="inline-flex items-center gap-1.5 px-4 py-2 primary-gradient text-white text-xs font-semibold rounded-xl hover:opacity-90 transition-all shadow-sm">
                    <i class="fas fa-plus text-xs"></i>Create Timesheet
                </button>`;
        }
    }

    return `
        <tr>
            <td colspan="${colCount}" class="px-4 py-16 text-center">
                <div class="w-16 h-16 rounded-2xl bg-gray-100 flex items-center justify-center mb-4 mx-auto">
                    <i class="fas fa-${filtered ? 'search' : 'clock'} text-gray-300 text-2xl"></i>
                </div>
                <p class="text-gray-700 font-semibold mb-1">${title}</p>
                <p class="text-gray-400 text-xs ${action ? 'mb-5' : ''}">${subtitle}</p>
                ${action}
            </td>
        </tr>`;
}

// Print / PDF is for one person's timesheets at a time: always true on your own list, and on the
// approval page only while the list on screen holds the entries of a single employee (for example
// after filtering the Employee column). Hidden otherwise, and when there is nothing to print.
function tsSyncPrintButton() {
    const btn = document.getElementById('btnTsPrint');
    if (!btn) return;
    const rows = filteredTimesheets || [];
    const people = new Set(rows.map(t => t.employee_id));
    const show = rows.length > 0 && (_tsServerMode() || people.size === 1);
    btn.classList.toggle('hidden', !show);
    btn.classList.toggle('inline-flex', show);
}

function renderTimesheetRows() {
    tsSyncPrintButton();
    const tbody = document.getElementById('timesheetsTableBody');
    const emptyState = document.getElementById('emptyState');

    if (!tbody) return;

    // Hasil kosong TIDAK menyembunyikan tabel (pola halaman Ticket): header, toolbar,
    // dan popup search/filter tetap tampil supaya filter yang bikin kosong masih bisa
    // dilihat & dihapus. #emptyState hanya untuk kegagalan load (lihat showEmptyState()).
    if (emptyState) emptyState.classList.add('hidden');

    if (filteredTimesheets.length === 0) {
        tbody.innerHTML = renderTimesheetEmptyRow();
        updatePagination(0, 0, 0);
        updateBulkActionButtons();
        return;
    }

    // Pagination (server mode: filteredTimesheets is already the page on screen)
    const serverPaged = _tsServerMode();
    const total = serverPaged ? _tsServerMeta.total : filteredTimesheets.length;
    const start = (currentPage - 1) * itemsPerPage;
    const end = serverPaged ? start + filteredTimesheets.length : Math.min(start + itemsPerPage, total);
    const pageItems = serverPaged ? filteredTimesheets : filteredTimesheets.slice(start, end);
    updatePagination(total, start + 1, end);

    // Resolve active type - same logic as applyStatusFilter() so they always agree
    const activeType = currentFilters.type_filter || window.lockedType || '';

    // ── Support spreadsheet layout ──
    // supportLayoutActive is the definitive flag set whenever the support thead is active.
    // The other checks are fallbacks. If ANY is true → use support spreadsheet rendering.
    if (supportLayoutActive || window.isHoSMode || activeType === 'support' || window.lockedType === 'support') {
        var approvalMode = !!(window.isHoSMode || window.isApprovalMode);

        var rows = '';
        for (var si = 0; si < pageItems.length; si++) {
            var ts = pageItems[si];
            var sc = statusColors[ts.status] || statusColors.draft;
            var isSubmitted = ts.status === 'submitted';
            // Support entries are never approved one by one: approvers decide on the claim (Claim Mandays).
            var canAct    = approvalMode ? false : (['draft','rejected'].indexOf(ts.status) !== -1);
            var canDelete = !approvalMode && ts.status === 'draft';

            var dObj  = ts.date ? new Date(ts.date + 'T00:00:00') : null;
            var dFmt  = dObj ? dObj.toLocaleDateString('en-GB', { day:'2-digit', month:'2-digit', year:'numeric' }).replace(/\//g, '/') : '-';
            var adObj = ts.activity_date ? new Date(ts.activity_date + 'T00:00:00') : null;
            var adFmt = adObj ? adObj.toLocaleDateString('en-GB', { day:'2-digit', month:'2-digit', year:'numeric' }).replace(/\//g, '/') : '-';
            // Use server-assigned period if available (handles overridden closed periods), else compute client-side
            var bln, thn;
            if (ts.period_month != null && ts.period_year != null) {
                bln = ts.period_month;
                thn = ts.period_year;
            } else {
                var per = dObj ? getPeriodInfo(dObj) : null;
                bln = per ? per.month : '-';
                thn = per ? per.year  : '-';
            }
            var tim   = tsTimeRange(ts);
            var nam   = escapeHtml(ts.employee_name || '-');
            var tktLabel = ts.ticket_number ? ('#' + escapeHtml(ts.ticket_number)) : (ts.ticket_id ? ('#' + ts.ticket_id) : '-');
            var tkt   = ts.ticket_id
                ? '<a href="/ticket/' + ts.ticket_id + '" onclick="event.stopPropagation()" class="hover:underline hover:text-purple-900">' + tktLabel + '</a>'
                : tktLabel;
            var tdesc = escapeHtml(ts.ticket_description || '-');
            var cust  = escapeHtml(ts.customer_name || '-');
            var typeCell = '-';
            if (ts.ticket_id) {
                var isInternalTkt = ts.ticket_type === 'Internal';
                typeCell = '<span class="px-2 py-0.5 inline-flex text-xs font-semibold rounded-full ' + (isInternalTkt ? 'bg-blue-50 text-blue-700' : 'bg-amber-50 text-amber-700') + '">' + (isInternalTkt ? 'Internal' : 'Non Internal') + '</span>';
            }
            var akt   = escapeHtml(ts.description || '-');
            var dur   = ts.duration_minutes ? _tsFmtHm(ts.duration_minutes) : '-';
            var clm   = ts.claim_id
                ? '<a href="/calendar/claim-mandays?claim=' + ts.claim_id + '" onclick="event.stopPropagation()" class="text-purple-700 font-semibold hover:underline">CLM-' + ts.claim_id + '</a>'
                : '<span class="text-gray-300">-</span>';
            var ons   = ts.presence === 'onsite' ? 'X' : '';

            // First cell
            var firstTd = '';
            if (approvalMode) {
                // In approval mode Support rows are read only: the claim is what gets approved.
                firstTd = '<span class="text-gray-300"><i class="fas fa-lock text-xs" title="Support entries are approved through their claim in Claim Mandays"></i></span>';
            } else {
                // Employee mode: draft/rejected rows are editable; only drafts can be deleted
                if (canAct) {
                    firstTd = '<input type="checkbox" class="timesheet-checkbox w-4 h-4 rounded border-gray-300" data-id="' + ts.id + '" data-status="' + ts.status + '" data-support="1" onchange="updateBulkActionButtons()" onclick="event.stopPropagation()">';
                } else if (canDelete) {
                    firstTd = '<input type="checkbox" class="timesheet-checkbox w-4 h-4 rounded border-gray-300" data-id="' + ts.id + '" data-status="' + ts.status + '" data-support="1" onchange="updateBulkActionButtons()" onclick="event.stopPropagation()">';
                } else {
                    firstTd = '<span class="text-gray-300"><i class="fas fa-lock text-xs" title="Cannot edit (' + ts.status + ')"></i></span>';
                }
            }

            // Status cell
            var statusCell = '';
            var rejIcon = '';
            if (ts.status === 'rejected' && ts.rejection_reason) {
                rejIcon = ' <i class="fas fa-info-circle text-yellow-500 cursor-pointer text-xs" title="' + escapeHtml(ts.rejection_reason) + '" onclick="event.stopPropagation();showRejectionReason(' + ts.id + ')"></i>';
            }
            var approverNote = '';
            if (ts.status === 'approved' && ts.approver_name) {
                approverNote = '<div class="text-[10px] text-gray-400 mt-0.5">by ' + escapeHtml(ts.approver_name) + '</div>';
            }
            // Back to "Not claimed" because the claim was rejected: say so and link to the reason.
            var returnedNote = '';
            if (ts.status === 'draft' && ts.returned_claim_id) {
                returnedNote = '<div class="text-[10px] text-amber-600 mt-0.5" title="' + escapeHtml(ts.returned_reason || '') + '">'
                    + '<a href="/calendar/claim-mandays?claim=' + ts.returned_claim_id + '" onclick="event.stopPropagation()" class="hover:underline">Returned from CLM-' + ts.returned_claim_id + '</a></div>';
            }
            statusCell = '<span class="px-2 py-0.5 inline-flex text-xs font-semibold rounded-full ' + sc.bg + ' ' + sc.text + '">'
                + escapeHtml(tsStatusLabel(ts))
                + '</span>' + rejIcon + approverNote + returnedNote;

            rows += '<tr class="hover:bg-purple-50/30 transition-colors cursor-pointer" onclick="onTimesheetRowClick(event, ' + ts.id + ')" oncontextmenu="openTsContextMenu(event, ' + ts.id + ')">'
                + '<td class="px-3 py-2 border-b border-gray-100">' + firstTd + '</td>'
                + '<td class="px-3 py-2 border-b border-gray-100 whitespace-nowrap text-xs text-gray-700">' + (adFmt !== '-' ? adFmt : dFmt) + '</td>'
                + '<td class="px-3 py-2 border-b border-gray-100 whitespace-nowrap text-xs text-gray-700">' + tim + '</td>'
                + '<td class="px-3 py-2 border-b border-gray-100 whitespace-nowrap text-xs text-gray-700">' + dur + '</td>'
                + '<td class="px-3 py-2 border-b border-gray-100 whitespace-nowrap text-xs text-gray-700">' + tsSupportPeriodText(ts) + '</td>'
                + '<td class="px-3 py-2 border-b border-gray-100 text-xs text-gray-800 font-medium">' + nam + '</td>'
                + '<td class="px-3 py-2 border-b border-gray-100 whitespace-nowrap">' + statusCell + '</td>'
                + '<td class="px-3 py-2 border-b border-gray-100 whitespace-nowrap text-xs">' + clm + '</td>'
                + '<td class="px-3 py-2 border-b border-gray-100 whitespace-nowrap text-xs font-semibold text-purple-700"><i class="fas fa-ticket-alt mr-1 opacity-60"></i>' + tkt + '</td>'
                + '<td class="px-3 py-2 border-b border-gray-100 text-xs text-gray-600 max-w-[180px]" title="' + escapeHtml(ts.ticket_description || '') + '">' + tdesc + '</td>'
                + '<td class="px-3 py-2 border-b border-gray-100 text-xs text-gray-700">' + cust + '</td>'
                + '<td class="px-3 py-2 border-b border-gray-100 whitespace-nowrap">' + typeCell + '</td>'
                + '<td class="px-3 py-2 border-b border-gray-100 text-xs text-gray-700 max-w-[220px]" title="' + escapeHtml(ts.description || '') + '">' + akt + '</td>'
                + '<td class="px-3 py-2 border-b border-gray-100 text-center text-xs font-bold text-green-700">' + ons + '</td>'
                + '<td class="px-3 py-2 border-b border-gray-100 text-xs text-gray-700 max-w-[240px]" title="' + escapeHtml(ts.location || '') + '">' + ((ts.location || ts.gps_latitude != null) ? ((ts.location ? escapeHtml(ts.location) : '') + _tsGpsHtml(ts)) : '<span class="text-gray-300">-</span>') + '</td>'
                + '</tr>';
        }
        tbody.innerHTML = rows;
        updateBulkActionButtons();
        return;
    }

    // ── Project tab: one column per Project timesheet input field ─────────
    if (projectLayoutActive) {
        const approvalMode = !!(window.isApprovalMode || window.isHoSMode);
        const nonProject   = projectLayoutType === 'non_project';
        tbody.innerHTML = pageItems.map(timesheet => {
            const statusColor = statusColors[timesheet.status] || statusColors.draft;
            const duration = (timesheet.duration_minutes / 60).toFixed(2);
            const canEdit   = ['draft', 'rejected'].includes(timesheet.status);
            const canDelete = timesheet.status === 'draft';
            const canSelect = approvalMode ? timesheet.status === 'submitted' : canEdit;
            const hasBox    = approvalMode ? canSelect : (canEdit || canDelete);
            const lockTitle = approvalMode ? timesheet.status : `Cannot edit (${timesheet.status})`;

            const presence = timesheet.presence ? timesheet.presence.charAt(0).toUpperCase() + timesheet.presence.slice(1) : '';
            const actName  = timesheet.activity?.name || timesheet.activity_name || '';
            const activity = timesheet.is_without_activity
                ? '<span class="inline-flex items-center gap-1 px-1.5 py-0.5 bg-amber-100 text-amber-800 rounded text-[10px] font-semibold" title="Logged without a project activity (weekend / public holiday, or not assigned to any activity of the project)"><i class="fas fa-calendar-times"></i>No activity</span>'
                : (actName ? `<div class="text-sm text-gray-700">${escapeHtml(actName)}</div>` : '<span class="text-sm text-gray-400">-</span>');
            const gps = _tsGpsHtml(timesheet);
            const location = (timesheet.location || gps)
                ? `${timesheet.location ? `<div class="text-sm text-gray-700">${escapeHtml(timesheet.location)}</div>` : ''}${gps}`
                : '<span class="text-sm text-gray-400">-</span>';

            return `
                <tr class="hover:bg-gray-50 transition-colors cursor-pointer" onclick="onTimesheetRowClick(event, ${timesheet.id})" oncontextmenu="openTsContextMenu(event, ${timesheet.id})">
                    <td class="px-3 py-2.5">
                        ${hasBox ? `<input type="checkbox" class="timesheet-checkbox w-4 h-4 rounded border-gray-300" data-id="${timesheet.id}" data-status="${timesheet.status}" onchange="updateBulkActionButtons()" onclick="event.stopPropagation()">` : `<span class="text-gray-300"><i class="fas fa-lock text-xs" title="${lockTitle}"></i></span>`}
                    </td>
                    ${approvalMode ? `<td class="px-3 py-2.5 whitespace-nowrap"><div class="text-sm font-medium text-gray-900">${escapeHtml(timesheet.employee_name || 'Unknown')}</div></td>` : ''}
                    <td class="px-3 py-2.5 whitespace-nowrap">
                        <div class="text-sm font-medium text-gray-900">${formatDisplayDate(timesheet.date)}</div>
                    </td>
                    <td class="px-3 py-2.5 whitespace-nowrap">
                        <div class="text-sm text-gray-600">${tsTimeRange(timesheet)}</div>
                    </td>
                    <td class="px-3 py-2.5 whitespace-nowrap">
                        <div class="text-sm font-semibold text-gray-900">${duration}h</div>
                    </td>
                    ${nonProject ? '' : `<td class="px-3 py-2.5">
                        <div class="text-sm text-gray-900"><i class="fas fa-project-diagram mr-1 text-blue-500"></i>${escapeHtml(timesheet.project_name || ('Project #' + timesheet.delivery_projects_id))}</div>
                    </td>
                    <td class="px-3 py-2.5">${activity}</td>`}
                    <td class="px-3 py-2.5 whitespace-nowrap">
                        <span class="text-sm text-gray-700">${presence ? escapeHtml(presence) : '<span class="text-gray-400">-</span>'}</span>
                    </td>
                    <td class="px-3 py-2.5">${location}</td>
                    <td class="px-3 py-2.5 ts-c-desc">
                        <div class="ts-desc" title="${escapeHtml(timesheet.description || '')}">
                            ${escapeHtml(timesheet.description || '-')}
                        </div>
                    </td>
                    <td class="px-3 py-2.5 whitespace-nowrap">
                        <span class="px-2 py-0.5 inline-flex text-xs font-semibold rounded-full ${statusColor.bg} ${statusColor.text}">
                            ${escapeHtml(tsStatusLabel(timesheet))}
                        </span>
                        ${approvalMode && timesheet.status === 'approved' && timesheet.approver_name ? `<div class="text-xs text-gray-500 mt-0.5">by ${escapeHtml(timesheet.approver_name)}</div>` : ''}
                        ${timesheet.status === 'rejected' && timesheet.rejection_reason ? `<i class="fas fa-info-circle text-yellow-500 ml-1 cursor-pointer text-xs" title="${escapeHtml(timesheet.rejection_reason)}" onclick="event.stopPropagation(); showRejectionReason(${timesheet.id})"></i>` : ''}
                    </td>
                </tr>
            `;
        }).join('');
        updateBulkActionButtons();
        return;
    }

    // ── Approval mode: All / Project / Office tabs ────────────────────────
    if (window.isApprovalMode && activeType !== 'support') {
        tbody.innerHTML = pageItems.map(timesheet => {
            const statusColor = statusColors[timesheet.status] || statusColors.draft;
            const duration = (timesheet.duration_minutes / 60).toFixed(2);
            // Support entries are decided through their claim (Claim Mandays), never one by one here.
            const canSelect = timesheet.status === 'submitted' && !_isSupportRow(timesheet);

            const isNonProject = !!timesheet.is_non_project;

            const isProject = !!timesheet.delivery_projects_id || isNonProject;
            const isSupport = !isProject && !!timesheet.ticket_id;

            let typeInfo;
            if (isNonProject) typeInfo = '<span class="ts-type nonproject">Non Project</span>';
            else if (isProject) typeInfo = '<span class="ts-type project">Project</span>';
            else if (isSupport) typeInfo = '<span class="ts-type support">Support</span>';
            else typeInfo = '<span class="ts-type office">Office</span>';

            const projCells = isProject ? _tsProjectCells(timesheet) : null;

            let projectTicketCell;
            if (isProject) {
                projectTicketCell = projCells.projectCell;
            } else if (isSupport) {
                const ticketLabel = timesheet.ticket_number ? `#${timesheet.ticket_number}` : `#${timesheet.ticket_id}`;
                const customerName = timesheet.customer_name || '';
                projectTicketCell = _tsPtCell(ticketLabel, customerName);
            } else {
                projectTicketCell = '<span class="text-sm text-gray-400">-</span>';
            }

            let activityCell;
            if (isProject) {
                activityCell = projCells.activityCell;
            } else if (isSupport) {
                const claimTxt = timesheet.claim_id ? `Claim: <span class="font-semibold">CLM-${timesheet.claim_id}</span>` : 'Not claimed';
                const onSiteBadge = _tsPresenceBadge(timesheet.presence);
                activityCell = `<div class="ts-act">${onSiteBadge}${timesheet.location ? `<span class="ts-loc">${escapeHtml(timesheet.location)}</span>` : ''}</div>`
                    + _tsGpsHtml(timesheet)
                    + `<div class="text-xs text-gray-600 mt-0.5">${claimTxt}</div>`;
            } else {
                const presenceLabel = timesheet.presence ? timesheet.presence.charAt(0).toUpperCase() + timesheet.presence.slice(1) : '-';
                activityCell = `<span class="text-sm text-gray-600">${escapeHtml(presenceLabel)}</span>`;
            }

            return `
                <tr class="hover:bg-gray-50 transition-colors cursor-pointer" onclick="onTimesheetRowClick(event, ${timesheet.id})" oncontextmenu="openTsContextMenu(event, ${timesheet.id})">
                    <td class="px-3 py-2.5">
                        ${canSelect ? `<input type="checkbox" class="timesheet-checkbox w-4 h-4 rounded border-gray-300" data-id="${timesheet.id}" data-status="${timesheet.status}" onchange="updateBulkActionButtons()" onclick="event.stopPropagation()">` : `<span class="text-gray-300"><i class="fas fa-lock text-xs" title="${timesheet.status}"></i></span>`}
                    </td>
                    <td class="px-3 py-2.5 whitespace-nowrap">
                        <div class="text-sm font-medium text-gray-900">${escapeHtml(timesheet.employee_name || 'Unknown')}</div>
                    </td>
                    <td class="px-3 py-2.5 whitespace-nowrap">
                        <div class="text-sm font-medium text-gray-900">${formatDisplayDate(timesheet.date)}</div>
                    </td>
                    <td class="px-3 py-2.5 whitespace-nowrap">${typeInfo}</td>
                    <td class="px-3 py-2.5 whitespace-nowrap">
                        <div class="text-sm text-gray-600">${tsTimeRange(timesheet)}</div>
                    </td>
                    <td class="px-3 py-2.5 whitespace-nowrap">
                        <div class="text-sm font-semibold text-gray-900">${duration}h</div>
                    </td>
                    <td class="px-3 py-2.5">${projectTicketCell}</td>
                    <td class="px-3 py-2.5">${activityCell}</td>
                    <td class="px-3 py-2.5 ts-c-desc">
                        <div class="ts-desc" title="${escapeHtml(timesheet.description || '')}">
                            ${escapeHtml(timesheet.description || '-')}
                        </div>
                    </td>
                    <td class="px-3 py-2.5 whitespace-nowrap">
                        <span class="px-2 py-0.5 inline-flex text-xs font-semibold rounded-full ${statusColor.bg} ${statusColor.text}">
                            ${escapeHtml(tsStatusLabel(timesheet))}
                        </span>
                        ${timesheet.status === 'rejected' && timesheet.rejection_reason ? `<i class="fas fa-info-circle text-yellow-500 ml-1 cursor-pointer text-xs" title="${escapeHtml(timesheet.rejection_reason)}" onclick="event.stopPropagation(); showRejectionReason(${timesheet.id})"></i>` : ''}
                    </td>
                    <td class="px-3 py-2.5 whitespace-nowrap">
                        ${_tsActionByName(timesheet) ? `<span class="text-sm text-gray-700">${escapeHtml(_tsActionByName(timesheet))}</span>` : '<span class="text-sm text-gray-400">-</span>'}
                    </td>
                </tr>
            `;
        }).join('');
        updateBulkActionButtons();
        return;
    }

    // Employee mode (All / Project / Office)
    tbody.innerHTML = pageItems.map(timesheet => {
        const statusColor = statusColors[timesheet.status] || statusColors.draft;
        const duration = (timesheet.duration_minutes / 60).toFixed(2);
        const canEdit   = ['draft', 'rejected'].includes(timesheet.status);
        const canDelete = timesheet.status === 'draft';

        // ── Determine type ──────────────────────────────────────────
        const isNonProject = !!timesheet.is_non_project;
        const isProject = !!timesheet.delivery_projects_id || isNonProject;
        const isSupport = !isProject && !!timesheet.ticket_id;
        const isOffice  = !isProject && !isSupport;

        // ── Date cell type badge ─────────────────────────────────────
        let typeInfo;
        if (isNonProject) typeInfo = '<span class="ts-type nonproject">Non Project</span>';
        else if (isProject) typeInfo = '<span class="ts-type project">Project</span>';
        else if (isSupport) typeInfo = '<span class="ts-type support">Support</span>';
        else typeInfo = '<span class="ts-type office">Office</span>';

        // ── Project/Ticket cell ──────────────────────────────────────
        const projCells = isProject ? _tsProjectCells(timesheet) : null;

        let projectTicketCell;
        if (isProject) {
            projectTicketCell = projCells.projectCell;
        } else if (isSupport) {
            const ticketLabel = timesheet.ticket_number ? `#${timesheet.ticket_number}` : `#${timesheet.ticket_id}`;
            const customerName = timesheet.customer_name || '';
            projectTicketCell = _tsPtCell(ticketLabel, customerName);
        } else {
            projectTicketCell = '<span class="text-sm text-gray-400">-</span>';
        }

        // ── Activity cell ────────────────────────────────────────────
        let activityCell;
        if (isProject) {
            activityCell = projCells.activityCell;
        } else if (isSupport) {
            const claimTxt   = timesheet.claim_id ? `Claim: <span class="font-semibold">CLM-${timesheet.claim_id}</span>` : 'Not claimed';
            const presenceBadge = _tsPresenceBadge(timesheet.presence);
            activityCell = `
                <div class="ts-act">${presenceBadge}${timesheet.location ? `<span class="ts-loc">${escapeHtml(timesheet.location)}</span>` : ''}</div>
                ${_tsGpsHtml(timesheet)}
                <div class="text-xs text-gray-600 mt-0.5">${claimTxt}</div>`;
        } else {
            const presenceLabel = timesheet.presence ? timesheet.presence.charAt(0).toUpperCase() + timesheet.presence.slice(1) : '-';
            activityCell = `<span class="text-sm text-gray-600">${escapeHtml(presenceLabel)}</span>`;
        }

        return `
            <tr class="hover:bg-gray-50 transition-colors cursor-pointer" onclick="onTimesheetRowClick(event, ${timesheet.id})" oncontextmenu="openTsContextMenu(event, ${timesheet.id})">
                <td class="px-3 py-2.5">
                    ${(canEdit || canDelete) ? `<input type="checkbox" class="timesheet-checkbox w-4 h-4 rounded border-gray-300" data-id="${timesheet.id}" data-status="${timesheet.status}"${isSupport ? ' data-support="1"' : ''} onchange="updateBulkActionButtons()" onclick="event.stopPropagation()">` : `<span class="text-gray-300"><i class="fas fa-lock text-xs" title="Cannot edit (${timesheet.status})"></i></span>`}
                </td>
                <td class="px-3 py-2.5 whitespace-nowrap">
                    <div class="text-sm font-medium text-gray-900">${formatDisplayDate(timesheet.date)}</div>
                </td>
                <td class="px-3 py-2.5 whitespace-nowrap">${typeInfo}</td>
                <td class="px-3 py-2.5 whitespace-nowrap">
                    <div class="text-sm text-gray-600">${tsTimeRange(timesheet)}</div>
                </td>
                <td class="px-3 py-2.5 whitespace-nowrap">
                    <div class="text-sm font-semibold text-gray-900">${duration}h</div>
                </td>
                <td class="px-3 py-2.5">${projectTicketCell}</td>
                <td class="px-3 py-2.5">${activityCell}</td>
                <td class="px-3 py-2.5 ts-c-desc">
                    <div class="ts-desc" title="${escapeHtml(timesheet.description || '')}">
                        ${escapeHtml(timesheet.description || '-')}
                    </div>
                </td>
                <td class="px-3 py-2.5 whitespace-nowrap">
                    <span class="px-2 py-0.5 inline-flex text-xs font-semibold rounded-full ${statusColor.bg} ${statusColor.text}">
                        ${escapeHtml(tsStatusLabel(timesheet))}
                    </span>
                    ${timesheet.status === 'rejected' && timesheet.rejection_reason ? `<i class="fas fa-info-circle text-yellow-500 ml-1 cursor-pointer text-xs" title="${escapeHtml(timesheet.rejection_reason)}" onclick="event.stopPropagation(); showRejectionReason(${timesheet.id})"></i>` : ''}
                </td>
            </tr>
        `;
    }).join('');
    updateBulkActionButtons();
}

// On Site / Remote badge, the same on Project, Non Project and Support rows.
function _tsPresenceBadge(presence) {
    return presence === 'onsite'
        ? '<span class="inline-flex items-center gap-1 px-1.5 py-0.5 bg-green-100 text-green-700 rounded text-[10px] font-semibold"><i class="fas fa-map-marker-alt"></i>On Site</span>'
        : '<span class="inline-flex items-center gap-1 px-1.5 py-0.5 bg-gray-100 text-gray-600 rounded text-[10px] font-semibold"><i class="fas fa-wifi"></i>Remote</span>';
}

// Device GPS of a project timesheet: reverse-geocoded address (or coordinates) linking to
// Google Maps, plus the distance from the project's mapped location when it is set.
function _tsGpsHtml(ts) {
    let gps = '';
    if (ts.gps_latitude != null && ts.gps_longitude != null) {
        // Distance between the captured GPS and the project's delivery location
        // (set in Project > Location Information), to cross-check where the work was done.
        let dist = '';
        if (ts.project_latitude != null && ts.project_longitude != null) {
            const m = _tsDistanceMeters(Number(ts.gps_latitude), Number(ts.gps_longitude),
                                        Number(ts.project_latitude), Number(ts.project_longitude));
            const label = m < 1000 ? `${Math.round(m)} m` : `${(m / 1000).toFixed(1)} km`;
            dist = `<div class="text-[11px] text-gray-500" title="Distance from the project location set in Location Information"><i class="fas fa-ruler-horizontal mr-1"></i>${label} from project location</div>`;
        }
        const lat = Number(ts.gps_latitude), lng = Number(ts.gps_longitude);
        const mapsUrl = `https://www.google.com/maps?q=${lat},${lng}`;
        const text    = ts.gps_address || `${lat.toFixed(6)}, ${lng.toFixed(6)}`;
        const acc     = ts.gps_accuracy != null ? ` (±${Math.round(ts.gps_accuracy)} m)` : '';
        gps = `<a href="${mapsUrl}" target="_blank" rel="noopener" onclick="event.stopPropagation()"
                  class="mt-0.5 flex items-start gap-1 text-xs text-blue-600 hover:underline max-w-xs" title="${escapeHtml(text + acc)}">
                  <i class="fas fa-map-marker-alt mt-0.5 flex-shrink-0"></i><span class="ts-clamp1">${escapeHtml(text)}</span></a>${dist}`;
    }
    return gps;
}

// Project row cells (employee + approval tables):
//  - project cell: project name + activity, or a "No activity" badge for a
//    timesheet logged on a weekend / public holiday;
//  - activity cell: presence, free-text location and the device GPS location
//    (reverse-geocoded address, or coordinates) linking to Google Maps.
// Project/Ticket cell: a main line (project name or ticket number) and a smaller line under it (activity or
// customer). Each stays on one line with "..." when long; the full text shows on hover.
function _tsPtCell(main, sub, subHtml) {
    const m = escapeHtml(main || '-');
    const sb = subHtml || (sub ? `<span title="${escapeHtml(sub)}">${escapeHtml(sub)}</span>` : '');
    return `<div class="ts-pt"><div class="ts-pt-main" title="${m}">${m}</div>${sb ? `<div class="ts-pt-sub">${sb}</div>` : ''}</div>`;
}

function _tsProjectCells(ts) {
    const isNp        = !!ts.is_non_project;
    const projectName = isNp ? 'Non Project' : (ts.project_name || `Project #${ts.delivery_projects_id}`);
    const actName     = ts.activity?.name || ts.activity_name || '';
    const noActivity = '<span class="inline-flex items-center gap-1 px-1.5 py-0.5 bg-amber-100 text-amber-800 rounded text-[10px] font-semibold" title="Logged without a project activity (weekend / public holiday, or not assigned to any activity of the project)"><i class="fas fa-calendar-times"></i>No activity</span>';

    // The Type column already says Project or Non Project, so a Non Project entry has nothing to show here.
    const projectCell = isNp ? '<span class="text-sm text-gray-400">-</span>'
        : (ts.is_without_activity ? _tsPtCell(projectName, '', noActivity) : _tsPtCell(projectName, actName));

    const gps = _tsGpsHtml(ts);

    const activityCell = `
        ${(ts.presence || ts.location) ? `<div class="ts-act">${ts.presence ? _tsPresenceBadge(ts.presence) : ''}${ts.location ? `<span class="ts-loc">${escapeHtml(ts.location)}</span>` : ''}</div>` : ''}
        ${gps}
        ${!ts.presence && !ts.location && !gps ? '<span class="text-sm text-gray-400">-</span>' : ''}`;

    return { projectCell, activityCell };
}

// Great-circle distance in metres between two lat/lng points (haversine).
function _tsDistanceMeters(lat1, lng1, lat2, lng2) {
    const R = 6371000, rad = Math.PI / 180;
    const dLat = (lat2 - lat1) * rad, dLng = (lng2 - lng1) * rad;
    const a = Math.sin(dLat / 2) ** 2 + Math.cos(lat1 * rad) * Math.cos(lat2 * rad) * Math.sin(dLng / 2) ** 2;
    return 2 * R * Math.asin(Math.sqrt(a));
}

function escapeHtml(str) {
    return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// Trim a stored time value ("08:00:00" | "08:00") down to "HH:MM" for display.
function tsFmtTime(t) {
    return t ? String(t).slice(0, 5) : '';
}

// "HH:MM - HH:MM" for a timesheet's start/end, or "-" when either side is missing.
function tsTimeRange(ts) {
    const s = tsFmtTime(ts && ts.start_time);
    const e = tsFmtTime(ts && ts.end_time);
    return (s && e) ? `${s} - ${e}` : '-';
}

/**
 * Compute the reporting period month/year from a date object.
 * Rule: day 21 of month M → day 20 of month M+1 = Period M.
 * Dates 1-20 belong to the previous month's period.
 */
function getPeriodInfo(d) {
    if (d.getDate() >= 21) {
        return { month: d.getMonth() + 1, year: d.getFullYear() };
    }
    // Dates 1-20 → previous month's period
    if (d.getMonth() === 0) {
        return { month: 12, year: d.getFullYear() - 1 };
    }
    return { month: d.getMonth(), year: d.getFullYear() };
}

function updatePagination(total, start, end) {
    const elStart = document.getElementById('currentRangeStart');
    const elEnd = document.getElementById('currentRangeEnd');
    const elTotal = document.getElementById('totalItems');
    const btnPrev = document.getElementById('btnPrevPage');
    const btnNext = document.getElementById('btnNextPage');

    if (elStart) elStart.textContent = total > 0 ? start : 0;
    if (elEnd) elEnd.textContent = total > 0 ? end : 0;
    if (elTotal) elTotal.textContent = total;
    if (btnPrev) btnPrev.disabled = currentPage <= 1;
    if (btnNext) btnNext.disabled = end >= total;
}

function previousPage() {
    if (currentPage > 1) {
        currentPage--;
        _tsServerMode() ? fetchTimesheetPage() : renderTimesheetRows();
    }
}

function nextPage() {
    const maxPage = _tsServerMode() ? _tsServerMeta.last_page : Math.ceil(filteredTimesheets.length / itemsPerPage);
    if (currentPage < maxPage) {
        currentPage++;
        _tsServerMode() ? fetchTimesheetPage() : renderTimesheetRows();
    }
}

// Toggle row selection when clicking on the row
// A click on a row opens its Detail window. The checkbox cell still selects the row (so a near miss
// on the box does not open the window), and links and buttons in a row keep their own click.
function onTimesheetRowClick(event, id) {
    if (event.target.closest('a, button, input, label')) return;

    const cell = event.target.closest('td');
    if (cell && cell.cellIndex === 0 && cell.querySelector('.timesheet-checkbox')) {
        toggleRowSelection(event, id);
        return;
    }
    // Dragging over text to copy it is not a click.
    if (String(window.getSelection?.() ?? '').trim() !== '') return;

    openTsDetailPanel(id);
}

function toggleRowSelection(event, id) {
    // Don't toggle if clicking on a link or button
    if (event.target.tagName === 'A' || event.target.tagName === 'BUTTON' || event.target.tagName === 'I') {
        return;
    }

    const checkbox = document.querySelector(`.timesheet-checkbox[data-id="${id}"]`);
    if (checkbox) {
        checkbox.checked = !checkbox.checked;
        updateBulkActionButtons();
    }
}

function formatDisplayDate(dateStr) {
    if (!dateStr) return '-';
    // Append T00:00:00 to force local-time parsing (avoids UTC midnight → previous day shift)
    const date = new Date(dateStr.length === 10 ? dateStr + 'T00:00:00' : dateStr);
    const options = { timeZone: 'Asia/Jakarta', weekday: 'short', year: 'numeric', month: 'short', day: 'numeric' };
    return date.toLocaleDateString('en-GB', options);
}

function showEmptyState() {
    const tbody = document.getElementById('timesheetsTableBody');
    const emptyState = document.getElementById('emptyState');
    if (tbody) tbody.innerHTML = '';
    if (emptyState) emptyState.classList.remove('hidden');
    filteredTimesheets = [];
    tsSyncPrintButton();
    updatePagination(0, 0, 0);
}

function applyFilters() {
    const filterMonth        = document.getElementById('filterMonth');
    const filterYear         = document.getElementById('filterYear');
    const filterStatus       = document.getElementById('filterStatus');
    const filterActivityType = document.getElementById('filterActivityType');

    if (filterMonth && filterYear) {
        const { start, end } = tsPeriodToDateRange(parseInt(filterMonth.value), parseInt(filterYear.value));
        currentFilters.start_date = start;
        currentFilters.end_date   = end;
    }
    if (filterStatus) currentFilters.status = filterStatus.value;
    if (filterActivityType) currentFilters.activity_type = filterActivityType.value;

    currentPage = 1;

    // Sync active stat card with dropdown selection
    if (filterStatus) filterByStatus(filterStatus.value);

    // Date range change requires re-fetch
    if (window.isApprovalMode || window.isHoSMode) {
        loadSubmittedTimesheets();
    } else {
        loadTimesheets();
    }
}

function openTimesheetModal() {
    const modal = document.getElementById('timesheetModal');
    const form = document.getElementById('timesheetForm');
    const title = document.getElementById('timesheetModalTitle');
    const idField = document.getElementById('timesheetId');
    const dateField = document.getElementById('timesheetDate');

    if (!modal) {
        console.error('Timesheet modal not found');
        return;
    }

    if (title) title.textContent = 'Log Working Hours';
    if (form) form.reset();
    if (idField) idField.value = '';
    _tsEditing = null;
    _pendingActivityPreselect = null;
    _tsDayLogged = { date: null, minutes: 0 };

    const today = formatDate(new Date());
    if (dateField) dateField.value = today;
    const supportDate = document.getElementById('supportActivityDate');
    if (supportDate) supportDate.value = today;

    // Set default time (08:00 - 17:00)
    setTimePicker('Start', TS_DEFAULT_START);
    setTimePicker('End', TS_DEFAULT_END);
    _tsResetAutoTimes();   // handleTimesheetTypeChange below then suggests the attendance times

    // Select the correct default type: locked type, first allowed type, or 'support'
    const allowed     = window.allowedTypes || ['project', 'support', 'office'];
    const defaultType = window.lockedType || allowed[0] || 'support';
    const defaultRadio = document.querySelector(`input[name="timesheetType"][value="${defaultType}"]`);
    if (defaultRadio) defaultRadio.checked = true;

    modal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';

    setTimeout(() => {
        handleTimesheetTypeChange();
    }, 50);

    // Load period selector (async - shows after modal is visible)
    loadPeriodSelector();
}

function closeTimesheetModal() {
    const modal = document.getElementById('timesheetModal');
    if (modal) modal.classList.add('hidden');
    document.body.style.overflow = 'auto';
    const saveBtn = document.getElementById('btnSaveTimesheet');
    if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save Timesheet'; }
}

function editTimesheet(id) {
    const timesheet = timesheets.find(t => t.id === id);
    if (!timesheet) {
        showNotification('Timesheet not found', 'error');
        return;
    }

    const modal = document.getElementById('timesheetModal');
    const title = document.getElementById('timesheetModalTitle');

    if (!modal) {
        console.error('Timesheet modal not found');
        return;
    }

    if (title) title.textContent = 'Edit Timesheet';

    const timesheetId = document.getElementById('timesheetId');
    const timesheetDate = document.getElementById('timesheetDate');
    const timesheetDescription = document.getElementById('timesheetDescription');

    if (timesheetId) timesheetId.value = timesheet.id;
    if (timesheetDate) timesheetDate.value = timesheet.date;
    if (timesheetDescription) timesheetDescription.value = timesheet.description || '';
    const timesheetNotes = document.getElementById('timesheetNotes');
    if (timesheetNotes) timesheetNotes.value = timesheet.notes || '';

    // Set time pickers using helper function
    setTimePicker('Start', timesheet.start_time);
    setTimePicker('End', timesheet.end_time);
    
    const timesheetType = timesheet.delivery_projects_id ? 'project' :
                         (timesheet.is_non_project ? 'non_project' :
                         (timesheet.ticket_id ? 'support' : 'office'));
    const typeRadio = document.querySelector(`input[name="timesheetType"][value="${timesheetType}"]`);
    if (typeRadio) {
        typeRadio.checked = true;
    }

    // Set preselect flags BEFORE handleTimesheetTypeChange so async loaders pick them up
    // (_tsEditing drives the project preselect, kept date/GPS and the time-slot exclusion)
    _tsEditing = timesheet;
    _pendingActivityPreselect = null;
    _tsDayLogged = { date: null, minutes: 0 };
    if (timesheetType === 'support') {
        const activityDateInput = document.getElementById('supportActivityDate');
        if (activityDateInput) activityDateInput.value = timesheet.activity_date || timesheet.date || '';
    }
    if (timesheetType === 'support' && timesheet.ticket_id) {
        _pendingTicketPreselect = timesheet.ticket_id;
    }
    if (timesheetType === 'project' && timesheet.activity_id) {
        _pendingActivityPreselect = timesheet.activity_id;
    }

    modal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';

    handleTimesheetTypeChange();
    loadPeriodSelector();

    setTimeout(() => {
        const location = document.getElementById('timesheetLocation');
        if (location) location.value  = timesheet.location || '';
        updateInputLimits();

        // Presence custom-dd (present in both project and office types)
        if (timesheet.presence) {
            setCustomDropdownValue('timesheetPresence', timesheet.presence);
        }
        updateLocationSuggestions();

        // Project: project/activity preselect is handled by loadMyProjectsForTimesheet()
        // (via _tsEditing) and onProjectSelected() (via _pendingActivityPreselect).

        if (timesheetType === 'support') {
            // Ticket selection is handled by _pendingTicketPreselect in loadTicketsForDropdown.
            // Restore On Site and the Activity Date once the type fields are in place.
            setTimeout(() => {
                const onSiteEl = document.getElementById('supportOnSite');
                if (onSiteEl) onSiteEl.checked = timesheet.presence === 'onsite';
                const supportLocationEl = document.getElementById('supportLocation');
                if (supportLocationEl) supportLocationEl.value = timesheet.location || '';
                const activityDateEl = document.getElementById('supportActivityDate');
                if (activityDateEl) activityDateEl.value = timesheet.activity_date || timesheet.date || '';
                refreshSupportTotalHours();
            }, 400);
        }
    }, 150);
}

function openDeleteModal(id) {
    deleteTimesheetId = id;
    const modal = document.getElementById('confirmDeleteModal');
    if (modal) {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
}

function closeConfirmDelete() {
    const modal = document.getElementById('confirmDeleteModal');
    if (modal) {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
    deleteTimesheetId = null;
}

async function confirmDelete() {
    if (!deleteTimesheetId) return;
    
    try {
        const response = await fetch(`/api/timesheets/${deleteTimesheetId}/delete`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
            }
        });
        
        const data = await response.json();
        
        if (data.success) {
            showNotification('Timesheet deleted successfully!', 'success');
            closeConfirmDelete();
            await loadTimesheets();
            await loadStatistics();
        } else {
            showNotification('Failed to delete timesheet: ' + data.message, 'error');
        }
    } catch (error) {
        showNotification('An error occurred while deleting timesheet', 'error');
    }
}

// A Support entry is a ticket entry that is not a Project or Non Project one.
function _isSupportRow(t) {
    return !!(t && t.ticket_id && !t.delivery_projects_id && !t.is_non_project);
}

// Open single submit confirmation modal
async function openSubmitModal(id) {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    const timesheet = timesheets.find(t => String(t.id) === String(id));

    // Support entries are never submitted one by one: they are claimed in Claim Mandays.
    if (timesheet && _isSupportRow(timesheet)) {
        showNotification('Support timesheets are claimed in Claim Mandays, not submitted one by one.', 'info');
        return;
    }

    const modal = document.getElementById('confirmSubmitModal');
    const submitTimesheetId = document.getElementById('submitTimesheetId');
    if (submitTimesheetId) submitTimesheetId.value = id;
    if (modal) {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
}

// Close single submit modal
function closeSubmitModal() {
    const modal = document.getElementById('confirmSubmitModal');
    if (modal) {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
}

// Confirm single submit
async function confirmSubmit() {
    const submitTimesheetId = document.getElementById('submitTimesheetId');
    const id = submitTimesheetId?.value;

    if (!id) return;

    try {
        const response = await fetch(`/api/timesheets/${id}/submit`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
            }
        });

        const data = await response.json();

        if (data.success) {
            showNotification('Timesheet submitted for approval!', 'success');
            closeSubmitModal();
            await loadTimesheets();
            await loadStatistics();
        } else {
            showNotification('Failed to submit timesheet: ' + data.message, 'error');
        }
    } catch (error) {
        showNotification('An error occurred while submitting timesheet', 'error');
    }
}

// Legacy function - now opens modal
function submitTimesheet(id) {
    openSubmitModal(id);
}


function updateBulkActionButtons() {
    const checkboxes = document.querySelectorAll('.timesheet-checkbox:checked');
    const bulkActions = document.getElementById('bulkActions');
    const selectedCount = document.getElementById('selectedCount');

    if (!bulkActions) return;

    if (checkboxes.length > 0) {
        bulkActions.classList.remove('hidden');
        bulkActions.classList.add('flex');
        if (selectedCount) selectedCount.textContent = checkboxes.length;

        if (window.isApprovalMode || window.isHoSMode) {
            // Approval mode (or HoS): Approve / Reject buttons
            const btnApprove = document.getElementById('btnBulkApprove');
            const btnReject  = document.getElementById('btnBulkReject');
            if (btnApprove) btnApprove.classList.remove('hidden');
            if (btnReject)  btnReject.classList.remove('hidden');
        } else {
            // Employee mode: Edit / Submit / Delete buttons
            const btnEdit   = document.getElementById('btnBulkEdit');
            const btnSubmit = document.getElementById('btnBulkSubmit');
            const btnDelete = document.getElementById('btnBulkDelete');

            let hasDraft = false;
            let hasSubmittable = false;   // Support drafts are claimed in Claim Mandays, not submitted
            let hasEditable = false;
            checkboxes.forEach(cb => {
                const st = cb.getAttribute('data-status');
                if (st === 'draft') {
                    hasDraft = true;
                    if (cb.getAttribute('data-support') !== '1') hasSubmittable = true;
                }
                if (st === 'draft' || st === 'rejected') hasEditable = true;
            });

            if (btnEdit)   btnEdit.classList.toggle('hidden', checkboxes.length !== 1 || !hasEditable);
            if (btnSubmit) btnSubmit.classList.toggle('hidden', !hasSubmittable);
            if (btnDelete) btnDelete.classList.toggle('hidden', !hasDraft); // only drafts can be deleted
        }
    } else {
        bulkActions.classList.add('hidden');
        bulkActions.classList.remove('flex');
        // Table body is rebuilt fresh on every reload - its row checkboxes are already
        // unchecked, but the header "select all" checkbox lives outside tbody and keeps
        // its own state, so it can be left showing checked with nothing actually selected.
        const selectAllCb = document.getElementById('selectAll');
        if (selectAllCb) selectAllCb.checked = false;
    }

    const noBulkActions = document.getElementById('noBulkActions');
    if (noBulkActions) {
        noBulkActions.classList.toggle('hidden', checkboxes.length > 0);
    }
}

function openBulkDeleteModal() {
    const checkboxes = document.querySelectorAll('.timesheet-checkbox[data-status="draft"]:checked');
    
    if (checkboxes.length === 0) {
        showNotification('Please select timesheets to delete', 'error');
        return;
    }
    
    const bulkActionCount = document.getElementById('bulkActionCount');
    if (bulkActionCount) bulkActionCount.textContent = checkboxes.length;
    
    const modal = document.getElementById('confirmBulkDeleteModal');
    if (modal) {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
}

function closeBulkDeleteModal() {
    const modal = document.getElementById('confirmBulkDeleteModal');
    if (modal) {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
}

async function confirmBulkDelete() {
    const checkboxes = document.querySelectorAll('.timesheet-checkbox[data-status="draft"]:checked');
    
    let successCount = 0;
    let failCount = 0;
    
    for (const checkbox of checkboxes) {
        const id = checkbox.getAttribute('data-id');
        
        try {
            const response = await fetch(`/api/timesheets/${id}/delete`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                }
            });
            
            const data = await response.json();
            
            if (data.success) {
                successCount++;
            } else {
                failCount++;
            }
        } catch (error) {
            failCount++;
        }
    }
    
    closeBulkDeleteModal();
    await loadTimesheets();
    await loadStatistics();
    
    if (successCount > 0) {
        showNotification(`Deleted ${successCount} timesheet(s) successfully${failCount > 0 ? `, ${failCount} failed` : ''}!`, 'success');
    } else {
        showNotification('Failed to delete timesheets', 'error');
    }
}

async function openBulkSubmitModal() {
    const checkboxes = document.querySelectorAll('.timesheet-checkbox:checked');

    if (checkboxes.length === 0) {
        showNotification('Please select timesheets to submit', 'error');
        return;
    }

    const selectedIds = [...checkboxes].map(cb => cb.getAttribute('data-id'));

    // Support entries are claimed in Claim Mandays, never submitted one by one: leave them out.
    const supportIds = new Set(
        selectedIds.filter(id => { const t = timesheets.find(x => String(x.id) === String(id)); return t && _isSupportRow(t); })
    );
    if (supportIds.size > 0) {
        document.querySelectorAll('.timesheet-checkbox:checked').forEach(cb => {
            if (supportIds.has(cb.getAttribute('data-id'))) cb.checked = false;
        });
        updateBulkActionButtons();

        if (document.querySelectorAll('.timesheet-checkbox:checked').length === 0) {
            showNotification('Support timesheets are claimed in Claim Mandays, not submitted one by one.', 'info');
            return;
        }
        showNotification(`${supportIds.size} Support timesheet(s) left out. They are claimed in Claim Mandays.`, 'warning');
    }

    const finalCount = document.querySelectorAll('.timesheet-checkbox:checked').length;
    if (finalCount === 0) return;

    const bulkSubmitCount = document.getElementById('bulkSubmitCount');
    if (bulkSubmitCount) bulkSubmitCount.textContent = finalCount;

    const modal = document.getElementById('confirmBulkSubmitModal');
    if (modal) {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
}

function closeBulkSubmitModal() {
    const modal = document.getElementById('confirmBulkSubmitModal');
    if (modal) {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
}

async function confirmBulkSubmit() {
    const checkboxes = document.querySelectorAll('.timesheet-checkbox:checked');

    let successCount = 0;
    let failCount = 0;
    const failReasons = new Set();

    for (const checkbox of checkboxes) {
        const id = checkbox.getAttribute('data-id');

        try {
            const response = await fetch(`/api/timesheets/${id}/submit`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                }
            });

            const data = await response.json();

            if (data.success) {
                successCount++;
            } else {
                failCount++;
                failReasons.add(data.message || 'Unknown reason');
            }
        } catch (error) {
            failCount++;
            failReasons.add('A network error occurred');
        }
    }

    closeBulkSubmitModal();
    await loadTimesheets();
    await loadStatistics();

    if (successCount > 0) {
        showNotification(`Submitted ${successCount} timesheet(s) successfully${failCount > 0 ? `, ${failCount} failed` : ''}!`, 'success');
    }
    if (failCount > 0) {
        // Surface the actual backend reason(s) instead of a blank generic message -
        // e.g. "quota exceeded" - so users know what to fix instead of just seeing a
        // dead-end failure.
        const reasonText = Array.from(failReasons).join(' - ');
        showNotification(`Failed to submit ${failCount} timesheet(s): ${reasonText}`, 'error');
    }
}

function editSelectedTimesheet() {
    const checkboxes = document.querySelectorAll('.timesheet-checkbox:checked');
    
    if (checkboxes.length === 0) {
        showNotification('Please select a timesheet to edit', 'error');
        return;
    }
    
    if (checkboxes.length > 1) {
        showNotification('Please select only one timesheet to edit', 'error');
        return;
    }
    
    const id = checkboxes[0].getAttribute('data-id');
    editTimesheet(parseInt(id));
}

function showRejectionReason(id) {
    const timesheet = timesheets.find(t => t.id === id);
    if (!timesheet || !timesheet.rejection_reason) {
        showNotification('No rejection reason found', 'error');
        return;
    }
    
    showNotification(`Rejected: ${timesheet.rejection_reason}`, 'error');
}

async function handleFormSubmit(e) {
    e.preventDefault();

    const saveBtn = document.getElementById('btnSaveTimesheet');
    if (saveBtn) { saveBtn.disabled = true; saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i>Saving…'; }

    const timesheetId = document.getElementById('timesheetId');
    
    const userMeta = document.querySelector('meta[name="user-data"]');
    let employeeId = null;
    
    if (userMeta) {
        try {
            const userData = JSON.parse(userMeta.content);
            employeeId = userData.employee_id || userData.id || null;
        } catch (e) {
            // Silent fail
        }
    }
    
    if (!employeeId) {
        showNotification('Session error: gagal mendapatkan data user. Silakan refresh halaman.', 'error');
        if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save Timesheet'; }
        return;
    }
    
    const selectedRadio = document.querySelector('input[name="timesheetType"]:checked');
    const selectedType = selectedRadio ? selectedRadio.value : 'support';
    
    // Start/end time is mandatory for every timesheet type.
    const startTimeEl = document.getElementById('timesheetStartTime');
    const endTimeEl   = document.getElementById('timesheetEndTime');
    tsNormalizeTimeInput(startTimeEl);
    tsNormalizeTimeInput(endTimeEl);
    const startParsed = _tsParseTime(startTimeEl?.value);
    const endParsed   = _tsParseTime(endTimeEl?.value);

    if (!startParsed || !endParsed) {
        showNotification('Please enter a valid start and end time (HH:MM).', 'error');
        if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save Timesheet'; }
        return;
    }

    const startTime = `${String(startParsed.h).padStart(2, '0')}:${String(startParsed.m).padStart(2, '0')}`;
    const endTime   = `${String(endParsed.h).padStart(2, '0')}:${String(endParsed.m).padStart(2, '0')}`;

    if ((endParsed.h * 60 + endParsed.m) <= (startParsed.h * 60 + startParsed.m)) {
        showNotification('End time must be later than start time.', 'error');
        _tsValidateTimeOrder();
        if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save Timesheet'; }
        return;
    }

    const timesheetData = {
        employee_id: employeeId,
        date: document.getElementById('timesheetDate')?.value,
        start_time: startTime,
        end_time: endTime,
        description: document.getElementById('timesheetDescription')?.value,
        notes: document.getElementById('timesheetNotes')?.value || null,
    };
    
    // Type-specific data
    if (selectedType === 'project') {
        const fail = msg => {
            showNotification(msg, 'error');
            if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save Timesheet'; }
        };

        const projectId       = document.getElementById('timesheetProjectId')?.value || null;
        const activityId      = document.getElementById('timesheetActivity')?.value || null;
        const nonWorkingDay   = !!_tsProjectCtx?.is_non_working_day;
        const noActivityMode  = nonWorkingDay || _tsNotAssigned;
        const withoutActivity = noActivityMode && !!document.getElementById('timesheetWithoutActivity')?.checked;

        if (!projectId) return fail('Please select a project.');
        if (nonWorkingDay && !withoutActivity) return fail('The selected date is a non-working day - tick "Log without activity" to continue.');
        if (_tsNotAssigned && !withoutActivity) return fail('You are not assigned to any activity in this project - tick "Log without activity" to continue.');
        if (!noActivityMode && !activityId) return fail('Please select an activity.');
        if (!_tsValidateTimeOrder()) return fail(document.getElementById('timesheetTimeError')?.textContent || 'Invalid time range.');

        if (_tsNeedsGps() && !_tsGps) {
            if (_tsGpsState !== 'pending') requestTimesheetGps();
            return fail(_tsGpsState === 'pending'
                ? 'Still getting your device location - please wait a moment and save again.'
                : 'Your device location is required. Please enable location access for this site.');
        }

        timesheetData.date = _tsBackdate || _tsProjectCtx?.date || timesheetData.date;
        if (_tsBackdate && !_tsEditing) timesheetData.is_backdate = true;
        timesheetData.delivery_projects_id = projectId;
        timesheetData.activity_id = withoutActivity ? null : activityId;
        timesheetData.is_without_activity = withoutActivity;
        timesheetData.ticket_id = null;
        timesheetData.presence = document.getElementById('timesheetPresence')?.value || null;
        timesheetData.location = document.getElementById('timesheetLocation')?.value || null;
        if (_tsNeedsGps() && _tsGps) {
            timesheetData.gps_latitude  = _tsGps.lat;
            timesheetData.gps_longitude = _tsGps.lng;
            timesheetData.gps_accuracy  = _tsGps.accuracy;
        }

        if (!timesheetData.presence) return fail('Please select a presence.');

    } else if (selectedType === 'non_project') {
        const fail = msg => {
            showNotification(msg, 'error');
            if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save Timesheet'; }
        };

        if (!_tsValidateTimeOrder()) return fail(document.getElementById('timesheetTimeError')?.textContent || 'Invalid time range.');

        if (_tsNeedsGps() && !_tsGps) {
            if (_tsGpsState !== 'pending') requestTimesheetGps();
            return fail(_tsGpsState === 'pending'
                ? 'Still getting your device location, please wait a moment and save again.'
                : 'Your device location is required. Please enable location access for this site.');
        }

        timesheetData.date = _tsProjectCtx?.date || timesheetData.date;
        timesheetData.is_non_project = true;
        timesheetData.delivery_projects_id = null;
        timesheetData.activity_id = null;
        timesheetData.ticket_id = null;
        timesheetData.presence = document.getElementById('timesheetPresence')?.value || null;
        timesheetData.location = document.getElementById('timesheetLocation')?.value || null;
        if (_tsNeedsGps() && _tsGps) {
            timesheetData.gps_latitude  = _tsGps.lat;
            timesheetData.gps_longitude = _tsGps.lng;
            timesheetData.gps_accuracy  = _tsGps.accuracy;
        }

        if (!timesheetData.presence) return fail('Please select a presence.');

    } else if (selectedType === 'support') {
        const onSite = document.getElementById('supportOnSite')?.checked;
        const fail = msg => {
            showNotification(msg, 'error');
            if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save Timesheet'; }
        };

        const ticketId     = document.getElementById('timesheetTicket')?.value || null;
        const activityDate = document.getElementById('supportActivityDate')?.value || null;
        if (!ticketId) return fail('Please select a ticket.');
        if (!activityDate) return fail('Please enter the activity date.');
        if (activityDate > formatDate(new Date())) return fail('Activity date cannot be in the future.');

        // The same hours cannot be logged twice; the server checks this again under a lock.
        if (!_tsValidateTimeOrder()) return fail(document.getElementById('timesheetTimeError')?.textContent || 'Invalid time range.');

        // Fast-fail on the 16 hour cap; the server enforces it again under a lock.
        if (_tsDayLogged.date === activityDate
            && _tsDayLogged.minutes + _tsCurrentDurationMinutes() > SUPPORT_MAX_DAILY_MINUTES) {
            return fail(`Total working hours on this date cannot exceed 16 hours. You can add at most ${_tsFmtHm(Math.max(0, SUPPORT_MAX_DAILY_MINUTES - _tsDayLogged.minutes))} more.`);
        }

        timesheetData.delivery_projects_id = null;
        timesheetData.ticket_id = ticketId;
        timesheetData.activity_date = activityDate;
        timesheetData.date = activityDate;
        timesheetData.activity_type = 'support';
        timesheetData.presence = onSite ? 'onsite' : 'remote';
        timesheetData.location = document.getElementById('supportLocation')?.value.trim() || null;
        if (!timesheetData.location) return fail('Please enter the location.');
        timesheetData.is_billable = false;

        if (_tsNeedsGps('support')) {
            if (!_tsGps) {
                if (_tsGpsState !== 'pending') requestTimesheetGps();
                return fail(_tsGpsState === 'pending'
                    ? 'Still getting your device location, please wait a moment and save again.'
                    : 'Your device location is required. Please enable location access for this site.');
            }
            timesheetData.gps_latitude  = _tsGps.lat;
            timesheetData.gps_longitude = _tsGps.lng;
            timesheetData.gps_accuracy  = _tsGps.accuracy;
        }

    } else if (selectedType === 'office') {
        timesheetData.delivery_projects_id = null;
        timesheetData.ticket_id = null;
        timesheetData.activity_type = 'other'; // Default for office
        timesheetData.presence = document.getElementById('timesheetPresence')?.value || null;
        timesheetData.location = document.getElementById('timesheetLocation')?.value || null;
        timesheetData.is_billable = false;
    }
    
    try {
        const url = timesheetId?.value ? `/api/timesheets/${timesheetId.value}/update` : '/api/timesheets';
        const method = 'POST';
        
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
        
        const response = await fetch(url, {
            method: method,
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify(timesheetData)
        });
        
        const data = await response.json();
        
        if (data.success) {
            showNotification(timesheetId?.value ? 'Timesheet updated successfully!' : 'Timesheet created successfully!', 'success');
            closeTimesheetModal();
            await loadTimesheets();
            await loadStatistics();
        } else {
            showNotification('Failed to save timesheet: ' + (data.message || 'Unknown error'), 'error');
            if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save Timesheet'; }
            // Another save may have taken the slot meanwhile - refresh the used times.
            if ((selectedType === 'project' || selectedType === 'non_project') && timesheetData.date) loadProjectFormContext(timesheetData.date);
        }
    } catch (error) {
        console.error('Error:', error);
        showNotification('An error occurred while saving timesheet', 'error');
        if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save Timesheet'; }
    }
}

// ==================== BULK APPROVE / REJECT ====================

function openBulkApproveModal() {
    const checkboxes = document.querySelectorAll('.timesheet-checkbox:checked');
    if (checkboxes.length === 0) {
        showNotification('Please select timesheets to approve', 'error');
        return;
    }
    const countEl = document.getElementById('bulkApproveCount');
    if (countEl) countEl.textContent = checkboxes.length;
    const modal = document.getElementById('bulkApproveModal');
    if (modal) { modal.classList.remove('hidden'); modal.classList.add('flex'); }
}

function closeBulkApproveModal() {
    const modal = document.getElementById('bulkApproveModal');
    if (modal) { modal.classList.add('hidden'); modal.classList.remove('flex'); }
}

async function confirmBulkApprove() {
    const checkboxes = document.querySelectorAll('.timesheet-checkbox:checked');
    let successCount = 0, failCount = 0;

    for (const cb of checkboxes) {
        const id = cb.getAttribute('data-id');
        try {
            const res = await fetch(`/api/timesheets/${id}/approve`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }
            });
            const data = await res.json();
            if (data.success) successCount++;
            else failCount++;
        } catch (e) { failCount++; }
    }

    closeBulkApproveModal();
    await loadSubmittedTimesheets();
    await loadApprovalStatistics();

    if (successCount > 0) {
        showNotification(`Approved ${successCount} timesheet(s) successfully${failCount > 0 ? `, ${failCount} failed` : ''}!`, 'success');
    } else {
        showNotification('Failed to approve timesheets', 'error');
    }
}

function openBulkRejectModal() {
    const checkboxes = document.querySelectorAll('.timesheet-checkbox:checked');
    if (checkboxes.length === 0) {
        showNotification('Please select timesheets to reject', 'error');
        return;
    }
    const countEl = document.getElementById('bulkRejectCount');
    if (countEl) countEl.textContent = checkboxes.length;
    const reasonEl = document.getElementById('bulkRejectionReason');
    if (reasonEl) reasonEl.value = '';
    const modal = document.getElementById('bulkRejectModal');
    if (modal) { modal.classList.remove('hidden'); modal.classList.add('flex'); }
}

function closeBulkRejectModal() {
    const modal = document.getElementById('bulkRejectModal');
    if (modal) { modal.classList.add('hidden'); modal.classList.remove('flex'); }
}

async function confirmBulkReject() {
    const reason = document.getElementById('bulkRejectionReason')?.value?.trim();
    if (!reason) {
        showNotification('Please provide a rejection reason', 'error');
        return;
    }

    const checkboxes = document.querySelectorAll('.timesheet-checkbox:checked');
    let successCount = 0, failCount = 0;

    for (const cb of checkboxes) {
        const id = cb.getAttribute('data-id');
        try {
            const res = await fetch(`/api/timesheets/${id}/reject`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                body: JSON.stringify({ rejection_reason: reason })
            });
            const data = await res.json();
            if (data.success) successCount++;
            else failCount++;
        } catch (e) { failCount++; }
    }

    closeBulkRejectModal();
    await loadSubmittedTimesheets();
    await loadApprovalStatistics();

    if (successCount > 0) {
        showNotification(`Rejected ${successCount} timesheet(s) successfully${failCount > 0 ? `, ${failCount} failed` : ''}!`, 'success');
    } else {
        showNotification('Failed to reject timesheets', 'error');
    }
}

// showNotification is provided globally by dashboard.blade.php → showToast()

const timesheetModal = document.getElementById('timesheetModal');
if (timesheetModal) {
    timesheetModal.addEventListener('click', function(e) {
        if (e.target === this) {
            closeTimesheetModal();
        }
    });
}

const confirmDeleteModal = document.getElementById('confirmDeleteModal');
if (confirmDeleteModal) {
    confirmDeleteModal.addEventListener('click', function(e) {
        if (e.target === this) {
            closeConfirmDelete();
        }
    });
}

// Submit modal click outside to close
const confirmSubmitModal = document.getElementById('confirmSubmitModal');
if (confirmSubmitModal) {
    confirmSubmitModal.addEventListener('click', function(e) {
        if (e.target === this) {
            closeSubmitModal();
        }
    });
}

// Bulk submit modal click outside to close
const confirmBulkSubmitModal = document.getElementById('confirmBulkSubmitModal');
if (confirmBulkSubmitModal) {
    confirmBulkSubmitModal.addEventListener('click', function(e) {
        if (e.target === this) {
            closeBulkSubmitModal();
        }
    });
}

// Bulk delete modal click outside to close
const confirmBulkDeleteModal = document.getElementById('confirmBulkDeleteModal');
if (confirmBulkDeleteModal) {
    confirmBulkDeleteModal.addEventListener('click', function(e) {
        if (e.target === this) {
            closeBulkDeleteModal();
        }
    });
}


document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        const modals = [
            { id: 'timesheetModal',          close: closeTimesheetModal },
            { id: 'confirmDeleteModal',      close: closeConfirmDelete },
            { id: 'confirmSubmitModal',      close: closeSubmitModal },
            { id: 'confirmBulkSubmitModal',  close: closeBulkSubmitModal },
            { id: 'confirmBulkDeleteModal',  close: closeBulkDeleteModal },
            { id: 'approveModal',            close: closeApproveModal },
            { id: 'rejectModal',             close: closeRejectModal },
            { id: 'bulkApproveModal',        close: closeBulkApproveModal },
            { id: 'bulkRejectModal',         close: closeBulkRejectModal },
        ];
        modals.forEach(({ id, close }) => {
            const el = document.getElementById(id);
            if (el && !el.classList.contains('hidden')) close();
        });
    }
});