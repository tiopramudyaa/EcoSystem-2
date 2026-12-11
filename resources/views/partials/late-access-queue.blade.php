{{-- Antrean Late Access (Closed Period dan Back Date). Dipakai Period Management dan Timesheet Approval.
     Butuh #exTab_pending, #exTab_approved, #exTab_rejected, #exRequestsList dan showNotification(). --}}
<script>
// ── Late Access Requests (Head / RPMO / Admin): Closed Period and Back Date ──
let _exRows = [];
let _exTab  = 'pending';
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
        return;
    }

    const th = t => `<th class="px-3 py-2 text-left text-[11px] font-semibold text-gray-500 uppercase tracking-widest">${t}</th>`;
    el.innerHTML = `<table class="w-full text-sm border-collapse">
        <thead><tr class="border-b border-gray-200">${['Requester', 'Type', 'Period / Date', 'Project', 'Reason', 'Action'].map(th).join('')}</tr></thead>
        <tbody>${rows.map(exRowHtml).join('')}</tbody>
    </table>`;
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
    // can_decide dari server: false = lihat saja (izin view, atau tahap yang bukan milik aktor).
    if (_exTab === 'pending' && ((_exScope.headOnly && r.status !== 'pending_head') || r.can_decide === false)) {
        // Pemantau (lihat saja) bisa mengingatkan Head Project, sekali per 24 jam per permintaan.
        const remind = r.can_remind
            ? `<button onclick="remindExHead('${key}')" class="mt-1.5 px-3 py-1.5 bg-white text-yellow-800 text-xs font-semibold rounded-lg border border-yellow-300 hover:bg-yellow-50 whitespace-nowrap"><i class="fas fa-bell mr-1"></i>Remind Head</button>`
            : (r.reminded_at ? `<p class="text-[11px] text-gray-400 mt-1"><i class="fas fa-bell mr-1"></i>Head reminded ${_exEsc(r.reminded_at)}</p>` : '');
        action = `<p class="text-xs text-yellow-700">${_exEsc(r.status_label)}</p>${remind}`;
    } else if (_exTab === 'pending') {
        action = `<div class="flex gap-2">
                <button onclick="openExDecision('${key}', 'approve')" class="px-3 py-1.5 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90">Approve</button>
                <button onclick="openExDecision('${key}', 'reject')" class="px-3 py-1.5 bg-white text-gray-700 text-xs font-semibold rounded-lg border border-gray-300 hover:bg-gray-50">Reject</button>
            </div>
            <p class="text-[11px] text-gray-400 mt-1">${_exEsc(r.status_label)}</p>`;
    } else if (_exTab === 'approved') {
        action = r.is_access_active
            ? `<p class="text-xs text-green-600">Access active until ${_exEsc(r.expires_at)}</p>`
            : `<p class="text-xs text-gray-400">Access expired ${_exEsc(r.expires_at)}</p>`;
    } else {
        action = `<p class="text-xs text-red-500">Rejected by ${_exEsc(r.rejected_by ?? '-')}: ${_exEsc(r.rejection_notes ?? '-')}</p>`;
    }

    const headLine = r.status === 'pending_rpmo'
        ? `<p class="text-[11px] text-yellow-700 mt-1">Head: ${_exEsc(r.head_name ?? '-')} · ${_exEsc(r.head_approved_at ?? '-')}${r.head_notes ? ` - ${_exEsc(r.head_notes)}` : ''}</p>`
        : '';

    return `<tr class="border-b border-gray-100 align-top">
            <td class="px-3 py-3"><p class="font-semibold text-gray-900">${_exEsc(r.employee_name)}</p><p class="text-[11px] text-gray-400">${domain} · ${_exEsc(r.created_at)}</p></td>
            <td class="px-3 py-3">${badge}</td>
            <td class="px-3 py-3 text-gray-700">${when}</td>
            <td class="px-3 py-3 text-gray-700">${project}</td>
            <td class="px-3 py-3 text-gray-700 max-w-xs break-words">${_exEsc(r.notes)}${headLine}</td>
            <td class="px-3 py-3">${action}</td>
        </tr>
        <tr id="exDecision_${key}" class="hidden bg-gray-50"><td colspan="6" class="px-3 py-3"></td></tr>`;
}

function openExDecision(key, decision) {
    const r = _exRows.find(x => _exKey(x) === key);
    const row = document.getElementById(`exDecision_${key}`);
    if (!r || !row) return;
    const level   = r.status === 'pending_head' ? 'head' : 'rpmo';
    const approve = decision === 'approve';
    const back    = r.type === 'back_date';

    // Default deadline = 7 days from now in LOCAL time (datetime-local expects "YYYY-MM-DDTHH:mm")
    const d   = new Date(Date.now() + 7 * 86400000);
    const pad = n => String(n).padStart(2, '0');
    const defaultDeadline = `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;

    const deadline = (level === 'rpmo' && approve && !back) ? `
        <div>
            <label class="block text-xs font-semibold text-gray-600 mb-1">Access Deadline <span class="text-red-600">*</span></label>
            <input type="datetime-local" id="exExpiry_${key}" value="${defaultDeadline}" class="px-2 py-1.5 border border-gray-300 rounded text-xs">
        </div>` : '';
    const auto = (level === 'rpmo' && approve && back)
        ? '<p class="w-full text-xs text-blue-700"><i class="fas fa-info-circle mr-1"></i>Access is valid for 3 days after approval, or until the related Closed Period access ends if that is earlier.</p>'
        : '';

    row.firstElementChild.innerHTML = `<div class="flex flex-wrap items-end gap-3">
        ${auto}
        <div class="flex-1 min-w-0">
            <label class="block text-xs font-semibold text-gray-600 mb-1">${level === 'rpmo' ? 'RPMO Notes' : 'Notes'} <span class="text-red-600">*</span></label>
            <input type="text" id="exNote_${key}" maxlength="1000" placeholder="Notes (required)" class="w-full px-2 py-1.5 border border-gray-300 rounded text-xs">
        </div>
        ${deadline}
        <button onclick="decideExRequest('${key}', '${level}', '${decision}')" class="px-3 py-1.5 text-white text-xs font-semibold rounded-lg ${approve ? 'bg-green-600 hover:bg-green-700' : 'bg-red-600 hover:bg-red-700'}">
            ${approve ? 'Confirm Approve' : 'Confirm Reject'}
        </button>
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

async function decideExRequest(key, level, decision) {
    const r = _exRows.find(x => _exKey(x) === key);
    if (!r) return;
    const noteEl   = document.getElementById(`exNote_${key}`);
    const expiryEl = document.getElementById(`exExpiry_${key}`);
    const notes    = noteEl?.value?.trim() || '';
    const base     = r.type === 'back_date' ? 'backdate-requests' : 'exception-requests';
    const url      = `/api/periods/${base}/${r.id}/${level}-decide`;

    // Notes are required for all decisions
    if (!notes) {
        showNotification('Please enter your notes before submitting the decision.', 'error');
        noteEl?.focus();
        return;
    }

    const body = { decision, notes };

    // RPMO approving a Closed Period: expires_at is required (Back Date expiry is automatic)
    if (level === 'rpmo' && decision === 'approve' && r.type !== 'back_date') {
        if (!expiryEl?.value) {
            showNotification('Please set the Access Deadline before approving.', 'error');
            return;
        }
        // Send the raw local-time string - backend parses with app timezone (Asia/Jakarta)
        body.expires_at = expiryEl.value; // "YYYY-MM-DDTHH:mm" local
    }

    try {
        const res  = await fetch(url, {
            method: 'POST',   // POST, bukan PATCH: WAF edge di production menolak method selain GET/POST
            headers: _exHeaders(),
            credentials: 'same-origin',
            body: JSON.stringify(body),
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
