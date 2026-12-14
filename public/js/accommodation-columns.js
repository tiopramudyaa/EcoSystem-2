/* Accommodation list: sort, search and filter from the column headers, like the Ticket list.
 * Everything runs in the browser on the rows the list already loaded (accRows). The server has
 * already limited those rows to what the user may see, so nothing here widens access.
 * Used by accommodation.js (renderAcc). Styles: /css/accommodation.css */

const ACC_NONE = '__none';
const ACC_CHECK = '<svg class="check" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>';

// kind: text (contains), set (tick values), date (from / to). sort: text, number or date.
const ACC_COLS = {
    type: {
        label: 'Type', kind: 'set', sort: 'text', get: r => r.type,
        options: () => [['support', 'Support'], ['project', 'Project']],
    },
    request_for: { label: 'Request For', noun: 'ticket or project', kind: 'text', sort: 'text', get: r => r.request_for, text: r => [r.request_for, r.ticket_description] },
    description: { label: 'Desc', noun: 'description', kind: 'text', sort: 'text', get: r => r.description },
    request_number: { label: 'Request Number', kind: 'text', sort: 'number', get: r => r.request_number },
    created_date: { label: 'Date', kind: 'date', sort: 'date', get: r => r.created_date },
    requester_name: {
        label: 'Requestor', kind: 'set', sort: 'text', get: r => r.requester_name, search: true,
        options: rows => accDistinct(rows.map(r => r.requester_name)),
    },
    approved_by_name: {
        label: 'Approved By', kind: 'set', sort: 'text', get: r => r.approved_by_name || '', search: true,
        options: rows => [[ACC_NONE, '(not approved yet)'], ...accDistinct(rows.map(r => r.approved_by_name))],
        key: r => r.approved_by_name || ACC_NONE,
    },
    status: {
        label: 'Status', kind: 'set', sort: 'text', get: r => r.status,
        options: () => Object.entries(ACC_STATUS).map(([k, v]) => [k, v[0]]),
    },
    email_status: {
        label: 'Email', kind: 'set', sort: 'text',
        get: r => (r.status === 'draft' ? '' : r.email_status || ''),
        options: () => [...Object.entries(ACC_EMAIL).map(([k, v]) => [k, v[0]]), [ACC_NONE, 'Not applicable (draft)']],
        key: r => (r.status === 'draft' ? ACC_NONE : r.email_status || ACC_NONE),
    },
};

const accCol = {
    sort: null,          // { col, dir }
    text: {},            // col -> lower case word
    sets: {},            // col -> Set of ticked keys
    dates: {},           // col -> { from, to }
    open: null,          // column whose panel is open
};

function accDistinct(values) {
    return [...new Set(values.filter(Boolean))]
        .sort((a, b) => a.localeCompare(b, undefined, { sensitivity: 'base' }))
        .map(v => [v, v]);
}

function accKeyOf(def, r) {
    return def.key ? def.key(r) : String(def.get(r) ?? '');
}

function accColActive(col) {
    const def = ACC_COLS[col];
    if (def.kind === 'text') return !!accCol.text[col];
    if (def.kind === 'set') return !!(accCol.sets[col] && accCol.sets[col].size);
    const d = accCol.dates[col];
    return !!(d && (d.from || d.to));
}

function accColFilterCount() {
    return Object.keys(ACC_COLS).filter(accColActive).length;
}

// Rows that pass every column filter (the status tabs and the search box are applied by the caller).
function accFilterColumns(rows) {
    return rows.filter(r => Object.keys(ACC_COLS).every(col => {
        if (!accColActive(col)) return true;
        const def = ACC_COLS[col];
        if (def.kind === 'text') return (def.text ? def.text(r) : [def.get(r)]).some(v => String(v ?? '').toLowerCase().includes(accCol.text[col]));
        if (def.kind === 'set') return accCol.sets[col].has(accKeyOf(def, r));
        const v = def.get(r) || '';
        const d = accCol.dates[col];
        return !!v && (!d.from || v >= d.from) && (!d.to || v <= d.to);
    }));
}

// Empty values always go last, whichever way the column is sorted.
function accSortRows(rows) {
    if (!accCol.sort) return rows;
    const { col, dir } = accCol.sort;
    const def = ACC_COLS[col];
    const sign = dir === 'desc' ? -1 : 1;
    return rows
        .map((r, i) => ({ r, i, v: def.get(r) }))
        .sort((a, b) => {
            const ea = a.v === '' || a.v == null, eb = b.v === '' || b.v == null;
            if (ea || eb) return ea === eb ? a.i - b.i : (ea ? 1 : -1);
            let c;
            if (def.sort === 'number') c = (parseInt(a.v, 10) || 0) - (parseInt(b.v, 10) || 0);
            else if (def.sort === 'date') c = String(a.v).localeCompare(String(b.v));
            else c = String(a.v).localeCompare(String(b.v), undefined, { numeric: true, sensitivity: 'base' });
            return c ? c * sign : a.i - b.i;
        })
        .map(x => x.r);
}

// ── Header buttons ──────────────────────────────────────────────────────

function accRefreshHeaders() {
    document.querySelectorAll('#accHead th[data-col]').forEach(th => {
        const col = th.dataset.col;
        const sort = accCol.sort && accCol.sort.col === col ? accCol.sort.dir : '';
        th.classList.toggle('is-filtered', accColActive(col));
        th.classList.toggle('is-sorted', !!sort);
        th.classList.toggle('is-open', accCol.open === col);
        th.querySelector('.sort').textContent = sort === 'asc' ? '↑' : sort === 'desc' ? '↓' : '⇅';
        th.setAttribute('aria-sort', sort === 'asc' ? 'ascending' : sort === 'desc' ? 'descending' : 'none');
    });
    const n = accColFilterCount();
    const clear = document.getElementById('accClearCols');
    if (clear) {
        clear.style.display = n || accCol.sort ? '' : 'none';
        clear.querySelector('.n').textContent = n ? ` (${n})` : '';
    }
}

function accClearAllColumns() {
    accCol.sort = null;
    accCol.text = {};
    accCol.sets = {};
    accCol.dates = {};
    accCloseCol();
    renderAcc();
}

// ── Panel ───────────────────────────────────────────────────────────────

function accCloseCol() {
    accCol.open = null;
    const p = document.getElementById('accColPanel');
    if (p) p.style.display = 'none';
    accRefreshHeaders();
}

function toggleAccCol(event, col) {
    event.stopPropagation();
    if (accCol.open === col) { accCloseCol(); return; }
    accCol.open = col;
    accBuildPanel(col);
    const th = event.currentTarget.closest('th') || event.currentTarget; // on a phone the hidden columns are opened from a menu
    const p = document.getElementById('accColPanel');
    p.style.display = 'block';
    const rect = th.getBoundingClientRect();
    const width = p.offsetWidth;
    p.style.left = Math.max(8, Math.min(rect.left, window.innerWidth - width - 8)) + 'px';
    p.style.top = (rect.bottom + 4) + 'px';
    accRefreshHeaders();
    p.querySelector('input[type=text], input[type=search], input[type=date]')?.focus({ preventScroll: true });
}

// Phone only: the columns that are hidden in the table are reached from this menu.
function accOpenColFromMenu(select) {
    const col = select.value;
    select.value = '';
    if (!col) return;
    accCol.open = null;
    toggleAccCol({ stopPropagation() {}, currentTarget: select }, col);
}

function accBuildPanel(col) {
    const def = ACC_COLS[col];
    let p = document.getElementById('accColPanel');
    if (!p) {
        p = document.createElement('div');
        p.id = 'accColPanel';
        p.className = 'acc-colpanel';
        p.setAttribute('role', 'dialog');
        p.addEventListener('click', e => e.stopPropagation());
        document.body.appendChild(p);
    }

    let filter = '';
    let apply = '';
    if (def.kind === 'text') {
        filter = `
            <label class="lbl" for="accColText">Search ${accEsc(def.noun || def.label.toLowerCase())}</label>
            <input type="text" id="accColText" autocomplete="off" placeholder="Type a keyword"
                value="${accEsc(accCol.text[col] || '')}" oninput="accOnText('${col}', this.value)">`;
    } else if (def.kind === 'date') {
        const d = accCol.dates[col] || {};
        filter = `
            <label class="lbl" for="accColFrom">From</label>
            <input type="date" data-acc-date aria-label="From" id="accColFrom" value="${accEsc(d.from || '')}">
            <div class="gap"></div>
            <label class="lbl" for="accColTo">To</label>
            <input type="date" data-acc-date aria-label="To" id="accColTo" value="${accEsc(d.to || '')}">
            <p class="err" id="accColDateErr" style="display:none;">"To" must be on or after "From".</p>`;
        apply = `<button type="button" class="apply" onclick="accApplyDate('${col}')">Apply</button>`;
    } else {
        // Options come from every row the user can see, so a value never disappears after ticking it.
        const options = def.options(accRows);
        const ticked = accCol.sets[col] || new Set();
        filter = `
            ${def.search && options.length > 6 ? `<input type="search" placeholder="Search ${accEsc(def.label.toLowerCase())}" oninput="accOnOptionSearch(this.value)" aria-label="Search the list">` : ''}
            <div class="acc-colopts" id="accColOpts">
                <button type="button" class="item" onclick="accPickAll('${col}')"><span>All</span></button>
                ${options.map(([k, label]) => `
                    <button type="button" class="item ${ticked.has(k) ? 'on' : ''}" data-key="${accEsc(k)}" data-label="${accEsc(label.toLowerCase())}" aria-pressed="${ticked.has(k)}" onclick="accPick('${col}', this)">
                        <span>${accEsc(label)}</span>${ACC_CHECK}
                    </button>`).join('')}
            </div>`;
    }

    const dir = accCol.sort && accCol.sort.col === col ? accCol.sort.dir : '';
    p.innerHTML = `
        <div>${filter}</div>
        <div class="acc-colpanel-sort">
            <span class="lbl">Sort</span>
            <div class="row">
                <button type="button" class="${dir === 'asc' ? 'on' : ''}" onclick="accSetSort('${col}','asc')">↑ Ascending</button>
                <button type="button" class="${dir === 'desc' ? 'on' : ''}" onclick="accSetSort('${col}','desc')">↓ Descending</button>
            </div>
        </div>
        <div class="acc-colpanel-foot">
            <button type="button" onclick="accClearCol('${col}')">Clear</button>
            ${apply}
        </div>`;
    accDatePickers(p);
}

function accOnText(col, value) {
    const v = value.trim().toLowerCase();
    if (v) accCol.text[col] = v; else delete accCol.text[col];
    renderAcc();
}

function accApplyDate(col) {
    const from = document.getElementById('accColFrom').value;
    const to = document.getElementById('accColTo').value;
    const bad = from && to && to < from;
    document.getElementById('accColDateErr').style.display = bad ? '' : 'none';
    if (bad) return;
    if (from || to) accCol.dates[col] = { from, to }; else delete accCol.dates[col];
    accCloseCol();
    renderAcc();
}

function accPick(col, btn) {
    btn.classList.toggle('on');
    btn.setAttribute('aria-pressed', btn.classList.contains('on'));
    const keys = [...document.querySelectorAll('#accColOpts .item.on')].map(i => i.dataset.key);
    if (keys.length) accCol.sets[col] = new Set(keys); else delete accCol.sets[col];
    renderAcc();
}

function accPickAll(col) {
    delete accCol.sets[col];
    document.querySelectorAll('#accColOpts .item.on').forEach(i => { i.classList.remove('on'); i.setAttribute('aria-pressed', 'false'); });
    renderAcc();
}

function accOnOptionSearch(value) {
    const q = value.trim().toLowerCase();
    document.querySelectorAll('#accColOpts .item[data-label]').forEach(o => { o.style.display = !q || o.dataset.label.includes(q) ? '' : 'none'; });
}

// Choosing the direction that is already on turns the sort off.
function accSetSort(col, dir) {
    accCol.sort = accCol.sort && accCol.sort.col === col && accCol.sort.dir === dir ? null : { col, dir };
    accCloseCol();
    renderAcc();
}

function accClearCol(col) {
    delete accCol.text[col];
    delete accCol.sets[col];
    delete accCol.dates[col];
    if (accCol.sort && accCol.sort.col === col) accCol.sort = null;
    accCloseCol();
    renderAcc();
}

// The calendar of a date box lives in <body>, outside the panel: a click in it must not close the panel.
const accInCalendar = e => (e.composedPath ? e.composedPath() : []).some(n => n.classList && n.classList.contains('flatpickr-calendar'));
document.addEventListener('click', e => { if (accCol.open && !accInCalendar(e)) accCloseCol(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape' && accCol.open) accCloseCol(); });
window.addEventListener('resize', () => { if (accCol.open) accCloseCol(); });
document.addEventListener('scroll', e => {
    if (accCol.open && !(e.target.closest && e.target.closest('#accColPanel'))) accCloseCol();
}, true);
