{{--
    Dialog pratinjau sekaligus konfirmasi sebelum tanda tangan disimpan.
    Pakai: const saved = await sigPreview({file, title, note, okText, save: async options => {...}});
    options = {remove_background, sensitivity, background}. Dialog tetap terbuka berlabel "Saving..."
    sampai `save` selesai; bila `save` melempar galat, pesannya tampil dan pengguna bisa mencoba lagi.
    Hasil true = tersimpan, null = dibatalkan.

    Perhitungan hapus latar sama dengan ImageSanitizer::removeBackground(); bila satu diubah,
    ubah keduanya. Server menghitung ulang, jadi pratinjau tidak ikut dikirim.
--}}
@once
<div id="sigPrev" class="hidden fixed inset-0 bg-black/40 items-center justify-center p-4" style="z-index:85" role="dialog" aria-modal="true" aria-labelledby="sigPrevTitle">
    <div class="bg-white rounded-xl w-full max-w-2xl flex flex-col" style="max-height:92vh">
        <div class="px-5 pt-4">
            <h3 id="sigPrevTitle" class="font-bold text-gray-900"></h3>
            <p id="sigPrevNote" class="text-sm text-gray-600"></p>
        </div>
        <div class="px-5 py-3 overflow-y-auto space-y-3">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <p class="text-xs font-semibold text-gray-500 mb-1">Original</p>
                    <div class="border border-gray-200 rounded-lg flex items-center justify-center p-1" style="height:150px;background:#f9fafb">
                        <canvas id="sigPrevSrc" class="max-w-full max-h-full" aria-label="Original image"></canvas>
                    </div>
                </div>
                <div>
                    <p class="text-xs font-semibold text-gray-500 mb-1">Will be saved</p>
                    <div class="border border-gray-200 rounded-lg flex items-center justify-center p-1" style="height:150px;background-color:#fff;background-image:linear-gradient(45deg,#e5e7eb 25%,transparent 25%,transparent 75%,#e5e7eb 75%),linear-gradient(45deg,#e5e7eb 25%,transparent 25%,transparent 75%,#e5e7eb 75%);background-size:14px 14px;background-position:0 0,7px 7px">
                        <canvas id="sigPrevOut" class="max-w-full max-h-full" aria-label="Signature that will be saved"></canvas>
                    </div>
                </div>
            </div>
            <label class="flex items-center gap-2 text-sm text-gray-800 cursor-pointer"><input type="checkbox" id="sigPrevRm"> <span class="font-medium">Remove background</span></label>
            <div id="sigPrevTools" class="space-y-1">
                <div class="flex items-center justify-between text-xs text-gray-600"><label for="sigPrevSens" class="font-semibold">Sensitivity</label><span id="sigPrevSensVal"></span></div>
                <input type="range" id="sigPrevSens" min="0" max="100" class="w-full">
                <div class="flex items-center justify-between gap-2 text-xs text-gray-500">
                    <span>Click the original image to pick the background color.</span>
                    <button type="button" id="sigPrevAuto" class="hidden underline text-blue-700">Use automatic color</button>
                </div>
            </div>
            <p id="sigPrevMsg" class="text-xs" role="status"></p>
        </div>
        <div class="flex justify-end gap-2 px-5 py-3 border-t border-gray-100">
            <button type="button" id="sigPrevNo" class="px-3 py-2 rounded-lg border border-gray-300 text-sm">Cancel</button>
            <button type="button" id="sigPrevYes" class="px-3 py-2 rounded-lg text-white text-sm font-medium bg-blue-600 disabled:opacity-40"></button>
        </div>
    </div>
</div>
<script>
(function () {
    const $ = id => document.getElementById(id);
    const box = $('sigPrev'), cs = $('sigPrevSrc'), co = $('sigPrevOut');
    const gs = cs.getContext('2d', {willReadFrequently: true}), go = co.getContext('2d');
    // Di body supaya posisi "fixed" mengikuti layar, bukan kartu atau tab pemanggilnya.
    document.body.appendChild(box);
    let data = null, picked = null, transparent = false, finish = null, saver = null, busy = false, label = '';

    const median = a => a.sort((p, q) => p - q)[a.length >> 1];
    function edgeColor(d, w, h) {
        const r = [], g = [], b = [];
        const add = (x, y) => { if (x < 0 || y < 0 || x >= w || y >= h) return; const k = (y * w + x) * 4; r.push(d[k]); g.push(d[k + 1]); b.push(d[k + 2]); };
        for (let y = 0; y < h; y += 3) for (let x = 0; x < 6; x++) { add(x, y); add(w - 1 - x, y); }
        for (let x = 0; x < w; x += 3) for (let y = 0; y < 6; y++) { add(x, y); add(x, h - 1 - y); }
        return [median(r), median(g), median(b)];
    }

    function render() {
        const w = cs.width, h = cs.height, on = $('sigPrevRm').checked && !transparent;
        $('sigPrevTools').classList.toggle('hidden', !on);
        $('sigPrevSensVal').textContent = $('sigPrevSens').value;
        $('sigPrevAuto').classList.toggle('hidden', !picked);
        cs.style.cursor = on ? 'crosshair' : 'default';
        const out = go.createImageData(w, h), o = out.data, d = data.data;
        let message = transparent ? 'This image already has a transparent background, so it is saved as it is.'
            : 'The image is saved with its background.', bad = false;
        if (on) {
            const bg = picked || edgeColor(d, w, h);
            const hi = 20 + Number($('sigPrevSens').value) * 2, lo = hi * 0.35;
            let ink = 0;
            for (let k = 0; k < d.length; k += 4) {
                let t = (Math.max(Math.abs(d[k] - bg[0]), Math.abs(d[k + 1] - bg[1]), Math.abs(d[k + 2] - bg[2])) - lo) / (hi - lo);
                t = t < 0 ? 0 : t > 1 ? 1 : t;
                t = t * t * (3 - 2 * t);
                if (t <= 0.004) continue;
                for (let i = 0; i < 3; i++) o[k + i] = (d[k + i] - bg[i] * (1 - t)) / t;
                o[k + 3] = Math.round(t * 255);
                if (t > 0.5) ink++;
            }
            bad = ink < w * h * 0.002;
            message = bad ? 'Almost the whole image is erased. Lower the sensitivity or turn off Remove background.'
                : 'Check that no part of the signature is missing before saving.';
        } else {
            o.set(d);
        }
        go.putImageData(out, 0, 0);
        $('sigPrevMsg').textContent = message;
        $('sigPrevMsg').className = 'text-xs ' + (bad ? 'text-red-600' : 'text-gray-500');
        $('sigPrevYes').disabled = bad;
    }

    function lock(on) {
        busy = on;
        ['sigPrevYes', 'sigPrevNo', 'sigPrevSens', 'sigPrevAuto'].forEach(id => $(id).disabled = on);
        $('sigPrevRm').disabled = on || transparent;
        $('sigPrevYes').textContent = on ? 'Saving...' : label;
    }

    async function confirmSave() {
        if (busy) return;
        const options = {
            remove_background: $('sigPrevRm').checked && !transparent ? 1 : 0,
            sensitivity: Number($('sigPrevSens').value),
            background: picked ? picked.join(',') : '',
        };
        lock(true);
        $('sigPrevMsg').textContent = 'Saving your signature. Please wait...';
        $('sigPrevMsg').className = 'text-xs text-gray-600';
        try {
            await saver(options);
        } catch (err) {
            lock(false);
            $('sigPrevMsg').textContent = tsError(err);
            $('sigPrevMsg').className = 'text-xs text-red-600';
            tsToast(tsError(err), 'error');
            return;
        }
        lock(false);
        close(true);
    }

    function close(result) {
        if (busy) return; // selama menyimpan, dialog tidak bisa ditutup (termasuk lewat Escape)
        box.classList.add('hidden'); box.classList.remove('flex');
        const done = finish; finish = null; data = null;
        done?.(result);
    }

    $('sigPrevRm').addEventListener('change', render);
    $('sigPrevSens').addEventListener('input', render);
    $('sigPrevAuto').addEventListener('click', () => { picked = null; render(); });
    cs.addEventListener('click', e => {
        if (busy || transparent || !$('sigPrevRm').checked) return;
        const r = cs.getBoundingClientRect();
        const x = Math.min(cs.width - 1, Math.max(0, Math.floor((e.clientX - r.left) / r.width * cs.width)));
        const y = Math.min(cs.height - 1, Math.max(0, Math.floor((e.clientY - r.top) / r.height * cs.height)));
        const k = (y * cs.width + x) * 4;
        picked = [data.data[k], data.data[k + 1], data.data[k + 2]];
        render();
    });
    $('sigPrevNo').addEventListener('click', () => close(null));
    $('sigPrevYes').addEventListener('click', confirmSave);
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && finish) close(null); });

    window.sigPreview = function ({file, title, note = '', okText = 'Save signature', save}) {
        return new Promise(resolve => {
            const url = URL.createObjectURL(file), im = new Image();
            im.onerror = () => { URL.revokeObjectURL(url); tsToast('This file cannot be read as an image. Allowed: PNG or JPG, maximum 1 MB.', 'error'); resolve(null); };
            im.onload = () => {
                URL.revokeObjectURL(url);
                // Ukuran sama dengan yang disimpan server (maksimal 600x300, tidak diperbesar).
                const s = Math.min(1, 600 / im.width, 300 / im.height);
                const w = Math.max(1, Math.round(im.width * s)), h = Math.max(1, Math.round(im.height * s));
                cs.width = co.width = w; cs.height = co.height = h;
                gs.clearRect(0, 0, w, h);
                gs.drawImage(im, 0, 0, w, h);
                data = gs.getImageData(0, 0, w, h);
                let clear = 0;
                for (let k = 3; k < data.data.length; k += 4) if (data.data[k] < 250) clear++;
                transparent = clear > w * h * 0.05;
                picked = null; finish = resolve; saver = save; label = okText;
                $('sigPrevTitle').textContent = title;
                $('sigPrevNote').textContent = note;
                $('sigPrevYes').textContent = okText;
                $('sigPrevSens').value = 50;
                $('sigPrevRm').checked = !transparent;
                $('sigPrevRm').disabled = transparent;
                box.classList.remove('hidden'); box.classList.add('flex');
                render();
                $('sigPrevYes').focus();
            };
            im.src = url;
        });
    };
})();
</script>
@endonce
