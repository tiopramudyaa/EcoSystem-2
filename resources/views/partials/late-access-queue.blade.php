{{-- Antrean Late Access (Closed Period dan Back Date). Dipakai Period Management dan Timesheet Approval.
     Butuh #exTab_pending, #exTab_approved, #exTab_rejected, #exRequestsList, partial late-access-actions dan showNotification(). --}}
<script>
// ── Late Access Requests (Head / RPMO / Admin): Closed Period and Back Date ──
let _exRows = [];
let _exTab  = 'pending';
let _exPicked = new Set(); // baris yang dicentang
let _lateSettings = @json(\App\Support\LateAccessSettings::get());
// Diisi halaman pemakai sebelum partial ini: only / exclude = domain, headOnly = tanpa langkah RPMO.
const _exScope = window.lateAccessScope || {};

const _exHeaders = () => ({ 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest',
    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '' });

const _exOffline = 'Unable to reach the server. Please check your internet connection and try again.';
// Balasan server yang bukan JSON (sesi habis, kesalahan server) tetap menghasilkan pesan yang jelas.
async function _exRead(res) {
    const data = await res.json().catch(() => null);
    if (data && res.status < 500) return data;
    const message = [401, 419].includes(res.status)
        ? 'Your session has expired. Please refresh the page and sign in again.'
        : `The server could not process the request (error ${res.status}). Please try again, or contact your administrator if the problem continues.`;
    return { success: false, message };
}

async function loadExRequests() {
    document.getElementById('exRequestsList').innerHTML = '<p class="text-xs text-gray-400 text-center py-8">Loading...</p>';
    try {
        const load = async url => {
            const res  = await fetch(url, { headers: _exHeaders(), credentials: 'same-origin' });
            const data = await _exRead(res);
            if (!data.success) throw new Error(data.message || 'The requests could not be loaded.');
            return data.data || [];
        };
        const [closed, back] = await Promise.all([
            load('/api/periods/exception-requests'),
            load('/api/periods/backdate-requests'),
        ]);
        _exRows = [...closed.map(r => ({ ...r, type: 'closed_period' })), ...back]
            .filter(r => (!_exScope.only || r.domain === _exScope.only) && r.domain !== _exScope.exclude)
            .sort((a, b) => String(b.sort_at ?? '').localeCompare(String(a.sort_at ?? '')));
        _exPicked = new Set(_exDecidable().map(_exKey).filter(k => _exPicked.has(k)));
        renderExRequests();
        _exScope.onLoaded?.(_exRows);
    } catch (e) {
        const reason = e instanceof TypeError ? _exOffline : e.message;
        document.getElementById('exRequestsList').innerHTML = `<p class="text-xs text-red-500 text-center py-8">${_exEsc(reason)}</p>`;
    }
}

function openExRequestsModal() {
    document.getElementById('exRequestsModal').classList.remove('hidden');
    loadExRequests();
}

function closeExRequestsModal() {
    document.getElementById('exRequestsModal').classList.add('hidden');
}

function setExTab(tab) {
    _exTab = tab;
    renderExRequests();
}

const _exEsc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[c]));
const _exGroup = r => r.status === 'approved' ? 'approved' : (r.status === 'rejected' ? 'rejected' : 'pending');
const _exKey = r => `${r.type}_${r.id}`;

// can_decide dari server: false = lihat saja (izin view, atau tahap yang bukan milik aktor).
const _exCanDecide = r => _exGroup(r) === 'pending' && r.can_decide !== false && !(_exScope.headOnly && r.status !== 'pending_head');
const _exDecidable = () => _exRows.filter(_exCanDecide);
const _exLevel = r => r.status === 'pending_head' ? 'head' : 'rpmo';

// Tombol Approve All berubah menjadi Approve Selected begitu sebagian baris dicentang.
function renderExBulk() {
    const open   = _exDecidable();
    const picked = open.filter(r => _exPicked.has(_exKey(r)));
    const some   = picked.length > 0 && picked.length < open.length;
    const btn    = document.getElementById('exApproveAll');
    if (btn) {
        btn.classList.toggle('hidden', _exTab !== 'pending' || !open.length);
        document.getElementById('exApproveAllLabel').textContent = some ? `Approve Selected (${picked.length})` : `Approve All (${open.length})`;
    }
    const all = document.getElementById('exPickAll');
    if (all) {
        all.checked = open.length > 0 && picked.length === open.length;
        all.indeterminate = some;
    }
}

function pickEx(key, on) {
    on ? _exPicked.add(key) : _exPicked.delete(key);
    renderExBulk();
}

function pickExAll(on) {
    _exPicked = new Set(on ? _exDecidable().map(_exKey) : []);
    renderExRequests();
}

const _exPad = n => String(n).padStart(2, '0');
const _exStamp = d => d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }) + `, ${_exPad(d.getHours())}:${_exPad(d.getMinutes())}`;

// Batas akses bila disetujui sekarang; server menghitung ulang dengan aturan yang sama.
function lateAccessUntil(from = new Date(), s = _lateSettings) {
    const fixed = s.mode === 'date' && s.deadline ? new Date(s.deadline) : null;
    if (fixed && fixed > from) return fixed;
    const until = new Date(from);
    until.setDate(until.getDate() + s.days);
    return until;
}

let _exBusy = false;
async function approveEx(keys) {
    const rows = _exDecidable().filter(r => keys.includes(_exKey(r)));
    if (!rows.length || _exBusy) return;

    const n     = rows.length;
    const rpmo  = rows.filter(r => _exLevel(r) === 'rpmo');
    const title = n === 1 ? 'Approve this request?' : `Approve ${n} requests?`;
    const lines = [n === 1 ? `Are you sure you want to approve the request from ${rows[0].employee_name}?` : `Are you sure you want to approve these ${n} requests?`];
    if (rpmo.length) {
        lines.push(`Access opens right away until ${_exStamp(lateAccessUntil())}`
            + (rpmo.some(r => r.type === 'back_date') ? ', or until the related Closed Period access ends if that is earlier.' : '.'));
    }
    if (rpmo.length < n) lines.push(rpmo.length ? 'Requests at the Head step go to RPMO for the final approval.' : 'RPMO gives the final approval.');

    let notes = null;
    if (_lateSettings.notes !== 'off') {
        notes = await showPrompt(lines.join('\n'), title, { placeholder: `Notes (${_lateSettings.notes})`, maxLength: 1000, okText: 'Yes, approve' });
        if (notes === null) return;
        if (!notes && _lateSettings.notes === 'required') {
            showNotification('Please enter your notes before submitting the decision.', 'error');
            return;
        }
    } else if (!await showConfirm(lines.join('\n'), title, 'primary', { okText: 'Yes, approve' })) {
        return;
    }

    const btn = document.getElementById('exApproveAll');
    _exBusy = true;
    if (btn) btn.disabled = true;
    try {
        const res  = await fetch('/api/periods/late-access/approve', {
            method: 'POST', headers: _exHeaders(), credentials: 'same-origin',
            body: JSON.stringify({ items: rows.map(r => ({ type: r.type, id: r.id, level: _exLevel(r) })), notes }),
        });
        const data = await _exRead(res);
        showNotification(data.message || 'Your decision could not be saved. Please try again.', !data.success ? 'error' : (data.failed ? 'info' : 'success'));
        loadExRequests();
    } catch (e) {
        showNotification(_exOffline, 'error');
    } finally {
        _exBusy = false;
        if (btn) btn.disabled = false;
    }
}

function approveExAll() {
    const keys   = _exDecidable().map(_exKey);
    const picked = keys.filter(k => _exPicked.has(k));
    approveEx(picked.length ? picked : keys);
}

function renderExRequests() {
    const pending = _exRows.filter(r => _exGroup(r) === 'pending').length;
    ['pending', 'approved', 'rejected'].forEach(tab => {
        const el = document.getElementById(`exTab_${tab}`);
        const on = tab === _exTab;
        el.className = 'px-4 py-2 text-sm font-semibold rounded-lg border transition-all '
            + (on ? 'primary-gradient text-white border-transparent' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50');
        el.textContent = tab === 'pending' ? `Pending (${pending})` : tab.charAt(0).toUpperCase() + tab.slice(1);
    });

    const el   = document.getElementById('exRequestsList');
    const rows = _exRows.filter(r => _exGroup(r) === _exTab);
    if (!rows.length) {
        el.innerHTML = `<p class="text-xs text-gray-400 text-center py-8">No ${_exTab} requests.</p>`;
        renderExBulk();
        return;
    }

    const pick = _exTab === 'pending' && _exDecidable().length
        ? '<th class="px-3 py-2 text-left"><input type="checkbox" id="exPickAll" onchange="pickExAll(this.checked)" aria-label="Select all requests" class="w-4 h-4" style="accent-color:var(--primary-color)"></th>'
        : '';
    const th = t => `<th class="px-3 py-2 text-left text-[11px] font-semibold text-gray-500 uppercase tracking-widest">${t}</th>`;
    el.innerHTML = `<table class="w-full text-sm border-collapse">
        <thead><tr class="border-b border-gray-200">${pick}${['Requester', 'Type', 'Period / Date', 'Project', ...(_lateSettings.show === 'show' ? ['Reason'] : []), 'Action'].map(th).join('')}</tr></thead>
        <tbody>${rows.map(exRowHtml).join('')}</tbody>
    </table>`;
    renderExBulk();
}

function exRowHtml(r) {
    const back = r.type === 'back_date';
    const key  = _exKey(r);
    const badge = back
        ? '<span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold bg-blue-100 text-blue-700 whitespace-nowrap">Back Date</span>'
        : '<span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-600 whitespace-nowrap">Closed Period</span>';
    const when = back
        ? _exEsc(r.dates_label)
        : `${_exEsc(r.period_label)}`;
    const project = back ? _exEsc(r.project_name) : 'All projects';
    const domain  = r.domain === 'project' ? 'Project' : 'Support';

    let action;
    if (_exTab === 'pending' && !_exCanDecide(r)) {
        // Pemantau (lihat saja) bisa mengingatkan Head Project, sekali per 24 jam per permintaan.
        const remind = r.can_remind
            ? `<button onclick="remindExHead('${key}')" class="mt-1.5 px-3 py-1.5 bg-white text-yellow-800 text-xs font-semibold rounded-lg border border-yellow-300 hover:bg-yellow-50 whitespace-nowrap"><i class="fas fa-bell mr-1"></i>Remind Head</button>`
            : (r.reminded_at ? `<p class="text-[11px] text-gray-400 mt-1"><i class="fas fa-bell mr-1"></i>Head reminded ${_exEsc(r.reminded_at)}</p>` : '');
        action = `<p class="text-xs text-yellow-700">${_exEsc(r.status_label)}</p>${remind}`;
    } else if (_exTab === 'pending') {
        action = `<div class="flex gap-2">
                <button onclick="approveEx(['${key}'])" class="px-3 py-1.5 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90">Approve</button>
                <button onclick="openExReject('${key}')" class="px-3 py-1.5 bg-white text-gray-700 text-xs font-semibold rounded-lg border border-gray-300 hover:bg-gray-50">Reject</button>
            </div>
            <p class="text-[11px] text-gray-400 mt-1">${_exEsc(r.status_label)}</p>`;
    } else if (_exTab === 'approved') {
        action = r.is_access_active
            ? `<p class="text-xs text-green-600">Access active until ${_exEsc(r.expires_at)}</p>`
            : `<p class="text-xs text-gray-400">Access expired ${_exEsc(r.expires_at)}</p>`;
    } else {
        action = `<p class="text-xs text-red-500">Rejected by ${_exEsc(r.rejected_by ?? '-')}: ${_exEsc(r.rejection_notes ?? '-')}</p>`;
    }

    // Alasan dan catatan mengikuti pengaturan; tanpa kolom Reason, baris Head pindah ke kolom Action.
    const showReason = _lateSettings.show === 'show';
    const headLine = r.status === 'pending_rpmo'
        ? `<p class="text-[11px] text-yellow-700 mt-1">Head: ${_exEsc(r.head_name ?? '-')} · ${_exEsc(r.head_approved_at ?? '-')}${showReason && r.head_notes ? ` - ${_exEsc(r.head_notes)}` : ''}</p>`
        : '';
    const viewReason = _lateSettings.show === 'link' && (r.notes || r.head_notes)
        ? `<button type="button" onclick="viewExReason('${key}')" class="text-xs text-blue-600 hover:underline mt-1">View reason</button>`
        : '';

    const box = _exTab === 'pending' && _exDecidable().length
        ? `<td class="px-3 py-3">${_exCanDecide(r) ? `<input type="checkbox" onchange="pickEx('${key}', this.checked)" ${_exPicked.has(key) ? 'checked' : ''} aria-label="Select the request from ${_exEsc(r.employee_name)}" class="w-4 h-4" style="accent-color:var(--primary-color)">` : ''}</td>`
        : '';

    return `<tr class="border-b border-gray-100 align-top">
            ${box}
            <td class="px-3 py-3"><p class="font-semibold text-gray-900">${_exEsc(r.employee_name)}</p><p class="text-[11px] text-gray-400">${domain} · ${_exEsc(r.created_at)}</p></td>
            <td class="px-3 py-3">${badge}</td>
            <td class="px-3 py-3 text-gray-700">${when}</td>
            <td class="px-3 py-3 text-gray-700">${project}</td>
            ${showReason ? `<td class="px-3 py-3 text-gray-700 max-w-xs break-words">${r.notes ? _exEsc(r.notes) : '<span class="text-gray-400">-</span>'}${headLine}</td>` : ''}
            <td class="px-3 py-3">${action}${showReason ? '' : headLine + viewReason}</td>
        </tr>
        <tr id="exDecision_${key}" class="hidden bg-gray-50"><td colspan="7" class="px-3 py-3"></td></tr>`;
}

function viewExReason(key) {
    const r = _exRows.find(x => _exKey(x) === key);
    const row = document.getElementById(`exDecision_${key}`);
    if (!r || !row) return;

    if (row.dataset.view && !row.classList.contains('hidden')) {
        row.classList.add('hidden');
        return;
    }
    row.dataset.view = '1';
    row.firstElementChild.innerHTML = `<p class="text-sm text-gray-700 break-words"><b>Reason:</b> ${_exEsc(r.notes || '-')}</p>`
        + (r.head_notes ? `<p class="text-sm text-gray-700 break-words mt-1"><b>Head note:</b> ${_exEsc(r.head_notes)}</p>` : '');
    row.classList.remove('hidden');
}

// Menolak selalu satu per satu dan butuh alasan; menyetujui cukup konfirmasi (approveEx).
function openExReject(key) {
    const r = _exRows.find(x => _exKey(x) === key);
    const row = document.getElementById(`exDecision_${key}`);
    if (!r || !row) return;

    row.dataset.view = '';
    row.firstElementChild.innerHTML = `<div class="flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-0">
            <label class="block text-xs font-semibold text-gray-600 mb-1">Reason <span class="text-red-600">*</span></label>
            <input type="text" id="exNote_${key}" maxlength="1000" placeholder="Reason for rejecting (required)" class="w-full px-2 py-1.5 border border-gray-300 rounded text-xs">
        </div>
        <button onclick="rejectEx('${key}')" class="px-3 py-1.5 text-white text-xs font-semibold rounded-lg bg-red-600 hover:bg-red-700">Confirm Reject</button>
    </div>`;
    row.classList.remove('hidden');
    document.getElementById(`exNote_${key}`)?.focus();
}

async function remindExHead(key) {
    const r = _exRows.find(x => _exKey(x) === key);
    if (!r) return;
    try {
        const res  = await fetch(`/api/periods/late-access/${r.type}/${r.id}/remind`, {
            method: 'POST', headers: _exHeaders(), credentials: 'same-origin',
        });
        const data = await _exRead(res);
        // Pengingat hanya notifikasi: status permintaan tidak berubah. 429 = sudah diingatkan, bukan kegagalan.
        const kind = data.success ? 'success' : (res.status === 429 ? 'info' : 'error');
        showNotification(data.message || (data.success ? 'Reminder sent.' : 'The reminder could not be sent. Please try again.'), kind);
        loadExRequests();
    } catch (e) {
        showNotification(_exOffline, 'error');
    }
}

async function rejectEx(key) {
    const r = _exRows.find(x => _exKey(x) === key);
    if (!r) return;
    const noteEl = document.getElementById(`exNote_${key}`);
    const notes  = noteEl?.value?.trim() || '';
    const base   = r.type === 'back_date' ? 'backdate-requests' : 'exception-requests';
    const url    = `/api/periods/${base}/${r.id}/${_exLevel(r)}-decide`;

    if (!notes) {
        showNotification('Please enter the reason before rejecting.', 'error');
        noteEl?.focus();
        return;
    }

    try {
        const res  = await fetch(url, {
            method: 'POST',   // POST, bukan PATCH: WAF edge di production menolak method selain GET/POST
            headers: _exHeaders(),
            credentials: 'same-origin',
            body: JSON.stringify({ decision: 'reject', notes }),
        });
        const data = await _exRead(res);
        if (data.success) {
            showNotification(data.message, 'success');
            loadExRequests(); // refresh list
        } else {
            showNotification(data.message || 'Your decision could not be saved. Please try again.', 'error');
        }
    } catch (e) {
        showNotification(_exOffline, 'error');
    }
}
</script>
@include('partials.late-access-settings')
