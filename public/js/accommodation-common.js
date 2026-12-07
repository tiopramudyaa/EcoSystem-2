/* Accommodation: helpers shared by the list page (accommodation.js) and the request page
 * (accommodation-show.js). Data comes from /api/accommodation-requests.
 * Look and feel lives in /css/accommodation.css. */

const ACC_STATUS = {
    draft:     ['Draft',     's-draft'],
    submitted: ['Submitted', 's-submitted'],
    approved:  ['Approved',  's-approved'],
    rejected:  ['Rejected',  's-rejected'],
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
