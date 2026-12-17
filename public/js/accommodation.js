/* Accommodation list: table of requests and the Create / Edit form (draft or submit).
 * Opening a row goes to its own page (accommodation-show.js). Every rule is enforced again on
 * the server; the checks here only save the user a round trip. Styles: /css/accommodation.css */

let accRows = [];
let accStatusFilter = '';
let accOptions = null;      // { employees, projects, limits }
let accEditing = null;      // draft being edited in the form, or null when creating
let accFromPage = false;    // the edit form was opened from a request page (?edit=ID)
let accBusy = false;
let accTicketTimer = null;
const ACC_TICKET_HELP = 'Pick from the list or type a number, subject or word. Consultants see their own tickets, administrators see all.';

// Setting a select's value from code does not redraw the custom drop-down label: send 'change' too.
function accSetSelect(id, value) {
    const el = document.getElementById(id);
    if (!el) return;
    el.value = value;
    el.dispatchEvent(new Event('change', { bubbles: true }));
}

const accShowEl = (id, on) => { const el = document.getElementById(id); if (el) el.style.display = on ? '' : 'none'; };

// ── List ────────────────────────────────────────────────────────────────

async function loadAcc() {
    const { ok, json } = await accFetch('/api/accommodation-requests');
    if (!ok) {
        document.getElementById('accBody').innerHTML = `
            <tr><td colspan="9"><div class="acc-empty-block">
                <div class="ico"><i class="fas fa-triangle-exclamation"></i></div>
                <strong>The list could not be loaded</strong>
                <span>${accEsc(accMessage(json, 'Check your connection and try again.'))}</span>
                <button type="button" class="acc-btn ghost small" onclick="loadAcc()">Try again</button>
            </div></td></tr>`;
        return;
    }
    accRows = json.data || [];
    renderAcc();

    const params = new URLSearchParams(location.search);

    // Old notification links: ?request=ID now lives on its own page.
    if (params.get('request') && /^\d+$/.test(params.get('request'))) {
        location.replace(`/accommodation/${params.get('request')}`);
        return;
    }

    // "Edit" on the request page sends the maker here: ?edit=ID opens the form for that draft.
    const edit = params.get('edit');
    if (edit && !loadAcc._edited) {
        loadAcc._edited = true;
        const hit = accRows.find(r => String(r.id) === String(edit));
        if (hit) editAcc(hit.id);
    }

    // "Copy as New Request" on a rejected or cancelled request: ?copy=ID opens a new form filled from it.
    const copy = params.get('copy');
    if (copy && !loadAcc._copied && window.accCanCreate) {
        loadAcc._copied = true;
        history.replaceState(null, '', location.pathname); // a refresh must not open the form again
        const hit = accRows.find(r => String(r.id) === String(copy));
        if (hit) copyAcc(hit.id);
    }

    // The Accommodation card on a ticket page: ?ticket=ID opens a new request with that ticket already picked.
    const ticket = params.get('ticket');
    if (ticket && /^\d+$/.test(ticket) && !loadAcc._ticket && window.accCanCreate) {
        loadAcc._ticket = true;
        history.replaceState(null, '', location.pathname); // a refresh must not open the form again
        startAccForTicket(ticket);
    }
}

async function startAccForTicket(ticketId) {
    await openAccModal();
    if (!document.getElementById('accModal')?.classList.contains('open')) return;

    accSetSelect('accType', 'support');
    onAccTypeChange();

    const { ok, json } = await accFetch('/api/accommodation-requests/tickets?id=' + encodeURIComponent(ticketId));
    const found = ok ? (json.data || [])[0] : null;
    if (!found) {
        showNotification('That ticket is not on your list of open tickets, so pick another one.', 'error');
        return;
    }
    accTicketItems = [found];
    pickAccTicket(0);
}

function setAccStatus(status) {
    accStatusFilter = status;
    renderAcc();
}

function accMatches(r, q) {
    if (!q) return true;
    return [r.request_number, r.description, r.request_for, r.ticket_description, r.requester_name, ...(r.employee_names || [])]
        .some(v => String(v ?? '').toLowerCase().includes(q));
}

// Second line under the description: who travels, and which kinds (plane, train, hotel) are in it.
function accSummaryCell(r) {
    const names = r.employee_names || [];
    const who = names.length > 2 ? `${names.slice(0, 2).join(', ')} +${names.length - 2}` : names.join(', ');
    const kinds = ['plane', 'train', 'hotel'].filter(k => (r.items || []).some(i => i.accommodation_type === k));
    return `
        <div class="acc-cell-sub">
            <span class="kinds">${kinds.map(accKindIcon).join('')}</span>
            <span class="names" title="${accEsc(names.join(', '))}">${accEsc(who)}</span>
        </div>`;
}

function renderAcc() {
    const body = document.getElementById('accBody');
    if (!body) return;

    const q = (document.getElementById('accSearch')?.value || '').trim().toLowerCase();

    // Tab counts follow the search, so the numbers always match what the table would show.
    const searched = accFilterColumns(accRows.filter(r => accMatches(r, q)));
    document.querySelectorAll('#accTabs .acc-tab').forEach(tab => {
        const s = tab.dataset.status;
        tab.classList.toggle('on', s === accStatusFilter);
        tab.setAttribute('aria-selected', s === accStatusFilter ? 'true' : 'false');
        tab.querySelector('.n').textContent = s ? searched.filter(r => r.status === s).length : searched.length;
    });

    const rows = accSortRows(searched.filter(r => !accStatusFilter || r.status === accStatusFilter));
    accRefreshHeaders();

    if (!rows.length) {
        const filtered = q || accStatusFilter || accColFilterCount();
        body.innerHTML = `
            <tr><td colspan="9"><div class="acc-empty-block">
                <div class="ico"><i class="fas ${filtered ? 'fa-magnifying-glass' : 'fa-hotel'}"></i></div>
                <strong>${filtered ? 'Nothing matches' : 'No requests yet'}</strong>
                <span>${filtered ? 'Try another word, clear the column filters or switch to All.' : 'A request lists the flights, trains and hotel stays for your employees, then is emailed for a reply.'}</span>
                ${!filtered && window.accCanCreate ? '<button type="button" class="acc-btn primary small" onclick="openAccModal()">Create the first one</button>' : ''}
            </div></td></tr>`;
        return;
    }

    body.innerHTML = rows.map(r => `
        <tr onclick="location.href='/accommodation/${r.id}'" tabindex="0" onkeydown="if(event.key==='Enter')location.href='/accommodation/${r.id}'">
            <td class="nowrap">${accTypeTag(r.type)}</td>
            <td><div class="acc-cell-main" title="${accEsc(r.request_for)}">${accEsc(r.request_for)}</div>${r.ticket_description ? `<div class="acc-cell-note" title="${accEsc(r.ticket_description)}">${accEsc(r.ticket_description)}</div>` : ''}</td>
            <td><div class="acc-cell-main desc" style="font-weight:500;" title="${accEsc(r.description)}">${accEsc(r.description)}</div>${accSummaryCell(r)}</td>
            <td class="num">${accEsc(r.request_number)}</td>
            <td class="date">${accDate(r.created_date)}</td>
            <td class="person" title="${accEsc(r.requester_name)}">${accEsc(r.requester_name)}</td>
            <td class="person" title="${accEsc(r.approved_by_name || '')}">${r.approved_by_name ? accEsc(r.approved_by_name) : '<span class="acc-dash">-</span>'}</td>
            <td class="nowrap">${accPill(ACC_STATUS, r.status)}</td>
            <td class="nowrap">${r.status !== 'draft' ? accPill(ACC_EMAIL, r.email_status) : '<span class="acc-dash">-</span>'}</td>
        </tr>`).join('');
}

// ── Create / Edit form ──────────────────────────────────────────────────

async function ensureAccOptions() {
    if (accOptions) return true;
    const { ok, json } = await accFetch('/api/accommodation-requests/options');
    if (!ok) {
        showNotification(accMessage(json, 'Failed to load the form'), 'error');
        return false;
    }
    accOptions = json.data;
    fillAccSelect('accProject', accOptions.projects, 'Select a project');

    const l = accOptions.limits;
    document.getElementById('accCcHint').textContent = `Press Enter after each address. Drag an address to another row to move it between To, CC and BCC (up to ${l.max_to} To, ${l.max_cc} CC, ${l.max_bcc} BCC). To takes only people who can approve; anyone else goes in CC or BCC.`;
    document.getElementById('accItemsHint').textContent = `Up to ${l.max_items} rows`;
    document.getElementById('accFilesHint').textContent =
        `Up to ${l.max_files} files, ${l.max_file_mb} MB each and ${l.max_total_mb} MB in total (${l.extensions.join(', ')}).`;
    return true;
}

function fillAccSelect(id, items, placeholder) {
    document.getElementById(id).innerHTML =
        `<option value="">${accEsc(placeholder)}</option>` +
        items.map(i => `<option value="${i.id}">${accEsc(i.name)}</option>`).join('');
}

function accResetErrors() {
    const err = document.getElementById('accFormError');
    err.classList.remove('on');
    err.textContent = '';
    accShowEl('accFilesError', false);
    document.querySelectorAll('#accItems tr.bad').forEach(tr => tr.classList.remove('bad'));
}

function openAccForm() {
    document.getElementById('accModal').classList.add('open');
    document.body.style.overflow = 'hidden';
    // Start where the maker starts: the first empty field.
    setTimeout(() => document.getElementById('accType')?.focus(), 30);
}

async function openAccModal() {
    if (!(await ensureAccOptions())) return;

    accEditing = null;
    accFromPage = false;
    document.getElementById('accModalTitle').textContent = 'Create Accommodation';
    document.getElementById('accForm').reset();
    resetAccTicket();
    document.getElementById('accExistingBox').style.display = 'none';
    accResetErrors();
    accRecipInit('accRecip', {}, accOptions.limits);
    onAccTypeChange();
    fillAccHeader(null);
    document.getElementById('accItems').innerHTML = '';
    accAutoCc = new Set();
    addAccRow();

    openAccForm();
}

// The four system fields at the top: what the system fills in.
function fillAccHeader(r) {
    const number = document.getElementById('accRoNumber');
    number.textContent = r ? String(r.request_number) : 'Given when saved';
    number.classList.toggle('dim', !r);
    document.getElementById('accRoDate').textContent = r ? accDate(r.created_date) : accDate(accYmd(new Date()));
    document.getElementById('accRoBy').textContent = r ? r.requester_name : (accOptions?.me || '');
    const approved = (r && r.approved_by_name) || '-';
    document.getElementById('accRoApproved').textContent = approved;
    document.getElementById('accRoApproved').classList.toggle('dim', approved === '-');
}

async function editAcc(id) {
    const r = accRows.find(x => x.id === id);
    if (!r || !r.can_edit || !(await ensureAccOptions())) return;

    accEditing = r;
    accFromPage = true;

    document.getElementById('accModalTitle').textContent = `Edit Draft ${r.request_number}`;
    document.getElementById('accForm').reset();
    accResetErrors();

    accSetSelect('accType', r.type);
    onAccTypeChange();
    if (r.type === 'support') {
        document.getElementById('accTicketId').value = r.ticket_id || '';
        document.getElementById('accTicketSearch').value = r.request_for || '';
        document.getElementById('accTicketPicked').textContent = r.ticket_description ? `Selected: ${r.request_for}, ${r.ticket_description}` : `Selected: ${r.request_for}`;
    } else {
        accSetSelect('accProject', r.project_id || '');
    }
    document.getElementById('accDescription').value = r.description || '';
    accRecipInit('accRecip', { to: r.to_emails, cc: r.cc_emails, bcc: r.bcc_emails }, accOptions.limits);
    document.getElementById('accNotes').value = r.notes || '';
    fillAccHeader(r);

    document.getElementById('accItems').innerHTML = '';
    (r.items || []).forEach(i => addAccRow(i));
    if (!(r.items || []).length) addAccRow();
    syncAccMemberCopies(true);

    const files = r.attachments || [];
    document.getElementById('accExistingBox').style.display = files.length ? '' : 'none';
    document.getElementById('accExisting').innerHTML = files.map(f => `
        <li style="display:flex;align-items:center;gap:.5rem;font-size:.82rem;color:var(--acc-text);">
            <input type="checkbox" class="acc-remove" value="${f.id}" id="accRm${f.id}">
            <label for="accRm${f.id}">${accEsc(f.name)} <span style="color:var(--acc-faint);font-size:.74rem;">${accSize(f.size)}</span></label>
        </li>`).join('');

    openAccForm();
}

// A new request that starts from a rejected or cancelled one: same ticket or project, rows, recipients and
// notes, but a past date is cleared and attachments are not carried over.
async function copyAcc(id) {
    const r = accRows.find(x => x.id === id);
    if (!r || !r.can_copy) return;

    await openAccModal();
    if (!document.getElementById('accModal')?.classList.contains('open')) return;

    document.getElementById('accModalTitle').textContent = `Create Accommodation (copy of ${r.request_number})`;
    accSetSelect('accType', r.type);
    onAccTypeChange();
    if (r.type === 'support') {
        document.getElementById('accTicketId').value = r.ticket_id || '';
        document.getElementById('accTicketSearch').value = r.request_for || '';
        document.getElementById('accTicketPicked').textContent = r.ticket_description ? `Selected: ${r.request_for}, ${r.ticket_description}` : `Selected: ${r.request_for}`;
    } else {
        accSetSelect('accProject', r.project_id || '');
    }
    document.getElementById('accDescription').value = r.description || '';
    accRecipInit('accRecip', { to: r.to_emails, cc: r.cc_emails, bcc: r.bcc_emails }, accOptions.limits);
    document.getElementById('accNotes').value = r.notes || '';

    const today = accYmd(new Date());
    const future = d => (d && d >= today ? d : '');
    document.getElementById('accItems').innerHTML = '';
    (r.items || []).forEach(i => addAccRow({ ...i, start_date: future(i.start_date), finish_date: future(i.finish_date) }));
    if (!(r.items || []).length) addAccRow();
    syncAccMemberCopies(true);
    showNotification(`Copied from ${r.request_number}. Check the dates, then save.`, 'success');
}

function closeAccModal(back = true) {
    const modal = document.getElementById('accModal');
    if (!modal) return;
    modal.classList.remove('open');
    document.body.style.overflow = '';
    const id = accEditing?.id;
    accEditing = null;
    // The form was opened from a request page: go back to it.
    if (back && accFromPage && id) location.href = `/accommodation/${id}`;
}

function onAccTypeChange() {
    const type = document.getElementById('accType').value;
    accShowEl('accTicketBox', type === 'support');
    accShowEl('accProjectBox', type === 'project');
}

function resetAccTicket() {
    document.getElementById('accTicketId').value = '';
    document.getElementById('accTicketPicked').textContent = ACC_TICKET_HELP;
    setAccTicketList(false);
}

// Ticket picker: opens with the consultant's own open tickets, typing narrows the list (the server does the
// matching), arrow keys and Enter pick one. A ticket only counts once it is picked from the list.
let accTicketItems = [];
let accTicketActive = -1;
let accTicketAll = false; // true for administrators: the list is every open ticket, not just their own

// 'inprocess' reads better as two words.
function accTicketStatus(status) {
    return String(status || '').replace('inprocess', 'in process').replace(/_/g, ' ');
}

function accTicketOpen() {
    return document.getElementById('accTicketResults').style.display !== 'none';
}

function setAccTicketList(open) {
    document.getElementById('accTicketResults').style.display = open ? 'block' : 'none';
    document.getElementById('accTicketSearch').setAttribute('aria-expanded', open ? 'true' : 'false');
    document.querySelector('.acc-combo-btn')?.classList.toggle('open', open);
    if (!open) accTicketActive = -1;
}

function openAccTickets() {
    if (accTicketOpen()) return; // focus and click both call this: one list is enough
    // A ticket that is already picked: show the whole list so another one can be chosen.
    loadAccTickets(document.getElementById('accTicketId').value ? '' : document.getElementById('accTicketSearch').value.trim());
}

function toggleAccTickets() {
    if (accTicketOpen()) {
        setAccTicketList(false);
        return;
    }
    document.getElementById('accTicketSearch').focus();
    openAccTickets();
}

function searchAccTickets() {
    // Typing after a pick starts a new search: the old pick no longer stands.
    document.getElementById('accTicketId').value = '';
    document.getElementById('accTicketPicked').textContent = ACC_TICKET_HELP;
    clearTimeout(accTicketTimer);
    accTicketTimer = setTimeout(() => loadAccTickets(document.getElementById('accTicketSearch').value.trim()), 250);
}

async function loadAccTickets(q) {
    const box = document.getElementById('accTicketResults');
    box.classList.add('tickets');
    const { ok, json } = await accFetch('/api/accommodation-requests/tickets?q=' + encodeURIComponent(q));
    if (!ok) {
        box.innerHTML = `<p class="none">${accEsc(accMessage(json, 'Could not load the tickets.'))}</p>`;
        setAccTicketList(true);
        return;
    }
    accTicketItems = json.data || [];
    accTicketAll = !!json.meta?.all;
    accTicketActive = -1;

    if (!accTicketItems.length) {
        box.innerHTML = `<p class="none">${q
            ? (accTicketAll ? 'No open ticket matches this.' : 'None of your open tickets matches this.')
            : (accTicketAll ? 'There is no open ticket.' : 'No open ticket is assigned to you.')}</p>`;
    } else {
        box.innerHTML = accTicketItems.map((t, n) => `
            <button type="button" class="opt" role="option" data-n="${n}" onmousedown="event.preventDefault()" onclick="pickAccTicket(${n})">
                <span class="line1"><strong>#${accEsc(t.number)}</strong><span class="st">${accEsc(accTicketStatus(t.status))}</span></span>
                <span class="line2">${t.customer ? `<span class="cust">${accEsc(t.customer)}</span>, ` : ''}${accEsc(t.description || '')}</span>
            </button>`).join('')
            + `<div class="foot">${accTicketItems.length >= 30 ? 'Showing the newest 30. Type to narrow the list.' : accTicketItems.length + ' open ticket' + (accTicketItems.length === 1 ? '' : 's')}${accTicketAll ? ' (all tickets)' : ''}</div>`;
    }
    setAccTicketList(true);
}

function pickAccTicket(n) {
    const t = accTicketItems[n];
    if (!t) return;
    document.getElementById('accTicketId').value = t.id;
    document.getElementById('accTicketSearch').value = '#' + t.number;
    document.getElementById('accTicketPicked').textContent = 'Selected: #' + t.number + (t.customer ? ', ' + t.customer : '') + (t.description ? ', ' + t.description : '');
    setAccTicketList(false);
}

function accTicketKey(event) {
    const open = accTicketOpen();
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        if (!open) { openAccTickets(); return; }
        if (!accTicketItems.length) return;
        accTicketActive = (accTicketActive + (event.key === 'ArrowDown' ? 1 : -1) + accTicketItems.length) % accTicketItems.length;
        document.querySelectorAll('#accTicketResults .opt').forEach((el, n) => {
            el.classList.toggle('on', n === accTicketActive);
            if (n === accTicketActive) el.scrollIntoView({ block: 'nearest' });
        });
    } else if (event.key === 'Enter' && open && accTicketActive >= 0) {
        event.preventDefault();
        pickAccTicket(accTicketActive);
    } else if (event.key === 'Enter' && open) {
        event.preventDefault(); // Enter in the ticket field must not submit the form
    }
}

// Close the list when the user clicks somewhere else.
document.addEventListener('mousedown', e => {
    if (accTicketOpen() && !e.target.closest('.acc-combo')) setAccTicketList(false);
});

// ── Employee rows ───────────────────────────────────────────────────────

function accRowHtml(i) {
    const emp = (accOptions?.employees || []).map(e => `<option value="${e.id}"${String(i.employee_id) === String(e.id) ? ' selected' : ''}>${accEsc(e.name)}</option>`).join('');
    const types = Object.entries(accOptions?.types || { plane: 'Plane', train: 'Train', hotel: 'Hotel' })
        .map(([k, v]) => `<option value="${k}"${i.accommodation_type === k ? ' selected' : ''}>${accEsc(v)}</option>`).join('');
    const today = accYmd(new Date());
    return `
        <tr>
            <td class="acc-row-no" style="color:var(--acc-faint);font-weight:700;font-size:.75rem;padding-top:.75rem;"></td>
            <td><select class="acc-input acc-f-employee" aria-label="Employee" onchange="syncAccMemberCopies()" data-searchable="true" data-search-placeholder="Search employee"><option value="">Select</option>${emp}</select></td>
            <td><input type="date" data-acc-date class="acc-input acc-f-start" min="${today}" value="${accEsc(i.start_date || '')}" onchange="syncAccRow(this, 'start')" aria-label="Start Date"></td>
            <td><input type="date" data-acc-date class="acc-input acc-f-finish" min="${today}" value="${accEsc(i.finish_date || '')}" aria-label="Finish Date"></td>
            <td><input type="text" class="acc-input acc-f-from" maxlength="200" value="${accEsc(i.leave_from || '')}" aria-label="Leave From"></td>
            <td><input type="text" class="acc-input acc-f-dest" maxlength="200" value="${accEsc(i.destination || '')}" aria-label="Destination"></td>
            <td><select class="acc-input acc-f-type" onchange="syncAccRow(this, 'type')" aria-label="Accommodation Type"><option value="">Select</option>${types}</select></td>
            <td><input type="text" class="acc-input acc-f-notes" maxlength="500" value="${accEsc(i.notes || '')}" aria-label="Notes"></td>
            <td><div class="acc-row-tools">
                <button type="button" class="acc-row-btn" onclick="duplicateAccRow(this)" title="Duplicate row" aria-label="Duplicate row"><i class="fas fa-copy"></i></button>
                <button type="button" class="acc-row-btn del" onclick="removeAccRow(this)" title="Remove row" aria-label="Remove row"><i class="fas fa-xmark"></i></button>
            </div></td>
        </tr>`;
}

function renumberAccRows() {
    document.querySelectorAll('#accItems tr').forEach((tr, n) => { tr.querySelector('.acc-row-no').textContent = n + 1; });
}

// A new row starts like the last one (same dates, kind, route): travel for a team is mostly the same
// trip repeated. The employee and the notes stay empty, those differ per row.
function addAccRow(item = null) {
    const body = document.getElementById('accItems');
    if (body.children.length >= (accOptions?.limits?.max_items || 30)) {
        showNotification(`A request can hold at most ${accOptions.limits.max_items} rows.`, 'error');
        return;
    }

    let seed = item || {};
    if (!item && body.lastElementChild) {
        const last = collectAccRow(body.lastElementChild);
        seed = { start_date: last.start_date, finish_date: last.finish_date, leave_from: last.leave_from,
                 destination: last.destination, accommodation_type: last.accommodation_type };
    }

    body.insertAdjacentHTML('beforeend', accRowHtml(seed));
    accDatePickers(body.lastElementChild);
    syncAccRow(body.lastElementChild.querySelector('.acc-f-type'), 'init');
    renumberAccRows();
    if (!item) body.lastElementChild.querySelector('.acc-f-employee').focus();
}

function duplicateAccRow(btn) {
    const tr = btn.closest('tr');
    const body = document.getElementById('accItems');
    if (body.children.length >= (accOptions?.limits?.max_items || 30)) {
        showNotification(`A request can hold at most ${accOptions.limits.max_items} rows.`, 'error');
        return;
    }
    const row = collectAccRow(tr);
    tr.insertAdjacentHTML('afterend', accRowHtml({ ...row, employee_id: '' }));
    accDatePickers(tr.nextElementSibling);
    syncAccRow(tr.nextElementSibling.querySelector('.acc-f-type'), 'init');
    renumberAccRows();
    tr.nextElementSibling.querySelector('.acc-f-employee').focus();
}

function removeAccRow(btn) {
    const body = document.getElementById('accItems');
    // Keep one row: a request needs at least one employee.
    if (body.children.length <= 1) {
        showNotification('A request needs at least one employee row.', 'error');
        return;
    }
    btn.closest('tr').remove();
    renumberAccRows();
    syncAccMemberCopies();
}

// People on the rows are copied in CC with their work email. This keeps the chips in step with the rows:
// it adds the ones that are missing and takes away the ones it added for someone no longer on a row.
// The server applies the same rule when the request is saved.
let accAutoCc = new Set();

function syncAccMemberCopies(initial = false) {
    const st = ACC_RECIP['accRecip'];
    if (!st || !accOptions) return;
    const byId = new Map((accOptions.employees || []).map(e => [String(e.id), e]));
    const need = new Set();
    collectAccRows().forEach(r => {
        const e = byId.get(String(r.employee_id));
        if (e && e.work_email && String(e.id) !== String(accOptions.me_id)) need.add(e.work_email.toLowerCase());
    });
    const has = (email, zone) => st.lists[zone].some(x => x.toLowerCase() === email);

    if (initial) {
        // A draft that is opened again: what is already in CC for a member counts as automatic.
        accAutoCc = new Set([...need].filter(email => has(email, 'cc')));
        return;
    }
    accAutoCc.forEach(email => {
        if (!need.has(email)) {
            st.lists.cc = st.lists.cc.filter(x => x.toLowerCase() !== email);
            accAutoCc.delete(email);
        }
    });
    need.forEach(email => {
        const present = ['to', 'cc', 'bcc'].some(z => has(email, z));
        if (!present && st.lists.cc.length < st.max.cc) {
            st.lists.cc.push(email);
            accAutoCc.add(email);
        }
    });
    accRecipRender(st, 'cc');
}

// Finish Date cannot be before Start Date (a hotel needs one night more); a hotel has no Leave From.
// When the maker picks a start date or a kind and Finish is still empty, fill the usual answer:
// the same day for plane and train, the next day for a hotel.
function syncAccRow(el, source) {
    const tr = el.closest('tr');
    const type = tr.querySelector('.acc-f-type').value;
    const start = tr.querySelector('.acc-f-start').value;
    const finish = tr.querySelector('.acc-f-finish');
    const from = tr.querySelector('.acc-f-from');

    from.disabled = type === 'hotel';
    from.placeholder = type === 'hotel' ? 'Not needed' : '';
    if (type === 'hotel') from.value = '';

    if (!start) return;
    const min = new Date(start + 'T00:00:00');
    if (type === 'hotel') min.setDate(min.getDate() + 1);
    const minYmd = accYmd(min);
    accSetMinDate(finish, minYmd);
    if ((finish.value && finish.value < minYmd) || (!finish.value && type && source !== 'init')) accSetDate(finish, minYmd);
}

function collectAccRow(tr) {
    return {
        employee_id: tr.querySelector('.acc-f-employee').value,
        accommodation_type: tr.querySelector('.acc-f-type').value,
        start_date: tr.querySelector('.acc-f-start').value,
        finish_date: tr.querySelector('.acc-f-finish').value,
        leave_from: tr.querySelector('.acc-f-from').value.trim(),
        destination: tr.querySelector('.acc-f-dest').value.trim(),
        notes: tr.querySelector('.acc-f-notes').value.trim(),
    };
}

function collectAccRows() {
    return Array.from(document.querySelectorAll('#accItems tr')).map(collectAccRow);
}

function checkAccFiles() {
    const input = document.getElementById('accFiles');
    const err = document.getElementById('accFilesError');
    const l = accOptions?.limits;
    err.style.display = 'none';
    if (!l) return true;

    const kept = Array.from(document.querySelectorAll('.acc-remove')).filter(c => !c.checked).length;
    const files = Array.from(input.files);
    let message = '';
    if (files.length + kept > l.max_files) {
        message = `You can attach at most ${l.max_files} files.`;
    } else if (files.some(f => f.size > l.max_file_mb * 1048576)) {
        message = `Each file must be ${l.max_file_mb} MB or smaller.`;
    } else {
        const bad = files.find(f => !l.extensions.includes((f.name.split('.').pop() || '').toLowerCase()));
        if (bad) message = `"${bad.name}" is not an allowed file type.`;
    }

    if (message) {
        err.textContent = message;
        err.style.display = 'block';
        return false;
    }
    return true;
}

// The server names the failing row ("Row 2: ..."). Show the message and mark that row.
function showAccFormError(message) {
    const errEl = document.getElementById('accFormError');
    errEl.textContent = message;
    errEl.classList.add('on');
    document.querySelectorAll('#accItems tr.bad').forEach(tr => tr.classList.remove('bad'));

    const m = /^Row (\d+)\b/i.exec(message);
    const row = m ? document.querySelectorAll('#accItems tr')[Number(m[1]) - 1] : null;
    if (row) {
        row.classList.add('bad');
        row.scrollIntoView({ block: 'center', behavior: 'smooth' });
    } else {
        errEl.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }
}

// A draft needs the same fields as a submitted request (the server stores nothing half filled),
// so both buttons check the form first. The ticket or project choice is checked by the server.
async function submitAcc(event, submit) {
    event.preventDefault();
    if (accBusy || !checkAccFiles()) return;

    const form = document.getElementById('accForm');
    if (!form.reportValidity()) return;

    accResetErrors();

    // Whatever is still typed in To, CC or BCC becomes a chip first.
    const recipients = accRecipGet('accRecip');
    if (recipients.invalid.length) {
        showAccFormError('Invalid email address: ' + recipients.invalid.join(', '));
        return;
    }
    if (!recipients.to.length) {
        showAccFormError('Add at least one address in To.');
        document.querySelector('#accRecip .acc-zone-field[data-zone="to"]')?.focus();
        return;
    }

    const type = document.getElementById('accType').value;
    if (type === 'support' && !document.getElementById('accTicketId').value) {
        showAccFormError('Pick a ticket from the list. Typing a number is only a search until you choose one.');
        document.getElementById('accTicketSearch').focus();
        return;
    }
    const body = new FormData();
    body.append('type', type);
    body.append('ticket_id', type === 'support' ? document.getElementById('accTicketId').value : '');
    body.append('delivery_project_id', type === 'project' ? document.getElementById('accProject').value : '');
    body.append('description', document.getElementById('accDescription').value.trim());
    recipients.to.forEach(a => body.append('to_emails[]', a));
    body.append('notes', document.getElementById('accNotes').value.trim());
    body.append('submit', submit ? '1' : '0');
    recipients.cc.forEach(a => body.append('cc_emails[]', a));
    recipients.bcc.forEach(a => body.append('bcc_emails[]', a));
    collectAccRows().forEach((row, n) => Object.entries(row).forEach(([k, v]) => body.append(`items[${n}][${k}]`, v)));
    Array.from(document.getElementById('accFiles').files).forEach(f => body.append('files[]', f));
    document.querySelectorAll('.acc-remove:checked').forEach(c => body.append('remove_attachment_ids[]', c.value));

    const url = accEditing ? `/api/accommodation-requests/${accEditing.id}/update` : '/api/accommodation-requests';
    const draftBtn = document.getElementById('accDraftBtn');
    const submitBtn = document.getElementById('accSubmitBtn');
    const labels = [draftBtn.textContent, submitBtn.textContent];
    accBusy = true;
    draftBtn.disabled = submitBtn.disabled = true;
    (submit ? submitBtn : draftBtn).textContent = 'Saving...';
    try {
        const { ok, json } = await accFetch(url, { method: 'POST', body });
        if (!ok) {
            showAccFormError(accMessage(json, 'Failed to save the request'));
            // A draft that was saved but could not be submitted still changed: refresh the list.
            if (json?.data) loadAcc();
            return;
        }
        const editedId = accEditing?.id;
        closeAccModal(false);
        if (editedId) {
            // Back to the request page, where the saved draft (or the new conversation) is.
            location.href = `/accommodation/${editedId}`;
            return;
        }
        showNotification(json.message || 'Saved', 'success');
        await loadAcc();
        // The email goes out after the answer: read the list again so "Sending" turns into the result.
        if (json.data?.email_status === 'pending') setTimeout(loadAcc, 6000);
    } finally {
        accBusy = false;
        draftBtn.disabled = submitBtn.disabled = false;
        draftBtn.textContent = labels[0];
        submitBtn.textContent = labels[1];
    }
}

// Esc closes the form (unless a ticket suggestion list is open: that closes first).
document.addEventListener('keydown', e => {
    if (e.key !== 'Escape') return;
    if (document.getElementById('accTicketResults') && accTicketOpen()) { setAccTicketList(false); return; }
    if (document.getElementById('accModal')?.classList.contains('open')) closeAccModal();
});

document.addEventListener('DOMContentLoaded', loadAcc);
