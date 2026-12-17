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
function accProp(label, value, sub) {
    const has = value !== null && value !== undefined && String(value).trim() !== '';
    // sub is a second line under the value (such as when it happened), so a long value never splits the sentence.
    const second = has && sub ? `<small class="acc-prop-sub">${accEsc(sub)}</small>` : '';
    return `<div><dt>${accEsc(label)}</dt><dd class="${has ? '' : 'dim'}">${has ? accEsc(value) : 'None'}${second}</dd></div>`;
}

// Recipients above the message box, like a ticket reply: the same green, blue and purple chips as the form.
// Editable (drag, add, remove) while the email can be sent again; read only otherwise.
// Read only: To always shows, CC and BCC only when someone is on them.
function renderAccRecipStrip(r) {
    const strip = document.getElementById('adRecipStrip');
    // Editable at every status once submitted: the addresses are used by Send via Email and by Resend Email.
    if (r.status !== 'draft') {
        strip.innerHTML = '<div id="adRecip" class="acc-recip compact"></div>';
        strip.hidden = false;
        accRecipInit('adRecip', { to: r.to_emails, cc: r.cc_emails, bcc: r.bcc_emails });
        return;
    }
    const rows = [['To', r.to_emails, 'to'], ['CC', r.cc_emails, 'cc'], ['BCC', r.bcc_emails, 'bcc']]
        .filter(([, list, zone]) => (list || []).length || zone === 'to');
    if (!(r.to_emails || []).length && !(r.cc_emails || []).length && !(r.bcc_emails || []).length) {
        strip.hidden = true;
        strip.innerHTML = '';
        return;
    }
    strip.innerHTML = rows.map(([label, list, zone]) => `
        <div class="acc-zone ro z-${zone}">
            <span class="acc-zone-label">${label}</span>
            <div class="acc-chips">${(list || []).length
                ? list.map(e => `<span class="acc-chip ro" title="${accEsc(e)}"><span>${accEsc(e)}</span></span>`).join('')
                : '<span class="acc-strip-none">None</span>'}</div>
        </div>`).join('')
        + `<p class="acc-strip-lock"><i class="fas fa-lock" aria-hidden="true"></i> ${accEsc(accRecipLockReason(r))}</p>`;
    strip.hidden = false;
}

// Why the addresses cannot be changed right now: only a draft is read only (it is changed with Edit).
function accRecipLockReason(r) {
    return r.can_edit ? 'Use Edit to change the addresses of a draft.' : 'Only the maker can change the addresses of a draft.';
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
    document.getElementById('adNumber').textContent = r.request_number;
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
        r.type === 'support' ? accProp('Ticket Description', r.ticket_description) : '',
        accProp('Request By', r.requester_name),
        accProp(r.status === 'cancelled' ? 'Cancelled By' : r.status === 'rejected' ? 'Rejected By' : 'Approved By', r.decided_by_name || '', r.decided_at),
        r.approval_note ? accProp('Approval Note', r.approval_note) : '',
    ].join('');
    renderAccRecipStrip(r);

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

    accShow('adRejectBox', r.status === 'rejected' || r.status === 'cancelled');
    document.getElementById('adRejectReason').textContent = r.rejection_reason || '';
    document.getElementById('adRejectTitle').textContent = r.status === 'cancelled' ? 'Cancellation reason' : 'Rejection reason';

    renderAccEmail(r);

    // Show only the buttons this person may use.
    accShowButtons(r);
    accWatchSending(r);

    accToggle('adDeleteBtn', r.can_delete);
    accToggle('adEditBtn', r.can_edit);
    accToggle('adSubmitDraftBtn', r.can_submit);
    accToggle('adResendBtn', r.can_resend);

    const any = r.can_delete || r.can_edit || r.can_submit || r.can_cancel || r.can_resend || r.can_decide;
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

// Email result for a request that has been submitted, with the fix-and-resend fields when needed.
function renderAccEmail(r) {
    const box = document.getElementById('adEmailBox');
    if (r.status === 'draft') {
        accShow('adEmailBox', false);
        return;
    }
    const to = (r.to_emails || []).join(', ');
    let state;
    if (r.email_status === 'failed') {
        state = ['alert-bad', 'fa-triangle-exclamation', 'The email could not be sent.' + (r.email_error ? ' Reason: ' + r.email_error : '')];
    } else if (r.email_status === 'pending') {
        state = ['', 'fa-hourglass-half', 'The email is being sent.'];
    } else if (r.status === 'submitted' && r.link_expired) {
        state = ['alert-bad', 'fa-clock', `The link in the email expired${r.link_expires_at ? ' on ' + r.link_expires_at : ''}. Nobody replied. Send the email again to get a new link.`];
    } else if (r.status === 'submitted') {
        state = ['', 'fa-envelope', `Email sent${r.email_sent_at ? ' on ' + r.email_sent_at : ''} to ${to}. Waiting for a reply${r.link_expires_at ? '. The link works until ' + r.link_expires_at : ''}.`];
    } else {
        state = ['alert-ok', 'fa-circle-check', `Email sent${r.email_sent_at ? ' on ' + r.email_sent_at : ''} to ${to}.`];
    }
    const [cls, icon, message] = state;
    box.className = `acc-card ${cls}`;
    // After a decision only the decision email can be sent again: say so, the button reads the same.
    const hint = r.can_resend && r.status !== 'submitted' ? '<p>Resend Email sends the decision email again.</p>' : '';
    box.innerHTML = `<h4>Email</h4>
        <p><i class="fas ${icon}" style="margin-right:.4rem;"></i>${accEsc(message)}</p>${hint}`;
    accShow('adEmailBox', true);
}

// Approve, Reject and Cancel Request ask in one dialog: a note when approving (optional), a reason otherwise.
const ACC_DECISIONS = {
    approve: {
        title: 'Approve Request', button: 'Confirm Approve', close: 'Cancel', tone: 'approve', icon: 'fa-check',
        label: 'Approval note <span class="opt">(optional)</span>', placeholder: 'For example: book the morning flight',
        hint: 'The requester and the people on the rows get an email.',
        path: 'decide', body: text => ({ decision: 'approve', note: text }), required: '', failed: 'Failed to approve',
    },
    reject: {
        title: 'Reject Request', button: 'Confirm Reject', close: 'Cancel', tone: 'solid-danger', icon: 'fa-xmark',
        label: 'Reason for rejecting <span class="req">*</span>', placeholder: 'Tell the requester what to change',
        hint: 'The reason is emailed to the requester and the people on the rows.',
        path: 'decide', body: text => ({ decision: 'reject', rejection_reason: text }),
        required: 'Write the reason for rejecting.', failed: 'Failed to reject',
    },
    cancel: {
        title: 'Cancel Request', button: 'Confirm Cancel', close: 'Keep Request', tone: 'solid-danger', icon: 'fa-ban',
        label: 'Reason for cancelling <span class="req">*</span>', placeholder: 'For example: trip postponed',
        hint: 'The reason is emailed, and the Approve and Reject links stop working.',
        path: 'cancel', body: text => ({ rejection_reason: text }),
        required: 'Write the reason for cancelling.', failed: 'Failed to cancel',
    },
};
let accDecision = null; // the ACC_DECISIONS entry the dialog is showing

function openAccDecide(kind) {
    if (!accCurrent) return;
    accDecision = ACC_DECISIONS[kind];
    document.getElementById('adDecideTitle').textContent = accDecision.title;
    document.getElementById('adDecideHint').textContent = `${accCurrent.request_number}: ${accDecision.hint}`;
    const ico = document.getElementById('adDecideIco');
    ico.className = `acc-decide-ico ${kind}`;
    ico.innerHTML = `<i class="fas ${accDecision.icon}"></i>`;
    document.getElementById('adReasonLabel').innerHTML = accDecision.label;
    const box = document.getElementById('adReason');
    box.value = '';
    box.placeholder = accDecision.placeholder;
    accReasonInput();
    document.getElementById('adKeepBtn').textContent = accDecision.close;
    const btn = document.getElementById('adDecideBtn');
    btn.textContent = accDecision.button;
    btn.className = `acc-btn ${accDecision.tone}`;
    document.getElementById('adDecideModal').classList.add('open');
    document.body.style.overflow = 'hidden';
    box.focus();
}

function startCancelAcc() { openAccDecide('cancel'); }
function startRejectAcc() { openAccDecide('reject'); }
function startApproveAcc() { openAccDecide('approve'); }

function closeAccDecide() {
    document.getElementById('adDecideModal').classList.remove('open');
    document.body.style.overflow = '';
    accDecision = null;
}

// Counter under the text box; a typed reason clears the "write the reason" message.
function accReasonInput() {
    const length = document.getElementById('adReason').value.length;
    document.getElementById('adReasonCount').textContent = length ? `${length} / 1000` : '';
    accReasonError('');
}

function accReasonError(message) {
    const err = document.getElementById('adReasonError');
    err.textContent = message;
    err.hidden = !message;
}

async function confirmAccDecide() {
    const d = accDecision;
    if (!d) return;
    const box = document.getElementById('adReason');
    const text = box.value.trim();
    if (d.required && !text) {
        accReasonError(d.required);
        box.focus();
        return;
    }
    const btn = document.getElementById('adDecideBtn');
    btn.textContent = 'Saving...';
    const r = await accAction(d.path, d.body(text));
    btn.textContent = d.button;
    if (!r) return;
    if (!r.ok) {
        // The dialog stays open with what was typed; the reason it was refused shows in it.
        accReasonError(accMessage(r.json, d.failed));
        return;
    }
    closeAccDecide();
    showNotification(r.json.message, 'success');
}

// Which of the buttons under Actions this person may use.
function accShowButtons(r = accCurrent) {
    accToggle('adApproveBtn', !!r?.can_decide);
    accToggle('adRejectBtn', !!r?.can_decide);
    accToggle('adCancelBtn', !!r?.can_cancel);
    accToggle('adResendBtn', !!r?.can_resend);
    accToggle('adEditBtn', !!r?.can_edit);
    accToggle('adCopyBtn', !!r?.can_copy);
    accToggle('adSubmitDraftBtn', !!r?.can_submit);
    accToggle('adDeleteBtn', !!r?.can_delete);
}

const ACC_FOOTER_BUTTONS = ['adDeleteBtn', 'adEditBtn', 'adCopyBtn', 'adSubmitDraftBtn', 'adCancelBtn', 'adResendBtn', 'adApproveBtn', 'adRejectBtn', 'adDecideBtn'];

// While an email is going out (it is sent after the page has its answer), look again until the result is there.
let accPendingTimer = null;
function accWatchSending(r, tries = 0) {
    clearTimeout(accPendingTimer);
    if (!r || r.status === 'draft' || r.email_status !== 'pending' || tries > 60) return;
    accPendingTimer = setTimeout(async () => {
        const { ok, json } = await accFetch(`/api/accommodation-requests/${ACC_ID}`);
        if (!ok || json.data.email_status === 'pending') {
            accWatchSending(r, tries + 1);
            return;
        }
        const typed = document.getElementById('adRecip') ? accRecipGet('adRecip') : null;
        renderAccDetail(json.data);
        if (typed) accRecipInit('adRecip', typed); // keep addresses being typed
        loadAccMessages(false);
        loadAccInbox();
        if (json.data.email_status === 'failed') showNotification('The email could not be sent. See the Email box for the reason.', 'error');
    }, tries < 5 ? 2000 : 10000);
}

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
    // Submitted but the email failed still answers success; the message says which.
    showNotification(r.ok ? r.json.message : accMessage(r.json, 'Failed to submit'),
        !r.ok ? 'error' : (r.json.data?.email_status === 'failed' ? 'warning' : 'success'));
}

async function deleteAcc() {
    if (!accCurrent || !(await showConfirm(`Delete draft ${accCurrent.request_number}? This cannot be undone.`,
        'Delete Draft', 'danger', { okText: 'Delete Draft', cancelText: 'Keep Draft' }))) return;
    const r = await accAction('delete');
    if (!r) return;
    if (!r.ok) {
        showNotification(accMessage(r.json, 'Failed to delete'), 'error');
        return;
    }
    showNotification(r.json.message, 'success');
    setTimeout(() => { location.href = '/accommodation'; }, 600);
}

async function resendAcc() {
    const recipients = accRecipGet('adRecip');
    if (recipients.invalid.length) {
        showNotification('Invalid email address: ' + recipients.invalid.join(', '), 'error');
        return;
    }
    if (!recipients.to.length) {
        showNotification('Add at least one address in To.', 'error');
        return;
    }
    // A link that still works will stop working: make sure that is intended.
    if (accCurrent && accCurrent.email_status === 'sent' && !accCurrent.link_expired
        && !(await showConfirm('The email was already sent and its link still works. Sending again makes the old link stop working.',
            'Send Again', 'primary', { okText: 'Send Again', cancelText: 'Cancel' }))) {
        return;
    }
    const r = await accAction('resend', { to_emails: recipients.to, cc_emails: recipients.cc, bcc_emails: recipients.bcc });
    if (!r) return;
    showNotification(r.json?.message || 'Failed to resend', r.ok ? 'success' : 'error');
}

// ── Conversation ────────────────────────────────────────────────────────

let accChatTimer = null;
let accChatSeen  = null; // "lastId:count" of what is on screen, so a poll that changed nothing does not redraw

let accMessages = [];   // what the chat shows now
let accReply    = null; // the message the next one replies to
let accEditId   = null; // the note open in the edit window
let accEditQuill = null;

// The plain box (only used when the editor could not load): Enter adds an internal note, never an email by accident.
function accMsgKey(e) {
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
        e.preventDefault();
        sendAccMessage('note');
    }
}

// Rich text editor (Quill, like the support ticket reply). If Quill did not load, the plain box is used.
let accEditor = null;
const ACC_TOOLBAR = [['bold', 'italic', 'underline', 'strike'], [{ list: 'ordered' }, { list: 'bullet' }], ['blockquote', 'link'], ['clean']];

function initAccEditor() {
    const box = document.getElementById('adEditorBox');
    const plain = document.getElementById('adMsg');
    if (!box || !window.Quill) {
        if (plain) plain.style.display = 'block';
        return;
    }
    box.style.display = 'block';
    accEditor = new Quill('#adEditor', {
        theme: 'snow',
        placeholder: 'Write a message',
        modules: {
            toolbar: ACC_TOOLBAR,
        },
    });
    // Pictures are not part of a chat message: drop them when pasted.
    accEditor.clipboard.addMatcher('IMG', () => new (Quill.import('delta'))());
    accEditor.on('text-change', accComposerInput);
    initAccEditorResize();
}

// The bar on top of the editor sets how tall the message box is (drag, or Up and Down keys). The height is
// remembered in this browser; double-click puts it back to the default.
function initAccEditorResize() {
    const handle = document.getElementById('adResize');
    const area = document.querySelector('#adEditor .ql-editor');
    if (!handle || !area) return;
    const KEY = 'accEditorHeight', MIN = 54, MAX = 420;
    const apply = h => {
        h = Math.max(MIN, Math.min(MAX, Math.round(h)));
        area.style.height = h + 'px';
        area.style.maxHeight = h + 'px';
        return h;
    };
    const save = h => { try { localStorage.setItem(KEY, h); } catch (e) { /* storage blocked */ } };
    let saved = NaN;
    try { saved = parseInt(localStorage.getItem(KEY) || '', 10); } catch (e) { /* storage blocked */ }
    if (saved) apply(saved);

    let startY = 0, startH = 0;
    handle.addEventListener('pointerdown', e => {
        startY = e.clientY;
        startH = area.getBoundingClientRect().height;
        handle.setPointerCapture(e.pointerId);
        handle.classList.add('is-resizing');
        e.preventDefault();
    });
    handle.addEventListener('pointermove', e => {
        if (!handle.hasPointerCapture(e.pointerId)) return;
        // The bar is above the box: dragging up makes it taller.
        save(apply(startH + (startY - e.clientY)));
    });
    const end = e => {
        handle.classList.remove('is-resizing');
        if (handle.hasPointerCapture(e.pointerId)) handle.releasePointerCapture(e.pointerId);
    };
    handle.addEventListener('pointerup', end);
    handle.addEventListener('pointercancel', end);
    handle.addEventListener('dblclick', () => {
        area.style.height = '';
        area.style.maxHeight = '';
        try { localStorage.removeItem(KEY); } catch (e) { /* storage blocked */ }
    });
    handle.addEventListener('keydown', e => {
        if (e.key !== 'ArrowUp' && e.key !== 'ArrowDown') return;
        e.preventDefault();
        save(apply(area.getBoundingClientRect().height + (e.key === 'ArrowUp' ? 24 : -24)));
    });
}

function accEditorEmpty() {
    return !accEditor.getText().trim();
}

// The box warns near the 2000 character limit (the server counts the text without formatting).
function accComposerInput() {
    let used;
    if (accEditor) {
        used = Math.max(0, accEditor.getLength() - 1);
    } else {
        used = document.getElementById('adMsg').value.length;
    }
    const left = 2000 - used;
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
    if (t.includes('rejected') || t.includes('cancelled') || t.includes('failed') || t.includes('could not')) return ['fa-circle-xmark', 'bad'];
    if (t.includes('approved') || t.includes('email sent')) return ['fa-circle-check', 'ok'];
    return ['fa-circle-dot', ''];
}

const accIsChat = kind => kind === 'message' || kind === 'note';

// "To a, b. CC c" under an emailed message.
function accSentLine(r) {
    if (!r) return '';
    const parts = [['To', r.to], ['CC', r.cc], ['BCC', r.bcc]].filter(([, list]) => (list || []).length).map(([label, list]) => `${label}: ${list.join(', ')}`);
    return parts.length ? parts.join('  ') : '';
}

function accActionButtons(m) {
    const btn = (act, icon, label, extra = '') =>
        `<button type="button" class="acc-act ${extra}" data-act="${act}" data-id="${m.id}" title="${label}" aria-label="${label}"><i class="fas ${icon}"></i><span>${act === 'reply' ? 'Reply' : ''}</span></button>`;
    return btn('reply', 'fa-reply', 'Reply to this message')
        + (m.can_edit ? btn('edit', 'fa-pen', 'Edit note') : '')
        + (m.can_delete ? btn('delete', 'fa-trash-can', 'Delete note', 'del') : '');
}

/** The email as it was sent: a chat bubble from whoever sent it, with To/CC/BCC underneath (decision links are left out on purpose). */
function accEmailBubble(m) {
    const e = m.email;
    const mine = !!e.is_mine;
    const name = mine ? 'You' : (e.sender_name || m.sender_name || 'EcoSystem');
    const sent = accSentLine(e);
    return `
        <div class="acc-msg ${mine ? 'mine' : 'theirs'} is-mail" data-msg-id="${m.id}">
            ${mine ? '' : `<span class="acc-avatar" title="${accEsc(name)}">${accEsc(accInitials(name))}</span>`}
            <div class="acc-col">
                <div class="acc-headline">
                    ${mine ? '' : `<span class="acc-who">${accEsc(name)}</span>`}
                    <span class="acc-badge mail" title="${accEsc(e.subject)}"><i class="fas fa-envelope"></i> Emailed</span>
                </div>
                <div class="acc-bubble mail">${e.html}</div>
                ${sent ? `<span class="acc-sent" title="${accEsc(sent)}">${accEsc(sent)}</span>` : ''}
                <span class="acc-time">${accEsc(m.time || m.created_at)}</span>
            </div>
        </div>`;
}

function renderAccMessages(items, forceScroll) {
    // Redraw when something was added, edited or deleted, or a note left its 10 minute window.
    const key = items.map(m => [m.id, m.edited ? 1 : 0, m.is_deleted ? 1 : 0, m.can_edit ? 1 : 0, m.can_delete ? 1 : 0].join(':')).join('|');
    if (key === accChatSeen && !forceScroll) return;
    accChatSeen = key;
    accMessages = items;

    const box = document.getElementById('adChat');
    const nearBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 80;

    if (!items.length) {
        box.innerHTML = `
            <div class="acc-empty">
                <div class="ico"><i class="fas fa-comments"></i></div>
                <strong style="color:var(--acc-ink);">No messages yet</strong>
                <span>Send an email to the addresses above, or leave an internal note for your team. Everything that happens to this request also shows up here.</span>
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
            if (m.email) html += accEmailBubble(m);
            prev = null;
            return;
        }

        const mine = m.is_mine;
        const name = mine ? 'You' : (m.sender_name || 'Unknown');

        if (m.is_deleted) {
            html += `<div class="acc-event deleted" data-msg-id="${m.id}" title="${accEsc(m.created_at)}"><i class="fas fa-ban"></i><span>${accEsc(name === 'You' ? 'Your' : name + "'s")} note was deleted</span><span class="t">${accEsc(m.time || '')}</span></div>`;
            prev = null;
            return;
        }

        const note = m.kind === 'note';
        const groupedWithPrev = prev && prev.sender_id === m.sender_id && accIsChat(prev.kind);
        prev = m;

        // Time only under the last bubble of a run; the name only above the first.
        const next = items[idx + 1];
        const lastOfRun = !next || !accIsChat(next.kind) || next.is_deleted || next.sender_id !== m.sender_id || next.date !== m.date;

        const sent = accSentLine(m.recipients);
        const badge = note
            ? '<span class="acc-badge note">Internal Note</span>'
            : (sent ? `<span class="acc-badge mail" title="${accEsc(sent)}"><i class="fas fa-envelope"></i> Emailed</span>` : '');
        const showName = !mine && !groupedWithPrev;
        const quote = m.reply_to
            ? `<div class="acc-quote" data-act="quote" data-id="${m.reply_to.id}" role="button" tabindex="0" title="Go to the message"><b>${accEsc(m.reply_to.sender_name || '')}</b><span>${accEsc(m.reply_to.text || '')}</span></div>`
            : '';
        const bubbleClass = `acc-bubble${m.body_html ? ' rich' : ''}${note ? ' note' : ''}`;

        html += `
            <div class="acc-msg ${mine ? 'mine' : 'theirs'}${groupedWithPrev ? ' same' : ''}${note ? ' is-note' : ''}" data-msg-id="${m.id}">
                ${mine ? '' : `<span class="acc-avatar${lastOfRun ? '' : ' ghost'}" title="${accEsc(name)}">${accEsc(accInitials(name))}</span>`}
                <div class="acc-col">
                    <div class="acc-headline">
                        ${showName ? `<span class="acc-who">${accEsc(name)}</span>` : ''}${badge}
                        ${m.edited ? '<span class="acc-edited">(edited)</span>' : ''}
                        <span class="acc-acts">${accActionButtons(m)}</span>
                    </div>
                    <div class="${bubbleClass}">${quote}${m.body_html ? m.body_html : accEsc(m.body)}</div>
                    ${sent ? `<span class="acc-sent" title="${accEsc(sent)}">${accEsc(sent)}</span>` : ''}
                    ${lastOfRun ? `<span class="acc-time">${accEsc(m.time || m.created_at)}</span>` : ''}
                </div>
            </div>`;
    });

    box.innerHTML = html;
    // Formatted messages were cleaned by the server. Links open in a new tab and never hand over this page.
    box.querySelectorAll('.acc-bubble.rich a').forEach(a => { a.target = '_blank'; a.rel = 'noopener noreferrer'; });
    if (forceScroll || nearBottom) box.scrollTop = box.scrollHeight;
}

// One listener for every button inside the chat (reply, edit, delete, jump to a quoted message).
function initAccChat() {
    const box = document.getElementById('adChat');
    const act = e => {
        const el = e.target.closest('[data-act]');
        if (!el) return;
        const id = Number(el.dataset.id);
        if (el.dataset.act === 'reply') setAccReply(id);
        else if (el.dataset.act === 'edit') openAccEdit(id);
        else if (el.dataset.act === 'delete') deleteAccNote(id);
        else if (el.dataset.act === 'quote') scrollToAccMessage(id);
    };
    box.addEventListener('click', act);
    box.addEventListener('keydown', e => { if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('.acc-quote')) { e.preventDefault(); act(e); } });
    document.addEventListener('keydown', e => {
        if (e.key !== 'Escape') return;
        if (document.getElementById('adEditModal').classList.contains('open')) closeAccEdit();
        if (document.getElementById('adDecideModal').classList.contains('open')) closeAccDecide();
    });
    document.getElementById('adReason').addEventListener('input', accReasonInput);
}

function scrollToAccMessage(id) {
    const el = document.querySelector(`#adChat [data-msg-id="${id}"]`);
    if (!el) {
        showNotification('That message is no longer shown.', 'error');
        return;
    }
    el.scrollIntoView({ block: 'center', behavior: 'smooth' });
    el.classList.remove('flash');
    void el.offsetWidth; // restart the animation
    el.classList.add('flash');
}

// ── Reply ───────────────────────────────────────────────────────────────

function setAccReply(id) {
    const m = accMessages.find(x => x.id === id);
    if (!m || m.is_deleted) return;
    const text = (m.body || '').replace(/\s+/g, ' ').slice(0, 90);
    accReply = { id: m.id };
    const bar = document.getElementById('adReplyBar');
    bar.innerHTML = `<i class="fas fa-reply" aria-hidden="true"></i><span class="txt">Replying to <b>${accEsc(m.is_mine ? 'your own message' : (m.sender_name || 'Unknown'))}</b>: ${accEsc(text)}</span>
        <button type="button" onclick="clearAccReply()" aria-label="Cancel reply" title="Cancel reply">&#10005;</button>`;
    bar.hidden = false;
    if (accEditor) accEditor.focus(); else document.getElementById('adMsg').focus();
}

function clearAccReply() {
    accReply = null;
    const bar = document.getElementById('adReplyBar');
    bar.hidden = true;
    bar.innerHTML = '';
}

// ── Send ────────────────────────────────────────────────────────────────

let accSending = false;

// type: note = internal note (stays in the app), email = Send via Email (also mails To, CC and BCC above).
async function sendAccMessage(type = 'note') {
    if (!accCurrent || accBusy || accSending) return;

    const input = document.getElementById('adMsg');
    if (accEditor ? accEditorEmpty() : !input.value.trim()) {
        showNotification('Write a message first.', 'error');
        return;
    }
    const payload = accEditor ? { body_html: accEditor.root.innerHTML } : { body: input.value.trim() };
    payload.type = type === 'email' ? 'email' : 'note';
    if (accReply) payload.reply_to_id = accReply.id;

    if (payload.type === 'email') {
        const r = accRecipGet('adRecip');
        if (r.invalid.length) {
            showNotification('Invalid email address: ' + r.invalid.join(', '), 'error');
            return;
        }
        if (!r.to.length) {
            showNotification('Add at least one address in To.', 'error');
            return;
        }
        Object.assign(payload, { to_emails: r.to, cc_emails: r.cc, bcc_emails: r.bcc });
    }

    const mail = document.getElementById('adSendBtn');
    const note = document.getElementById('adNoteBtn');
    const mailLabel = mail.textContent;
    accSending = true;
    mail.disabled = note.disabled = true;
    if (payload.type === 'email') mail.textContent = 'Sending...';
    try {
        const { ok, json } = await accFetch(`/api/accommodation-requests/${accCurrent.id}/messages`, {
            method: 'POST',
            body: JSON.stringify(payload),
        });
        if (!ok) {
            showNotification(accMessage(json, 'Failed to send the message'), 'error');
            return;
        }
        if (accEditor) accEditor.setText(''); else input.value = '';
        clearAccReply();
        accComposerInput();
        renderAccMessages(json.data || [], true);
        showNotification(json.message || 'Done.', 'success');
    } finally {
        accSending = false;
        mail.disabled = note.disabled = false;
        mail.textContent = mailLabel;
        if (accEditor) accEditor.focus(); else input.focus();
    }
}

// ── Edit and delete a note ──────────────────────────────────────────────

function accTextToHtml(text) {
    return String(text || '').split('\n').map(l => `<p>${l ? accEsc(l) : '<br>'}</p>`).join('');
}

function openAccEdit(id) {
    const m = accMessages.find(x => x.id === id);
    if (!m || !m.can_edit) return;
    accEditId = id;
    const plain = document.getElementById('adEditPlain');
    if (window.Quill) {
        if (!accEditQuill) {
            accEditQuill = new Quill('#adEditEditor', { theme: 'snow', placeholder: 'Write the note', modules: { toolbar: ACC_TOOLBAR } });
            accEditQuill.clipboard.addMatcher('IMG', () => new (Quill.import('delta'))());
        }
        document.getElementById('adEditBox').style.display = 'block';
        plain.style.display = 'none';
        accEditQuill.setContents([]);
        accEditQuill.clipboard.dangerouslyPasteHTML(m.body_html || accTextToHtml(m.body));
    } else {
        document.getElementById('adEditBox').style.display = 'none';
        plain.style.display = 'block';
        plain.value = m.body || '';
    }
    document.getElementById('adEditModal').classList.add('open');
    document.body.style.overflow = 'hidden';
    setTimeout(() => { if (accEditQuill && window.Quill) accEditQuill.focus(); else plain.focus(); }, 30);
}

function closeAccEdit() {
    document.getElementById('adEditModal').classList.remove('open');
    document.body.style.overflow = '';
    accEditId = null;
}

async function saveAccEdit() {
    if (!accEditId || !accCurrent) return;
    const quill = window.Quill && accEditQuill;
    const plain = document.getElementById('adEditPlain');
    if (quill ? !accEditQuill.getText().trim() : !plain.value.trim()) {
        showNotification('Write a message first.', 'error');
        return;
    }
    const btn = document.getElementById('adEditSaveBtn');
    btn.disabled = true;
    try {
        const { ok, json } = await accFetch(`/api/accommodation-requests/${accCurrent.id}/messages/${accEditId}/edit`, {
            method: 'POST',
            body: JSON.stringify(quill ? { body_html: accEditQuill.root.innerHTML } : { body: plain.value.trim() }),
        });
        if (!ok) {
            showNotification(accMessage(json, 'Failed to save the note'), 'error');
            // The window may have closed meanwhile: show what the server says now.
            loadAccMessages(false);
            return;
        }
        closeAccEdit();
        renderAccMessages(json.data || [], false);
        showNotification(json.message || 'Note updated.', 'success');
    } finally {
        btn.disabled = false;
    }
}

async function deleteAccNote(id) {
    const m = accMessages.find(x => x.id === id);
    if (!m || !m.can_delete || !accCurrent) return;
    if (!(await showConfirm('Delete this note? This cannot be undone.', 'Delete Note', 'danger', { okText: 'Delete Note', cancelText: 'Cancel' }))) return;
    const { ok, json } = await accFetch(`/api/accommodation-requests/${accCurrent.id}/messages/${id}/delete`, { method: 'POST' });
    if (!ok) {
        showNotification(accMessage(json, 'Failed to delete the note'), 'error');
        loadAccMessages(false);
        return;
    }
    if (accReply && accReply.id === id) clearAccReply();
    renderAccMessages(json.data || [], false);
    showNotification(json.message || 'Note deleted.', 'success');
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
    const rows = accInbox.filter(r => !q || [r.request_number, r.description, r.request_for, r.ticket_description, r.requester_name, ...(r.employee_names || [])]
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

function copyAcc() {
    if (accCurrent?.can_copy) location.href = `/accommodation?copy=${accCurrent.id}`;
}

document.addEventListener('DOMContentLoaded', () => { initAccEditor(); initAccChat(); loadAccPage(); loadAccInbox(); });
