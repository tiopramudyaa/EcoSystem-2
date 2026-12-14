{{--
    Kartu Signature di data karyawan (tab Basic Data), sama dengan tampilan di branch merge_z.
    Pemilik: gambar / unggah / hapus. Master > Employee: status saja, gambar dan hapus
    hanya untuk yang boleh mengubah Basic Data ($canManage).
--}}
@include('partials.ts-dialogs')
@php($adminUpload = !$isOwn && in_array('master.employee-signature.upload', collect($permSlugs ?? [])->all(), true))
<div class="border border-gray-200 rounded-xl p-4 mt-6 max-w-xl" id="mySig"
     data-upload="{{ $adminUpload ? url('/master/signatures/upload') : '' }}" data-employee="{{ (int) $signatureEmployeeId }}"
     data-url="{{ $isOwn ? url('/my-signature') : url('/master/employee/' . (int) $signatureEmployeeId . '/signature') }}">
    <h5 class="text-sm font-bold text-gray-900 mb-1">Signature</h5>
    <p class="text-xs text-gray-500 mb-3">
        @if($isOwn)
            Draw your signature or upload an image (PNG/JPG, maximum 1 MB). Administrators with access can also add or remove it.
        @elseif($adminUpload)
            You can upload this employee's signature image (PNG/JPG, maximum 1 MB). Signing a timesheet is still done by the employee.
        @else
            The owner adds or changes their signature. HR can remove it if it is wrong.
        @endif
    </p>
    <div class="flex items-center gap-4 flex-wrap">
        <div class="w-48 h-24 rounded-xl border border-gray-200 bg-white flex items-center justify-center overflow-hidden flex-shrink-0" style="background-image:linear-gradient(45deg,#f3f4f6 25%,transparent 25%,transparent 75%,#f3f4f6 75%),linear-gradient(45deg,#f3f4f6 25%,transparent 25%,transparent 75%,#f3f4f6 75%);background-size:12px 12px;background-position:0 0,6px 6px;">
            <img id="sigImg" alt="Signature" class="hidden max-w-full max-h-full object-contain">
            <span id="sigNone" class="text-xs text-gray-400 bg-white/80 px-2 rounded">No signature</span>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($isOwn)
                <button type="button" id="sigDraw" class="px-3 py-2 text-xs font-semibold rounded-lg primary-gradient text-white hover:opacity-90">Draw signature</button>
                <button type="button" id="sigUpload" class="px-3 py-2 text-xs font-semibold rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-50">Upload image</button>
                <input type="file" id="sigFile" accept="image/png,image/jpeg" class="hidden">
            @elseif($adminUpload)
                <button type="button" id="sigUpload" class="px-3 py-2 text-xs font-semibold rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-50">Upload image</button>
                <input type="file" id="sigFile" accept="image/png,image/jpeg" class="hidden">
            @endif
            @if($isOwn || $canManage)
                <button type="button" id="sigRemove" class="hidden px-3 py-2 text-xs font-semibold rounded-lg border border-red-300 text-red-700 hover:bg-red-50">Remove signature</button>
            @endif
        </div>
    </div>
    @if($isOwn)
    <div id="sigPad" class="hidden mt-3">
        <canvas id="sigCanvas" width="600" height="220" class="border border-gray-300 rounded-lg w-full bg-white" style="touch-action:none;cursor:crosshair" aria-label="Signature drawing area"></canvas>
        <div class="flex gap-2 mt-2">
            <button type="button" id="sigSaveDraw" class="px-3 py-1.5 text-xs font-semibold rounded-lg primary-gradient text-white">Save drawing</button>
            <button type="button" id="sigClear" class="px-3 py-1.5 text-xs rounded-lg border border-gray-300">Clear</button>
            <button type="button" id="sigCancel" class="px-3 py-1.5 text-xs rounded-lg border border-gray-300">Cancel</button>
        </div>
    </div>
    @endif
</div>
<script>
(function () {
    const box = document.getElementById('mySig'), base = box.dataset.url;
    const $ = id => document.getElementById(id);
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    async function call(path, body, url) {
        const r = await fetch(url || base + path, {method: 'POST', headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf()}, body});
        const j = await r.json().catch(() => ({}));
        if (!r.ok) throw new Error(j.message || 'Request failed (' + r.status + ')');
        return j;
    }
    async function refresh() {
        const r = await fetch(base, {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
        const j = r.ok ? await r.json() : {};
        const has = !!j.has_signature, canView = has && j.can_view !== false;
        $('sigImg').classList.toggle('hidden', !canView); $('sigNone').classList.toggle('hidden', canView); $('sigRemove')?.classList.toggle('hidden', !has);
        $('sigNone').textContent = has ? 'Signature on file' : 'No signature';
        if (canView) $('sigImg').src = base + '/image?t=' + Date.now();
    }
    async function upload(blob, name) {
        if (blob.size > 1024 * 1024) { tsToast('The image is too large. Maximum size is 1 MB.', 'error'); return false; }
        const replacing = !$('sigImg').classList.contains('hidden');
        if (!(await tsConfirm({title: box.dataset.upload ? 'Save this signature?' : replacing ? 'Replace your signature?' : 'Save your signature?', html: 'Timesheets you already signed keep the signature used at that time.', okText: 'Save signature'}))) return false;
        const fd = new FormData(); fd.append('signature', blob, name);
        if (box.dataset.upload) fd.append('employee_id', box.dataset.employee);
        try { await call('', fd, box.dataset.upload); await refresh(); tsToast('Signature saved'); return true; }
        catch (e) { tsToast(e.message, 'error'); return false; }
    }
    $('sigUpload')?.addEventListener('click', () => $('sigFile').click());
    $('sigFile')?.addEventListener('change', async ev => { const f = ev.target.files[0]; ev.target.value = ''; if (f) await upload(f, f.name); });
    $('sigRemove')?.addEventListener('click', async () => {
        if (!(await tsConfirm({title: 'Remove this signature?', html: 'The owner cannot sign until a new one is added. Timesheets already signed are not changed.', okText: 'Remove', danger: true}))) return;
        try { await call('/delete'); await refresh(); tsToast('Signature removed'); } catch (e) { tsToast(e.message, 'error'); }
    });

    const cv = $('sigCanvas');
    if (!cv) { refresh(); return; }
    const ctx = cv.getContext('2d');
    let drawing = false, used = false;
    const pos = e => { const r = cv.getBoundingClientRect(); return [(e.clientX - r.left) * cv.width / r.width, (e.clientY - r.top) * cv.height / r.height]; };
    const clear = () => { ctx.clearRect(0, 0, cv.width, cv.height); used = false; };
    cv.addEventListener('pointerdown', e => { drawing = true; cv.setPointerCapture(e.pointerId); ctx.lineWidth = 3; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#111'; ctx.beginPath(); ctx.moveTo(...pos(e)); });
    cv.addEventListener('pointermove', e => { if (!drawing) return; ctx.lineTo(...pos(e)); ctx.stroke(); used = true; });
    ['pointerup', 'pointercancel'].forEach(t => cv.addEventListener(t, () => drawing = false));
    $('sigDraw').addEventListener('click', () => { $('sigPad').classList.remove('hidden'); clear(); });
    $('sigClear').addEventListener('click', clear);
    $('sigCancel').addEventListener('click', () => $('sigPad').classList.add('hidden'));
    $('sigSaveDraw').addEventListener('click', () => {
        if (!used) { tsToast('Draw your signature first.', 'error'); return; }
        cv.toBlob(async b => { if (await upload(b, 'signature.png')) $('sigPad').classList.add('hidden'); }, 'image/png');
    });
    refresh();
})();
</script>
