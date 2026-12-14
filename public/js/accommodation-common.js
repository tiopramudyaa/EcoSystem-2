/* Accommodation: helpers shared by the list page (accommodation.js) and the request page
 * (accommodation-show.js). Data comes from /api/accommodation-requests.
 * Look and feel lives in /css/accommodation.css. */

const ACC_STATUS = {
    draft:     ['Draft',     's-draft'],
    submitted: ['Submitted', 's-submitted'],
    approved:  ['Approved',  's-approved'],
    rejected:  ['Rejected',  's-rejected'],
    cancelled: ['Cancelled', 's-cancelled'],
};

const ACC_EMAIL = {
    pending: ['Not sent yet', 'e-pending'],
    sent:    ['Sent',         'e-sent'],
    failed:  ['Failed',       'e-failed'],
};

const ACC_TYPE = { support: 'Support', project: 'Project' };

// Plane, train and hotel look the same on every screen: one icon, one colour.
const ACC_KIND = {
    plane: ['Plane', 'fa-plane',  'k-plane'],
    train: ['Train', 'fa-train',  'k-train'],
    hotel: ['Hotel', 'fa-bed',    'k-hotel'],
};

function accCsrf() {
    return document.querySelector('meta[name="csrf-token"]')?.content;
}

function accEsc(value) {
    return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function accYmd(d) {
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

// The browser's own date box follows the browser language, so it can show the month first (09/12/2026
// means September for an en-US browser). The app's calendar (flatpickr, as in Delivery and Inventory)
// shows "09 Dec 2026", day first, whatever the browser says, and the form still sends Y-m-d.
// Without flatpickr (the CDN is blocked) the native box keeps working.
function accDatePickers(root) {
    if (typeof flatpickr === 'undefined') return;
    (root || document).querySelectorAll('input[data-acc-date]').forEach(el => {
        if (el._flatpickr) return;
        const label = el.getAttribute('aria-label') || '';
        flatpickr(el, {
            dateFormat: 'Y-m-d',
            altInput: true,
            altFormat: 'd M Y',
            allowInput: false,
            disableMobile: true,
            monthSelectorType: 'static',
            locale: { firstDayOfWeek: 1 },
            appendTo: document.body,
            minDate: el.getAttribute('min') || null,
            onReady(selected, str, fp) {
                if (label) fp.altInput.setAttribute('aria-label', label);
                const bar = document.createElement('div');
                bar.className = 'fp-actions';
                bar.innerHTML = '<button type="button" data-fp-today>Today</button><button type="button" data-fp-clear>Clear</button>';
                bar.querySelector('[data-fp-today]').addEventListener('click', () => { fp.setDate(new Date(), true); fp.close(); });
                bar.querySelector('[data-fp-clear]').addEventListener('click', () => { fp.clear(); fp.close(); });
                fp.calendarContainer.appendChild(bar);
            },
        });
    });
}

// Setting .value on a wired box would leave the visible text behind, so go through the picker.
function accSetDate(el, value) {
    if (el._flatpickr) el._flatpickr.setDate(value || null, false);
    else el.value = value || '';
}

function accSetMinDate(el, min) {
    if (el._flatpickr) el._flatpickr.set('minDate', min || null);
    el.min = min || '';
}

function accDate(value) {
    if (!value) return '-';
    return new Date(value + 'T00:00:00').toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

// "12 Dec" without the year, for the compact itinerary.
function accDateShort(value) {
    if (!value) return '-';
    return new Date(value + 'T00:00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });
}

// "Today", "Yesterday" or "12 Dec 2026", for the day dividers in the chat.
function accDayLabel(ymd) {
    if (!ymd) return '';
    const today = new Date();
    const yesterday = new Date();
    yesterday.setDate(today.getDate() - 1);
    if (ymd === accYmd(today)) return 'Today';
    if (ymd === accYmd(yesterday)) return 'Yesterday';
    return accDate(ymd);
}

function accSize(bytes) {
    if (bytes >= 1048576) return (bytes / 1048576).toFixed(1) + ' MB';
    return Math.max(1, Math.round(bytes / 1024)) + ' KB';
}

function accInitials(name) {
    const parts = String(name || '?').trim().split(/\s+/).filter(Boolean);
    return ((parts[0]?.[0] || '?') + (parts.length > 1 ? parts[parts.length - 1][0] : '')).toUpperCase();
}

function accPill(map, key) {
    const [label, cls] = map[key] || [key, ''];
    return `<span class="acc-pill ${cls}">${accEsc(label)}</span>`;
}

function accTypeTag(type) {
    return `<span class="acc-tag ${type === 'project' ? 't-project' : 't-support'}">${accEsc(ACC_TYPE[type] || type)}</span>`;
}

// Small coloured square holding the plane, train or hotel icon.
function accKindIcon(kind) {
    const [label, icon, cls] = ACC_KIND[kind] || [kind, 'fa-circle', ''];
    return `<span class="acc-kind ${cls}" title="${accEsc(label)}"><i class="fas ${icon}"></i></span>`;
}

async function accFetch(url, options = {}) {
    const isForm = options.body instanceof FormData;
    const res = await fetch(url, {
        credentials: 'same-origin',
        ...options,
        headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': accCsrf(),
            ...(options.body && !isForm ? { 'Content-Type': 'application/json' } : {}),
            ...(options.headers || {}),
        },
    });
    let json = null;
    try { json = await res.json(); } catch (e) { /* not JSON */ }
    return { ok: res.ok && json?.success, status: res.status, json };
}

// Validation errors come back as { message, errors: { field: [..] } }.
function accMessage(json, fallback) {
    const first = json?.errors ? Object.values(json.errors)[0]?.[0] : null;
    return first || json?.message || fallback;
}

// ── Recipients: To, CC and BCC as chips (same idea as the ticket reply box) ──────────────────
// To is green, CC is blue, BCC is purple. Type an address and press Enter (or comma, space, paste),
// click x to remove, drag a chip onto another row to move it. One address lives in one row only.
// Used by the create form (#accRecip) and the resend box on the request page (#adRecip).

const ACC_EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const ACC_ZONES = [['to', 'To'], ['cc', 'CC'], ['bcc', 'BCC']];
const ACC_HISTORY_KEY = 'ec_email_history'; // shared with the ticket reply box, so its addresses are suggested here too
const ACC_RECIP = {};

function accHistory() {
    try { return JSON.parse(localStorage.getItem(ACC_HISTORY_KEY) || '[]'); } catch (e) { return []; }
}

function accRemember(email) {
    if (!ACC_EMAIL_RE.test(email)) return;
    const lower = email.toLowerCase();
    const list = accHistory().filter(e => e.toLowerCase() !== lower);
    list.unshift(email);
    try { localStorage.setItem(ACC_HISTORY_KEY, JSON.stringify(list.slice(0, 100))); } catch (e) { /* storage full or blocked */ }
}

function accRecipInit(rootId, lists = {}, limits = {}) {
    const root = document.getElementById(rootId);
    if (!root) return;

    const clean = a => (a || []).map(x => String(x).trim()).filter(Boolean);
    const st = ACC_RECIP[rootId] = {
        root,
        lists: { to: clean(lists.to), cc: clean(lists.cc), bcc: clean(lists.bcc) },
        max: { to: limits.max_to || 10, cc: limits.max_cc || 10, bcc: limits.max_bcc || 10 },
        drag: null,
        suggestIdx: -1,
    };

    root.innerHTML = ACC_ZONES.map(([z, label]) => `
        <div class="acc-zone z-${z}" data-zone="${z}">
            <span class="acc-zone-label">${label}</span>
            <div class="acc-chips"></div>
            <div class="acc-zone-input">
                <input type="text" class="acc-zone-field" data-zone="${z}" autocomplete="off" aria-label="${label}"
                    placeholder="Add email and press Enter...">
                <div class="acc-suggest" style="display:none;"></div>
            </div>
        </div>`).join('');
    ACC_ZONES.forEach(([z]) => accRecipRender(st, z));

    if (root._accBound) return; // listeners are on the root and look the state up each time
    root._accBound = true;

    const zoneOf = el => el.closest?.('.acc-zone');
    const S = () => ACC_RECIP[rootId];

    root.addEventListener('keydown', e => {
        const input = e.target.closest?.('.acc-zone-field');
        if (!input) return;
        const s = S(), z = input.dataset.zone;
        const box = zoneOf(input).querySelector('.acc-suggest');
        const open = box.style.display !== 'none';

        if (e.key === 'Escape' && open) { e.preventDefault(); accRecipHideSuggest(s); return; }
        if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && open) {
            e.preventDefault();
            const items = box.querySelectorAll('[data-email]');
            s.suggestIdx = Math.max(-1, Math.min(items.length - 1, s.suggestIdx + (e.key === 'ArrowDown' ? 1 : -1)));
            items.forEach((it, i) => it.classList.toggle('on', i === s.suggestIdx));
            if (s.suggestIdx >= 0) items[s.suggestIdx].scrollIntoView({ block: 'nearest' });
            return;
        }
        if ((e.key === 'Enter' || e.key === ',') && open && s.suggestIdx >= 0) {
            e.preventDefault();
            accRecipAdd(s, z, box.querySelectorAll('[data-email]')[s.suggestIdx].dataset.email);
            input.value = '';
            accRecipHideSuggest(s);
            return;
        }
        if (e.key === 'Enter' || e.key === ',' || e.key === ';') {
            e.preventDefault();
            accRecipCommit(s, z);
        } else if (e.key === 'Backspace' && input.value === '' && s.lists[z].length) {
            s.lists[z].pop();
            accRecipRender(s, z);
        }
    });

    root.addEventListener('input', e => {
        const input = e.target.closest?.('.acc-zone-field');
        if (!input) return;
        input.classList.remove('bad');
        accRecipSuggest(S(), input);
    });

    // Commit what is typed when leaving the field. The delay lets a click on a suggestion land first.
    root.addEventListener('focusout', e => {
        const input = e.target.closest?.('.acc-zone-field');
        if (!input) return;
        setTimeout(() => { const s = S(); if (s) { accRecipCommit(s, input.dataset.zone, true); accRecipHideSuggest(s); } }, 150);
    });

    root.addEventListener('paste', e => {
        const input = e.target.closest?.('.acc-zone-field');
        if (!input) return;
        e.preventDefault();
        input.value = (e.clipboardData || window.clipboardData).getData('text');
        accRecipCommit(S(), input.dataset.zone);
    });

    root.addEventListener('mousedown', e => {
        const pick = e.target.closest?.('.acc-suggest [data-email]');
        if (!pick) return;
        e.preventDefault();
        const s = S(), z = zoneOf(pick).dataset.zone;
        accRecipAdd(s, z, pick.dataset.email);
        const input = zoneOf(pick).querySelector('.acc-zone-field');
        input.value = '';
        input.focus();
        accRecipHideSuggest(s);
    });

    root.addEventListener('click', e => {
        const rm = e.target.closest?.('.acc-chip button');
        if (rm) {
            const chip = rm.closest('.acc-chip'), s = S(), z = chip.dataset.zone;
            s.lists[z] = s.lists[z].filter(x => x.toLowerCase() !== chip.dataset.email.toLowerCase());
            accRecipRender(s, z);
            return;
        }
        const zone = zoneOf(e.target);
        if (zone && !e.target.closest('.acc-suggest')) zone.querySelector('.acc-zone-field').focus();
    });

    // Drag a chip to another row to move it.
    root.addEventListener('dragstart', e => {
        const chip = e.target.closest?.('.acc-chip');
        if (!chip) return;
        S().drag = { email: chip.dataset.email, zone: chip.dataset.zone };
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', chip.dataset.email);
        requestAnimationFrame(() => chip.classList.add('dragging'));
    });
    root.addEventListener('dragend', () => {
        root.querySelectorAll('.dragging').forEach(c => c.classList.remove('dragging'));
        root.querySelectorAll('.acc-zone.drop-ok').forEach(z => z.classList.remove('drop-ok'));
        S().drag = null;
    });
    root.addEventListener('dragover', e => { if (zoneOf(e.target) && S().drag) { e.preventDefault(); e.dataTransfer.dropEffect = 'move'; } });
    root.addEventListener('dragenter', e => {
        const zone = zoneOf(e.target);
        if (zone && S().drag && zone.dataset.zone !== S().drag.zone) { e.preventDefault(); zone.classList.add('drop-ok'); }
    });
    root.addEventListener('dragleave', e => {
        const zone = zoneOf(e.target);
        if (zone && !zone.contains(e.relatedTarget)) zone.classList.remove('drop-ok');
    });
    root.addEventListener('drop', e => {
        const zone = zoneOf(e.target), s = S();
        if (!zone || !s.drag) return;
        e.preventDefault();
        zone.classList.remove('drop-ok');
        const { email, zone: from } = s.drag;
        s.drag = null;
        if (zone.dataset.zone !== from) accRecipAdd(s, zone.dataset.zone, email);
    });
}

function accRecipRender(st, zone) {
    const box = st.root.querySelector(`.acc-zone[data-zone="${zone}"] .acc-chips`);
    if (!box) return;
    box.innerHTML = st.lists[zone].map(email => `
        <span class="acc-chip" draggable="true" data-email="${accEsc(email)}" data-zone="${zone}" title="${accEsc(email)}. Drag to move to another row.">
            <span>${accEsc(email)}</span>
            <button type="button" aria-label="Remove ${accEsc(email)}">&times;</button>
        </span>`).join('');
}

// Put an address in a row. An address already in another row moves here, so it never sits in two rows.
function accRecipAdd(st, zone, email) {
    const lower = email.toLowerCase();
    if (st.lists[zone].some(x => x.toLowerCase() === lower)) return 'dup';
    if (st.lists[zone].length >= st.max[zone]) {
        showNotification(`At most ${st.max[zone]} addresses in ${zone.toUpperCase()}.`, 'error');
        return 'max';
    }
    ACC_ZONES.forEach(([z]) => {
        if (z !== zone && st.lists[z].some(x => x.toLowerCase() === lower)) {
            st.lists[z] = st.lists[z].filter(x => x.toLowerCase() !== lower);
            accRecipRender(st, z);
        }
    });
    st.lists[zone].push(email);
    accRemember(email);
    accRecipRender(st, zone);
    return 'ok';
}

// Turn the typed text into chips. A bad address stays in the box (red) so it can be fixed.
function accRecipCommit(st, zone, viaBlur = false) {
    const input = st.root.querySelector(`.acc-zone-field[data-zone="${zone}"]`);
    if (!input) return;
    const parts = input.value.split(/[,;\s]+/).map(s => s.trim()).filter(Boolean);
    const invalid = [];
    parts.forEach(p => { if (ACC_EMAIL_RE.test(p)) accRecipAdd(st, zone, p); else invalid.push(p); });

    if (invalid.length) {
        input.value = invalid.join(', ');
        input.classList.add('bad');
        if (!viaBlur) showNotification('Invalid email address: ' + invalid.join(', '), 'error');
    } else {
        input.value = '';
        input.classList.remove('bad');
    }
    accRecipHideSuggest(st);
}

function accRecipSuggest(st, input) {
    const q = input.value.trim().toLowerCase();
    const box = input.parentElement.querySelector('.acc-suggest');
    if (!q) { accRecipHideSuggest(st); return; }

    const used = new Set(ACC_ZONES.flatMap(([z]) => st.lists[z].map(x => x.toLowerCase())));
    const matches = accHistory().filter(e => e.toLowerCase().includes(q) && !used.has(e.toLowerCase())).slice(0, 6);
    if (!matches.length) { accRecipHideSuggest(st); return; }

    st.suggestIdx = -1;
    box.innerHTML = matches.map(e => `<button type="button" data-email="${accEsc(e)}">${accEsc(e)}</button>`).join('');
    box.style.display = 'block';
}

function accRecipHideSuggest(st) {
    st.root.querySelectorAll('.acc-suggest').forEach(b => { b.style.display = 'none'; });
    st.suggestIdx = -1;
}

// Current addresses, after committing whatever is still typed. `invalid` lists text that is not an address.
function accRecipGet(rootId) {
    const st = ACC_RECIP[rootId];
    if (!st) return { to: [], cc: [], bcc: [], invalid: [] };
    ACC_ZONES.forEach(([z]) => accRecipCommit(st, z, true));
    const invalid = Array.from(st.root.querySelectorAll('.acc-zone-field')).map(i => i.value.trim()).filter(Boolean);
    return { to: [...st.lists.to], cc: [...st.lists.cc], bcc: [...st.lists.bcc], invalid };
}
