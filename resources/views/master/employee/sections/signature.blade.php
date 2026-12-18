{{--
    Kartu Signature di data karyawan (tab Basic Data), sama dengan tampilan di branch merge_z.
    Pemilik: gambar / unggah / hapus di halaman My Signature; di My Profile ($viewOnly) hanya melihat. Master > Employee: status saja, gambar dan hapus
    hanya untuk yang boleh mengubah Basic Data ($canManage).
--}}
@if(!$isOwn || in_array('my-profile.section.basic_data.signature.view', collect($permSlugs ?? [])->all(), true))
@include('partials.ts-dialogs')
@include('partials.signature-preview')
@php($viewOnly = $viewOnly ?? false)
@php($editOwn = $isOwn && !$viewOnly)
@php($own = fn (string $action) => in_array('my-profile.section.basic_data.signature.' . $action, collect($permSlugs ?? [])->all(), true))
@php($adminUpload = !$isOwn && in_array('master.employee-signature.upload', collect($permSlugs ?? [])->all(), true))
<div class="border border-gray-200 rounded-xl p-4 mt-6 max-w-xl" id="mySig"
     data-upload="{{ $adminUpload ? url('/master/signatures/upload') : '' }}" data-employee="{{ (int) $signatureEmployeeId }}"
     data-create="{{ $editOwn && $own('create') ? 1 : 0 }}" data-update="{{ $editOwn && $own('update') ? 1 : 0 }}"
     data-url="{{ $isOwn ? url('/my-signature') : url('/master/employee/' . (int) $signatureEmployeeId . '/signature') }}">
    <h5 class="text-sm font-bold text-gray-900 mb-1">Signature</h5>
    <p class="text-xs text-gray-500 mb-3">
        @if($isOwn && $viewOnly)
            This is the signature used on your timesheets. It is view only here.
        @elseif($isOwn)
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
            @if($isOwn && $viewOnly)
                @if($own('create') || $own('update') || $own('delete'))
                    <a href="{{ route('my-signature.page') }}" class="px-3 py-2 text-xs font-semibold rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-50">Manage signature</a>
                @endif
            @elseif($editOwn && ($own('create') || $own('update')))
                <button type="button" id="sigDraw" class="px-3 py-2 text-xs font-semibold rounded-lg primary-gradient text-white hover:opacity-90">Draw signature</button>
                <button type="button" id="sigUpload" class="px-3 py-2 text-xs font-semibold rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-50">Upload image</button>
                <input type="file" id="sigFile" accept="image/png,image/jpeg" class="hidden">
            @elseif($adminUpload)
                <button type="button" id="sigUpload" class="px-3 py-2 text-xs font-semibold rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-50">Upload image</button>
                <input type="file" id="sigFile" accept="image/png,image/jpeg" class="hidden">
            @endif
            @if(($editOwn && $own('delete')) || (!$isOwn && $canManage))
                <button type="button" id="sigRemove" class="hidden px-3 py-2 text-xs font-semibold rounded-lg border border-red-300 text-red-700 hover:bg-red-50">Remove signature</button>
            @endif
        </div>
    </div>
    @if($editOwn && ($own('create') || $own('update')))
    <div id="sigPad" class="hidden fixed inset-0 bg-black/40 items-center justify-center p-4" style="z-index:70" role="dialog" aria-modal="true" aria-labelledby="sigPadTitle">
        <div class="bg-white rounded-xl p-5 w-full max-w-2xl" style="max-height:92vh;overflow-y:auto">
        <h3 id="sigPadTitle" class="font-bold text-gray-900 mb-2">Draw signature</h3>
        <canvas id="sigCanvas" width="600" height="220" class="border border-gray-300 rounded-lg w-full bg-white" style="touch-action:none;cursor:crosshair" aria-label="Signature drawing area"></canvas>
        <div class="flex justify-end gap-2 mt-3">
            <button type="button" id="sigClear" class="mr-auto px-3 py-2 text-sm rounded-lg border border-gray-300">Clear</button>
            <button type="button" id="sigCancel" class="px-3 py-2 text-sm rounded-lg border border-gray-300">Cancel</button>
            <button type="button" id="sigSaveDraw" class="px-3 py-2 text-sm font-semibold rounded-lg primary-gradient text-white">Save drawing</button>
        </div>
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
        // success wajib ada: sesi habis bisa dijawab halaman login dengan status 200.
        if (!r.ok || j.success !== true) throw new Error(tsHttpError(r.status, j));
        return j;
    }
    async function refresh() {
        const r = await fetch(base, {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
        const j = r.ok ? await r.json() : {};
        const has = !!j.has_signature, canView = has && j.can_view !== false;
        $('sigImg').classList.toggle('hidden', !canView); $('sigNone').classList.toggle('hidden', canView); $('sigRemove')?.classList.toggle('hidden', !has);
        $('sigNone').textContent = has ? 'Signature on file' : 'No signature';
        if (box.dataset.url.endsWith('/my-signature')) {
            const may = box.dataset[has ? 'update' : 'create'] === '1';
            [$('sigDraw'), $('sigUpload')].forEach(b => b?.classList.toggle('hidden', !may));
        }
        if (canView) $('sigImg').src = base + '/image?t=' + Date.now();
    }
    async function upload(blob, name) {
        const problem = tsSignatureFileError(new File([blob], name, {type: blob.type}));
        if (problem) { tsToast(problem, 'error'); return false; }
        const replacing = !$('sigImg').classList.contains('hidden');
        const saved = await sigPreview({file: blob, title: box.dataset.upload ? 'Save this signature?' : replacing ? 'Replace your signature?' : 'Save your signature?', note: 'Timesheets you already signed keep the signature used at that time.', save: async options => {
            const fd = new FormData(); fd.append('signature', blob, name);
            Object.entries(options).forEach(([k, v]) => fd.append(k, v));
            if (box.dataset.upload) fd.append('employee_id', box.dataset.employee);
            await call('', fd, box.dataset.upload);
        }});
        if (!saved) return false;
        tsToast('Signature saved');
        refresh().catch(() => tsToast('Saved. Reload the page to see the new image.', 'error'));
        return true;
    }
    $('sigUpload')?.addEventListener('click', () => $('sigFile').click());
    $('sigFile')?.addEventListener('change', async ev => { const f = ev.target.files[0]; ev.target.value = ''; if (f) await upload(f, f.name); });
    $('sigRemove')?.addEventListener('click', async () => {
        const current = $('sigImg').classList.contains('hidden') ? '' : `<img src="${$('sigImg').src}" alt="Current signature" class="mx-auto mb-2 border border-gray-200 rounded-lg p-1" style="max-height:110px">`;
        if (!(await tsConfirm({title: 'Remove this signature?', html: current + 'The owner cannot sign until a new one is added. Timesheets already signed are not changed.', okText: 'Remove', danger: true, busyText: 'Removing...', action: () => call('/delete')}))) return;
        tsToast('Signature removed');
        refresh().catch(() => tsToast('Removed. Reload the page to update the card.', 'error'));
    });

    const cv = $('sigCanvas');
    if (!cv) { refresh(); return; }
    const ctx = cv.getContext('2d'), pad = $('sigPad');
    document.body.appendChild(pad);
    const showPad = on => { pad.classList.toggle('hidden', !on); pad.classList.toggle('flex', on); };
    let drawing = false, used = false;
    const pos = e => { const r = cv.getBoundingClientRect(); return [(e.clientX - r.left) * cv.width / r.width, (e.clientY - r.top) * cv.height / r.height]; };
    const clear = () => { ctx.clearRect(0, 0, cv.width, cv.height); used = false; };
    cv.addEventListener('pointerdown', e => { drawing = true; cv.setPointerCapture(e.pointerId); ctx.lineWidth = 3; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#111'; ctx.beginPath(); ctx.moveTo(...pos(e)); });
    cv.addEventListener('pointermove', e => { if (!drawing) return; ctx.lineTo(...pos(e)); ctx.stroke(); used = true; });
    ['pointerup', 'pointercancel'].forEach(t => cv.addEventListener(t, () => drawing = false));
    $('sigDraw').addEventListener('click', () => { showPad(true); clear(); });
    $('sigClear').addEventListener('click', clear);
    $('sigCancel').addEventListener('click', () => showPad(false));
    $('sigSaveDraw').addEventListener('click', () => {
        if (!used) { tsToast('Draw your signature first.', 'error'); return; }
        cv.toBlob(async b => { if (await upload(b, 'signature.png')) showPad(false); }, 'image/png');
    });
    refresh();
})();
</script>
@endif
