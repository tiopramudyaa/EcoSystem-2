/* Accommodation request page, laid out like a support ticket: inbox of requests in the sidebar,
 * conversation in the middle, properties and actions on the right. Opened by clicking a row of the list.
 * Every rule is enforced again on the server. Styles: /css/accommodation.css */

let accCurrent = null;      // request shown on this page
let accBusy = false;

// ── Detail ──────────────────────────────────────────────────────────────

async function loadAccPage() {
    const { ok, json } = await accFetch(`/api/accommodation-requests/${ACC_ID}`);
    if (!ok) {
        const err = document.getElementById('accPageError');
        err.textContent = accMessage(json, 'This request could not be opened.');
        err.style.display = 'block';
        document.getElementById('adChat').innerHTML = '';
        return;
    }
    renderAccDetail(json.data);
    accChatSeen = null;
    loadAccMessages(true);
    clearInterval(accChatTimer);
    accChatTimer = setInterval(() => { if (!document.hidden) loadAccMessages(false); }, 15000);
}

function accShow(id, on, display = 'block') {
    document.getElementById(id).style.display = on ? display : 'none';
}

function accToggle(id, on) {
    document.getElementById(id).classList.toggle('acc-hidden', !on);
}

// One line in Properties: plain label and value, empty values dimmed.
function accProp(label, value) {
    const has = value !== null && value !== undefined && String(value).trim() !== '';
    return `<div><dt>${accEsc(label)}</dt><dd class="${has ? '' : 'dim'}">${has ? accEsc(value) : 'None'}</dd></div>`;
}

// One stop of the itinerary: kind icon, who, route, dates.
function accStopHtml(i) {
    const hotel = i.accommodation_type === 'hotel';
    const route = hotel
        ? `<b style="font-weight:600;">${accEsc(i.destination)}</b>`
        : `${accEsc(i.leave_from || '-')}<i class="fas fa-arrow-right"></i><b style="font-weight:600;">${accEsc(i.destination)}</b>`;
    const same = i.start_date === i.finish_date;
    const when = same ? accDateShort(i.start_date) : `${accDateShort(i.start_date)} to ${accDateShort(i.finish_date)}`;
    const nights = i.nights ? `<em>${i.nights} night${i.nights === 1 ? '' : 's'}</em>` : '';
    return `
        <div class="acc-stop">
            ${accKindIcon(i.accommodation_type)}
            <div class="body">
                <div class="who">${accEsc(i.employee_name)}<span>${accEsc(i.type_label)}</span></div>
                <div class="route">${route}</div>
                <div class="when">${accEsc(when)}${nights}</div>
                ${i.notes ? `<div class="note">${accEsc(i.notes)}</div>` : ''}
            </div>
        </div>`;
}

function renderAccDetail(r) {
    accCurrent = r;

    document.getElementById('adTitle').textContent = r.description || `Request ${r.request_number}`;
    document.getElementById('adNumber').textContent = `#${r.request_number}`;
    document.getElementById('adStatus').innerHTML = accPill(ACC_STATUS, r.status);
    document.getElementById('adType').innerHTML = accTypeTag(r.type);

    const names = r.employee_names || [];
    const who = names.length > 2 ? `${names.slice(0, 2).join(', ')} +${names.length - 2}` : names.join(', ');
    const n = r.items.length;
    document.getElementById('adSubtitle').innerHTML = `
        <span title="${accEsc(names.join(', '))}"><i class="fas fa-user"></i>${accEsc(who)}</span>
        <span><i class="fas fa-list"></i>${n} row${n === 1 ? '' : 's'}</span>
        <span><i class="far fa-clock"></i>${accEsc(r.created_at)}</span>`;

    document.getElementById('adFacts').innerHTML = [
        accProp('Request Number', r.request_number),
        accProp('Request Date', accDate(r.created_date)),
        accProp(r.type === 'support' ? 'Ticket' : 'Project', r.request_for),
        accProp('Request By', r.requester_name),
        accProp('Approved By', r.decided_by_name ? `${r.decided_by_name}, ${r.decided_at}` : ''),
        accProp('To', r.to_email),
        accProp('CC', (r.cc_emails || []).join(', ')),
        accProp('BCC', (r.bcc_emails || []).join(', ')),
    ].join('');

    // One block per row: which kind, who, from where to where, when.
    accShow('adItemsBox', n > 0);
    document.getElementById('adItemsCount').textContent = n ? `${n} row${n === 1 ? '' : 's'}` : '';
    document.getElementById('adItems').innerHTML = (r.items || []).map(accStopHtml).join('');

    accShow('adNotesBox', !!r.notes);
    document.getElementById('adNotes').textContent = r.notes || '';

    const files = r.attachments || [];
    accShow('adFilesBox', files.length > 0);
    document.getElementById('adFiles').innerHTML = files.map(f =>
        `<li><a href="${accEsc(f.url)}"><i class="fas fa-paperclip" style="font-size:.7rem;margin-right:.35rem;"></i>${accEsc(f.name)}</a> <small>${accSize(f.size)}</small></li>`
    ).join('');

    accShow('adRejectBox', r.status === 'rejected');
    document.getElementById('adRejectReason').textContent = r.rejection_reason || '';

    renderAccEmail(r);

    // Reset the reject form, then show only the buttons this person may use.
    cancelRejectAcc(r);

    accToggle('adDeleteBtn', r.can_delete);
    accToggle('adEditBtn', r.can_edit);
    accToggle('adSubmitDraftBtn', r.can_submit);
    accToggle('adResendBtn', r.can_resend);

    const any = r.can_delete || r.can_edit || r.can_submit || r.can_decide || r.can_resend;
    accToggle('adActionsCard', any);

    // A draft has no conversation yet: say so instead of showing an empty chat.
    const chat = r.status !== 'draft';
    document.getElementById('adChatForm').style.display = chat ? 'block' : 'none';
    if (!chat) {
        document.getElementById('adChat').innerHTML = `
            <div class="acc-empty">
                <div class="ico"><i class="fas fa-lock"></i></div>
                <strong style="color:var(--acc-ink);">The conversation opens after you submit</strong>
                <span>This request is still a draft, so only you can see it. Submit it to talk with the approvers.</span>
            </div>`;
    }

    markAccInbox();
}

// Email result of an approved request, with the fix-and-resend fields when it failed.
function renderAccEmail(r) {
    const box = document.getElementById('adEmailBox');
    if (r.status !== 'approved') {
        accShow('adEmailBox', false);
        return;
    }
    const states = {
        sent:    ['alert-ok',  'fa-circle-check',       `Email sent${r.email_sent_at ? ' on ' + r.email_sent_at : ''}.`],
        failed:  ['alert-bad', 'fa-triangle-exclamation', 'The email could not be sent.' + (r.email_error ? ' Reason: ' + r.email_error : '')],
        pending: ['',          'fa-hourglass-half',      'The email is being sent.'],
    };
    const [cls, icon, message] = states[r.email_status] || states.pending;
    box.className = `acc-card ${cls}`;
    box.innerHTML = `<h4>Email</h4>
        <p><i class="fas ${icon}" style="margin-right:.4rem;"></i>${accEsc(message)}</p>`
        + (r.can_resend ? `
        <div class="acc-resend">
            <small>You can correct the addresses before sending again.</small>
            <input type="email" id="adResendTo" class="acc-input" value="${accEsc(r.to_email)}" maxlength="255" aria-label="Send email to" placeholder="To">
            <input type="text" id="adResendCc" class="acc-input" value="${accEsc((r.cc_emails || []).join(', '))}" aria-label="CC" placeholder="CC, separated by commas">
            <input type="text" id="adResendBcc" class="acc-input" value="${accEsc((r.bcc_emails || []).join(', '))}" aria-label="BCC" placeholder="BCC, separated by commas">
        </div>` : '');
    accShow('adEmailBox', true);
}

function startRejectAcc() {
    accToggle('adRejectForm', true);
    accToggle('adConfirmRejectBtn', true);
    accToggle('adCancelRejectBtn', true);
    accToggle('adRejectBtn', false);
    accToggle('adApproveBtn', false);
    document.getElementById('adReason').focus();
}

function cancelRejectAcc(r = accCurrent) {
    accToggle('adRejectForm', false);
    document.getElementById('adReason').value = '';
    accToggle('adConfirmRejectBtn', false);
    accToggle('adCancelRejectBtn', false);
    accToggle('adRejectBtn', !!r?.can_decide);
    accToggle('adApproveBtn', !!r?.can_decide);
}

const ACC_FOOTER_BUTTONS = ['adDeleteBtn', 'adEditBtn', 'adSubmitDraftBtn', 'adRejectBtn', 'adConfirmRejectBtn', 'adCancelRejectBtn', 'adApproveBtn', 'adResendBtn'];

async function accAction(path, body) {
    if (accBusy || !accCurrent) return null;
    accBusy = true;
    const buttons = ACC_FOOTER_BUTTONS.map(id => document.getElementById(id));
    buttons.forEach(b => b.disabled = true);
    try {
        const result = await accFetch(`/api/accommodation-requests/${accCurrent.id}/${path}`, {
            method: 'POST',
            ...(body ? { body: JSON.stringify(body) } : {}),
        });
        // Refresh from the server answer so the page and the server agree.
        if (result.json?.data) {
            renderAccDetail(result.json.data);
            loadAccMessages(true);
            loadAccInbox();
        }
        return result;
    } finally {
        accBusy = false;
        buttons.forEach(b => b.disabled = false);
    }
}

async function submitDraftAcc() {
    const r = await accAction('submit');
    if (!r) return;
    showNotification(r.ok ? r.json.message : accMessage(r.json, 'Failed to submit'), r.ok ? 'success' : 'error');
}

async function deleteAcc() {
    if (!accCurrent || !confirm(`Delete draft ${accCurrent.request_number}? This cannot be undone.`)) return;
    const r = await accAction('delete');
    if (!r) return;
    if (!r.ok) {
        showNotification(accMessage(r.json, 'Failed to delete'), 'error');
        return;
    }
    showNotification(r.json.message, 'success');
    setTimeout(() => { location.href = '/accommodation'; }, 600);
}

async function approveAcc() {
    const r = await accAction('approve');
    if (!r) return;
    if (!r.ok && !r.json?.data) {
        showNotification(accMessage(r.json, 'Failed to approve'), 'error');
        return;
    }
    // Approved but the email failed still returns success; the message tells which.
    showNotification(r.json.message, r.json.data?.email_status === 'sent' ? 'success' : 'warning');
}

async function confirmRejectAcc() {
    const reason = document.getElementById('adReason').value.trim();
    if (!reason) {
        showNotification('Write the reason for rejection.', 'error');
        document.getElementById('adReason').focus();
        return;
    }
    const r = await accAction('reject', { rejection_reason: reason });
    if (!r) return;
    showNotification(r.ok ? r.json.message : accMessage(r.json, 'Failed to reject'), r.ok ? 'success' : 'error');
}

async function resendAcc() {
    const to = document.getElementById('adResendTo')?.value.trim();
    const cc = (document.getElementById('adResendCc')?.value || '').split(/[,;\s]+/).filter(Boolean);
    const bcc = (document.getElementById('adResendBcc')?.value || '').split(/[,;\s]+/).filter(Boolean);
    const r = await accAction('resend', { to_email: to || null, cc_emails: cc, bcc_emails: bcc });
    if (!r) return;
    showNotification(r.json?.message || 'Failed to resend', r.ok ? 'success' : 'error');
}

// ── Conversation ────────────────────────────────────────────────────────

let accChatTimer = null;
let accChatSeen  = null; // "lastId:count" of what is on screen, so a poll that changed nothing does not redraw

function accMsgKey(e) {
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
        e.preventDefault();
        sendAccMessage(e);
    }
}

// The box grows with what is typed (up to its max height) and warns near the limit.
function accComposerInput() {
    const box = document.getElementById('adMsg');
    box.style.height = 'auto';
    box.style.height = Math.min(box.scrollHeight, 144) + 'px';
    const left = 2000 - box.value.length;
    const count = document.getElementById('adMsgCount');
    count.textContent = left <= 200 ? `${left} left` : '';
    count.classList.toggle('warn', left <= 50);
}

async function loadAccMessages(forceScroll) {
    const current = accCurrent;
    if (!current || current.status === 'draft') return;

    const { ok, json } = await accFetch(`/api/accommodation-requests/${current.id}/messages`);
    // The request may have changed while waiting.
    if (!ok || !accCurrent || accCurrent.id !== current.id) return;
    renderAccMessages(json.data || [], forceScroll);
}

// Event lines get an icon that says what kind of thing happened.
function accEventIcon(body) {
    const t = String(body).toLowerCase();
    if (t.includes('rejected') || t.includes('failed') || t.includes('could not')) return ['fa-circle-xmark', 'bad'];
    if (t.includes('approved') || t.includes('sent')) return ['fa-circle-check', 'ok'];
    return ['fa-circle-dot', ''];
}

function renderAccMessages(items, forceScroll) {
    const key  = `${items.length ? items[items.length - 1].id : 0}:${items.length}`;
    if (key === accChatSeen && !forceScroll) return;
    accChatSeen = key;

    const box = document.getElementById('adChat');
    const nearBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 80;

    if (!items.length) {
        box.innerHTML = `
            <div class="acc-empty">
                <div class="ico"><i class="fas fa-comments"></i></div>
                <strong style="color:var(--acc-ink);">No messages yet</strong>
                <span>Ask a question or add context for the approver. Everything that happens to this request also shows up here.</span>
            </div>`;
        return;
    }

    let html = '';
    let lastDay = null;
    let prev = null; // previous chat bubble, to group consecutive messages of one person

    items.forEach((m, idx) => {
        if (m.date && m.date !== lastDay) {
            html += `<div class="acc-day">${accEsc(accDayLabel(m.date))}</div>`;
            lastDay = m.date;
            prev = null;
        }

        if (m.kind === 'event') {
            const [icon, tone] = accEventIcon(m.body);
            const who = m.sender_name ? `<b>${accEsc(m.sender_name)}</b> ` : '';
            html += `<div class="acc-event ${tone}" title="${accEsc(m.created_at)}"><i class="fas ${icon}"></i><span>${who}${accEsc(m.body)}</span><span class="t">${accEsc(m.time || '')}</span></div>`;
            prev = null;
            return;
        }

        const mine = m.is_mine;
        const name = mine ? 'You' : (m.sender_name || 'Unknown');
        const groupedWithPrev = prev && prev.sender_id === m.sender_id;
        prev = m;

        // Time only under the last bubble of a run; the name only above the first.
        const next = items[idx + 1];
        const lastOfRun = !next || next.kind !== 'message' || next.sender_id !== m.sender_id || next.date !== m.date;

        html += `
            <div class="acc-msg ${mine ? 'mine' : 'theirs'}${groupedWithPrev ? ' same' : ''}">
                ${mine ? '' : `<span class="acc-avatar${lastOfRun ? '' : ' ghost'}" title="${accEsc(name)}">${accEsc(accInitials(name))}</span>`}
                <div class="acc-col">
                    ${!mine && !groupedWithPrev ? `<span class="acc-who">${accEsc(name)}</span>` : ''}
                    <div class="acc-bubble">${accEsc(m.body)}</div>
                    ${lastOfRun ? `<span class="acc-time">${accEsc(m.time || m.created_at)}</span>` : ''}
                </div>
            </div>`;
    });

    box.innerHTML = html;
    if (forceScroll || nearBottom) box.scrollTop = box.scrollHeight;
}

async function sendAccMessage(e) {
    e?.preventDefault?.();
    if (!accCurrent || accBusy) return;

    const input = document.getElementById('adMsg');
    const body  = input.value.trim();
    if (!body) return;

    const btn = document.getElementById('adSendBtn');
    btn.disabled = true;
    try {
        const { ok, json } = await accFetch(`/api/accommodation-requests/${accCurrent.id}/messages`, {
            method: 'POST',
            body: JSON.stringify({ body }),
        });
        if (!ok) {
            showNotification(accMessage(json, 'Failed to send the message'), 'error');
            return;
        }
        input.value = '';
        accComposerInput();
        renderAccMessages(json.data || [], true);
    } finally {
        btn.disabled = false;
        input.focus();
    }
}


// ── Inbox (left sidebar) and properties panel ───────────────────────────

let accInbox = [];

async function loadAccInbox() {
    const { ok, json } = await accFetch('/api/accommodation-requests');
    if (!ok) return;
    accInbox = json.data || [];
    renderAccInbox();
}

function renderAccInbox() {
    const box = document.getElementById('accInbox');
    if (!box) return;

    const q = (document.getElementById('accInboxSearch')?.value || '').trim().toLowerCase();
    const rows = accInbox.filter(r => !q || [r.request_number, r.description, r.request_for, r.requester_name, ...(r.employee_names || [])]
        .some(v => String(v ?? '').toLowerCase().includes(q)));

    if (!rows.length) {
        box.innerHTML = '<p class="acc-sb-empty">No requests to show.</p>';
        return;
    }

    box.innerHTML = rows.map(r => {
        const heading = `${r.request_number} - ${r.requester_name}`;
        return `
            <a href="/accommodation/${r.id}" class="acc-sb-item ${r.id === ACC_ID ? 'active' : ''}" data-id="${r.id}" title="${accEsc(heading)}" ${r.id === ACC_ID ? 'aria-current="page"' : ''}>
                <div class="acc-sb-top">
                    <span class="acc-sb-head">${accEsc(heading)}</span>
                    <span class="acc-sb-time">${accDateShort(r.created_date)}</span>
                </div>
                <div class="acc-sb-desc">${accEsc(r.description)}</div>
                <div class="acc-sb-badges">
                    ${accPill(ACC_STATUS, r.status)}
                    ${accTypeTag(r.type)}
                </div>
            </a>`;
    }).join('');
    markAccInbox();
}

// Keep the open request's card in view and highlighted.
function markAccInbox() {
    const active = document.querySelector(`#accInbox .acc-sb-item[data-id="${ACC_ID}"]`);
    if (active && !markAccInbox._scrolled) {
        markAccInbox._scrolled = true;
        active.scrollIntoView({ block: 'center' });
    }
}

function toggleAccSide() {
    const side = document.getElementById('accSide');
    const open = side.style.width !== '0px';
    side.style.width = open ? '0px' : '';
    side.style.opacity = open ? '0' : '1';
    side.style.overflow = open ? 'hidden' : '';
    document.getElementById('accToggleIcon').className = open ? 'fas fa-chevron-left' : 'fas fa-chevron-right';
}

// Edit lives in the list page's form: send the maker there with the draft open.
function editAcc() {
    if (accCurrent?.can_edit) location.href = `/accommodation?edit=${accCurrent.id}`;
}

document.addEventListener('DOMContentLoaded', () => { loadAccPage(); loadAccInbox(); });
