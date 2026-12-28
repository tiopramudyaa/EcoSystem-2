@once
<div id="dlgBox" class="hidden fixed inset-0 z-[80] bg-black/40 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="dlgTitle">
    <div class="bg-white rounded-xl p-5 w-full max-w-md space-y-3">
        <h3 class="font-bold text-gray-900" id="dlgTitle"></h3>
        <div class="text-sm text-gray-700" id="dlgBody"></div>
        <div class="flex justify-end gap-2">
            <button type="button" id="dlgNo" class="px-3 py-2 rounded-lg border border-gray-300 text-sm">Cancel</button>
            <button type="button" id="dlgYes" class="px-3 py-2 rounded-lg text-white text-sm font-medium bg-blue-600">Confirm</button>
        </div>
    </div>
</div>
<div id="dlgToast" class="hidden fixed bottom-6 right-6 z-[90] px-4 py-2.5 rounded-lg text-white text-sm shadow-lg max-w-md" role="status" aria-live="polite"></div>
<script>
// Di body supaya dialog dan notifikasi mengikuti layar, bukan kartu atau tab pemanggilnya.
document.body.append(document.getElementById('dlgBox'), document.getElementById('dlgToast'));
// Dengan `action`, dialog tetap terbuka (tombol terkunci, berlabel `busyText`) sampai server menjawab.
window.tsError = err => err instanceof TypeError ? 'Could not reach the server. Check your connection and try again.' : err.message;
// Pesan untuk jawaban gagal; "Server Error" dan sejenisnya diganti kalimat yang bisa ditindaklanjuti.
window.tsHttpError = (status, body) => {
    const known = {
        413: 'The file is too large for the server. Maximum size is 1 MB.',
        419: 'Your session has expired. Reload the page and sign in again.',
        429: 'Too many attempts. Wait one minute and try again.',
    }[status];
    if (known) return known;
    if (status >= 500) return 'The server could not process the request (error ' + status + '). Nothing was saved. Try again, or contact your administrator.';
    return body.message || Object.values(body.errors || {}).flat()[0]
        || (status < 300 ? 'Your session may have ended. Reload the page and sign in again.' : 'Request failed (error ' + status + ').');
};
// Alasan berkas ditolak sebelum dikirim; string kosong berarti boleh. Sama dengan aturan server.
window.tsSignatureFileError = file => {
    if (!['image/png', 'image/jpeg'].includes(file.type)) return `"${file.name}" is not a PNG or JPG image. Allowed: PNG or JPG, maximum 1 MB.`;
    if (file.size > 1024 * 1024) return `"${file.name}" is ${(file.size / 1024 / 1024).toFixed(2)} MB. Maximum size is 1 MB.`;
    return '';
};
window.tsConfirm = function ({title, html, okText = 'Confirm', danger = false, action = null, busyText = 'Please wait...'}) {
    return new Promise(resolve => {
        const box = document.getElementById('dlgBox'), yes = document.getElementById('dlgYes'), no = document.getElementById('dlgNo');
        document.getElementById('dlgTitle').textContent = title;
        document.getElementById('dlgBody').innerHTML = html;
        yes.textContent = okText;
        yes.className = 'px-3 py-2 rounded-lg text-white text-sm font-medium ' + (danger ? 'bg-red-600' : 'bg-blue-600');
        box.classList.remove('hidden'); yes.focus();
        const lock = on => { yes.disabled = no.disabled = on; yes.classList.toggle('opacity-60', on); };
        const done = v => { box.classList.add('hidden'); lock(false); yes.onclick = no.onclick = null; resolve(v); };
        no.onclick = () => done(false);
        yes.onclick = async () => {
            if (!action) return done(true);
            lock(true); yes.textContent = busyText;
            try { await action(); done(true); } catch (err) { tsToast(tsError(err), 'error'); done(false); }
        };
    });
};
window.tsToast = function (msg, type) {
    // Pakai notifikasi dashboard (kanan atas) seperti fitur lain; pesan di-escape karena dipasang sebagai HTML.
    if (typeof showToast === 'function') {
        const safe = String(msg).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        return showToast(safe, type === 'error' ? 'error' : 'success', type === 'error' ? 6000 : 4000);
    }
    const t = document.getElementById('dlgToast');
    t.textContent = msg;
    t.className = 'fixed bottom-6 right-6 z-[90] px-4 py-2.5 rounded-lg text-white text-sm shadow-lg max-w-md ' + (type === 'error' ? 'bg-red-700' : 'bg-green-700');
    clearTimeout(window.tsToast.h);
    window.tsToast.h = setTimeout(() => t.classList.add('hidden'), type === 'error' ? 6000 : 3500);
};
</script>
@endonce
