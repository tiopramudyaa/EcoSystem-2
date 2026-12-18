@extends('dashboard')

@section('title', 'Employee Signatures')
@section('page-title', 'Employee Signatures')
@section('page-subtitle', 'Add and manage the signature images used on timesheet exports')

@section('content')
@include('partials.ts-dialogs')
@include('partials.signature-preview')
<div class="bg-white border border-gray-200 rounded-xl p-4">
    <div class="flex flex-wrap items-center gap-3 mb-3">
        <input type="search" id="esQ" placeholder="Search name or Eclectic ID" aria-label="Search" class="px-3 py-2 text-sm border border-gray-300 rounded-lg w-64">
        <select id="esStatus" aria-label="Signature status" class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
            <option value="">All employees</option>
            <option value="with">With signature</option>
            <option value="without">Without signature</option>
        </select>
        <span id="esSummary" class="text-xs text-gray-500"></span>
        @if($canBulk)
        <button type="button" id="esBulk" class="ml-auto px-3 py-2 text-sm font-semibold rounded-lg primary-gradient text-white"><i class="fas fa-upload mr-1"></i>Bulk upload</button>
        <input type="file" id="esBulkFiles" accept="image/png,image/jpeg" multiple class="hidden">
        @endif
        <input type="file" id="esFile" accept="image/png,image/jpeg" class="hidden">
    </div>
    <p class="text-xs text-gray-500 mb-2">Allowed files: PNG or JPG, maximum 1 MB each.</p>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="border-b text-left text-xs text-gray-500">
                <th class="py-2 px-3">Employee</th><th class="px-3">Signature</th><th class="px-3">Last change</th><th class="px-3 text-right">Actions</th>
            </tr></thead>
            <tbody id="esBody"></tbody>
        </table>
    </div>
    <div class="flex items-center justify-between mt-3">
        <span id="esCount" class="text-xs text-gray-500"></span>
        <div class="flex gap-2">
            <button type="button" id="esPrev" class="px-3 py-1.5 text-xs border border-gray-300 rounded-lg disabled:opacity-40">Previous</button>
            <button type="button" id="esNext" class="px-3 py-1.5 text-xs border border-gray-300 rounded-lg disabled:opacity-40">Next</button>
        </div>
    </div>
</div>

@if($canBulk)
<div id="esModal" class="hidden fixed inset-0 bg-black/40 items-center justify-center p-4" style="z-index:60" role="dialog" aria-modal="true" aria-labelledby="esModalTitle">
    <div class="bg-white rounded-xl w-full max-w-2xl p-4" style="max-height:92vh;overflow-y:auto">
        <h3 id="esModalTitle" class="font-bold text-gray-900">Bulk upload signatures</h3>
        <p class="text-xs text-gray-500 mb-2">Each file name must be the Eclectic ID, for example K22013.png. Check the list before uploading.</p>
        <div class="overflow-y-auto border border-gray-200 rounded-lg" style="max-height:50vh">
            <table class="w-full text-sm"><thead><tr class="border-b text-left text-xs text-gray-500"><th class="py-2 px-3">File</th><th class="px-3">Employee</th><th class="px-3">Result</th></tr></thead><tbody id="esRows"></tbody></table>
        </div>
        <label class="flex items-center gap-2 text-sm text-gray-800 mt-3 cursor-pointer"><input type="checkbox" id="esRmBg" checked> <span><b class="font-medium">Remove background</b> from every file. Already transparent images are not changed.</span></label>
        <div class="flex justify-end gap-2 mt-3">
            <button type="button" id="esCancel" class="px-3 py-2 text-sm border border-gray-300 rounded-lg">Close</button>
            <button type="button" id="esGo" class="px-3 py-2 text-sm font-semibold rounded-lg primary-gradient text-white disabled:opacity-40">Upload</button>
        </div>
    </div>
</div>
@endif

<script>
(function () {
    const base = @json(url('/master/signatures'));
    const CAN_UPLOAD = @json($canUpload), CAN_DELETE = @json($canDelete);
    const $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const headers = () => ({'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf()});
    async function send(path, body, json) {
        const h = headers(); if (json) h['Content-Type'] = 'application/json';
        const r = await fetch(base + path, {method: 'POST', headers: h, body: json ? JSON.stringify(body) : body});
        const j = await r.json().catch(() => ({}));
        // success wajib ada: sesi habis bisa dijawab halaman login dengan status 200.
        if (!r.ok || j.success !== true) throw new Error(tsHttpError(r.status, j));
        return j;
    }
    function form(id, file) { const fd = new FormData(); fd.append('employee_id', id); fd.append('signature', file, file.name); return fd; }

    let page = 1, rows = [], target = null, timer;
    async function load() {
        const p = new URLSearchParams({page});
        if ($('esQ').value.trim()) p.set('q', $('esQ').value.trim());
        if ($('esStatus').value) p.set('status', $('esStatus').value);
        const r = await fetch(base + '/list?' + p, {headers: headers()});
        if (!r.ok) { $('esBody').innerHTML = '<tr><td colspan="4" class="py-8 text-center text-red-600">Could not load the list. Try again.</td></tr>'; return; }
        const j = await r.json();
        rows = j.data;
        $('esSummary').textContent = `${j.summary.with} of ${j.summary.total} active employees have a signature, ${j.summary.without} without`;
        $('esCount').textContent = j.meta.total ? `Showing ${j.meta.from}-${j.meta.to} of ${j.meta.total}` : 'No employees';
        $('esPrev').disabled = j.meta.page <= 1; $('esNext').disabled = j.meta.page >= j.meta.last_page;
        $('esBody').innerHTML = rows.length ? rows.map((x, i) => `
            <tr class="border-b">
              <td class="py-2 px-3"><div class="font-medium text-gray-900">${esc(x.name)}</div><div class="text-xs text-gray-500">${esc(x.eci)}</div></td>
              <td class="px-3">${x.has_signature ? `<img src="${base}/image/${x.employee_id}?t=${Date.now()}" alt="Signature of ${esc(x.name)}" loading="lazy" class="h-10 object-contain" style="max-width:140px">` : '<span class="text-xs text-amber-700">No signature</span>'}</td>
              <td class="px-3 text-xs text-gray-500">${x.updated_at ? esc(x.updated_at) + (x.updated_by ? ' by ' + esc(x.updated_by) : '') : ''}</td>
              <td class="px-3 text-right whitespace-nowrap">
                ${CAN_UPLOAD ? `<button type="button" data-up="${i}" class="px-3 py-1 text-xs font-medium rounded-lg bg-blue-600 text-white">${x.has_signature ? 'Replace' : 'Upload'}</button>` : ''}
                ${CAN_DELETE && x.has_signature ? `<button type="button" data-del="${i}" class="px-3 py-1 text-xs font-medium rounded-lg border border-red-300 text-red-700">Remove</button>` : ''}
              </td>
            </tr>`).join('') : '<tr><td colspan="4" class="py-8 text-center text-gray-500">No employees match these filters.</td></tr>';
    }
    const refilter = () => { page = 1; load(); };
    $('esQ').addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(refilter, 300); });
    $('esStatus').addEventListener('change', refilter);
    $('esPrev').addEventListener('click', () => { page--; load(); });
    $('esNext').addEventListener('click', () => { page++; load(); });

    $('esBody').addEventListener('click', async ev => {
        const up = ev.target.closest('[data-up]'), del = ev.target.closest('[data-del]');
        if (up) { target = rows[+up.dataset.up]; $('esFile').click(); }
        if (del) {
            const x = rows[+del.dataset.del];
            if (!(await tsConfirm({title: 'Remove signature?', html: `<img src="${base}/image/${x.employee_id}?t=${Date.now()}" alt="Current signature" class="mx-auto mb-2 border border-gray-200 rounded-lg p-1" style="max-height:110px">${esc(x.name)} (${esc(x.eci)}) cannot sign until a new signature is added. Timesheets already signed are not changed.`, okText: 'Remove', danger: true, busyText: 'Removing...', action: () => { const fd = new FormData(); fd.append('employee_id', x.employee_id); return send('/delete', fd); }}))) return;
            tsToast('Signature removed');
            load();
        }
    });
    $('esFile').addEventListener('change', async ev => {
        const f = ev.target.files[0]; ev.target.value = '';
        if (!f || !target) return;
        const problem = tsSignatureFileError(f);
        if (problem) { tsToast(problem, 'error'); return; }
        const who = target;
        const saved = await sigPreview({file: f, title: who.has_signature ? 'Replace signature?' : 'Upload signature?', note: `File ${f.name} will be saved as the signature of ${who.name} (${who.eci}).`, okText: 'Upload', save: async options => {
            const fd = form(who.employee_id, f);
            Object.entries(options).forEach(([k, v]) => fd.append(k, v));
            await send('/upload', fd);
        }});
        if (!saved) return;
        tsToast('Signature saved');
        load();
    });

    if ($('esBulk')) {
        let queue = [], busy = false;
        document.body.appendChild($('esModal'));
        const close = () => { if (busy) return; $('esModal').classList.add('hidden'); $('esModal').classList.remove('flex'); };
        const result = (i, text, cls) => { const el = $('esRes' + i); el.textContent = text; el.className = 'text-xs ' + cls; };
        $('esBulk').addEventListener('click', () => $('esBulkFiles').click());
        $('esCancel').addEventListener('click', close);
        $('esBulkFiles').addEventListener('change', async ev => {
            const files = [...ev.target.files]; ev.target.value = '';
            if (!files.length) return;
            if (files.length > 200) { tsToast('Choose at most 200 files at once.', 'error'); return; }
            const eciOf = f => f.name.replace(/\.[^.]+$/, '').trim();
            let found;
            try { found = (await send('/match', {ecis: files.map(eciOf)}, true)).data; } catch (e) { tsToast(e.message, 'error'); return; }
            const map = Object.fromEntries(found.map(x => [x.eci.toUpperCase(), x]));
            const used = new Set();
            queue = files.map(f => {
                const x = map[eciOf(f).toUpperCase()];
                let problem = '';
                if (!x) problem = 'Eclectic ID not found';
                else if (!x.is_active) problem = 'Employee is not active';
                else if (!['image/png', 'image/jpeg'].includes(f.type)) problem = 'Not a PNG or JPG file';
                else if (f.size > 1024 * 1024) problem = 'Larger than 1 MB';
                else if (used.has(x.employee_id)) problem = 'Second file for the same employee';
                if (x && !problem) used.add(x.employee_id);
                return {file: f, emp: x, problem};
            });
            $('esRows').innerHTML = queue.map((q, i) => `<tr class="border-b"><td class="py-1.5 px-3">${esc(q.file.name)}</td><td class="px-3">${q.emp ? esc(q.emp.name) : ''}</td><td class="px-3"><span id="esRes${i}"></span></td></tr>`).join('');
            queue.forEach((q, i) => q.problem ? result(i, q.problem + ', skipped', 'text-red-600') : result(i, q.emp.has_signature ? 'Will replace' : 'New', q.emp.has_signature ? 'text-amber-700' : 'text-gray-600'));
            const ready = queue.filter(q => !q.problem).length;
            $('esGo').textContent = `Upload ${ready} file(s)`; $('esGo').disabled = !ready;
            $('esModal').classList.remove('hidden'); $('esModal').classList.add('flex');
        });
        $('esGo').addEventListener('click', async () => {
            busy = true; $('esGo').disabled = true; $('esCancel').disabled = true;
            let ok = 0, fail = 0;
            for (const [i, q] of queue.entries()) {
                if (q.problem) continue;
                result(i, 'Uploading...', 'text-gray-500');
                const fd = form(q.emp.employee_id, q.file);
                fd.append('remove_background', $('esRmBg').checked ? 1 : 0);
                try { await send('/bulk-upload', fd); ok++; result(i, 'Saved', 'text-green-700'); }
                catch (e) { fail++; result(i, e.message, 'text-red-600'); }
            }
            busy = false; $('esCancel').disabled = false;
            tsToast(`${ok} signature(s) saved` + (fail ? `, ${fail} failed` : ''), fail ? 'error' : undefined);
            load();
        });
    }
    load();
})();
</script>
@endsection
