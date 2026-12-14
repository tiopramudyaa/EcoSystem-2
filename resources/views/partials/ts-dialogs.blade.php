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
window.tsConfirm = function ({title, html, okText = 'Confirm', danger = false}) {
    return new Promise(resolve => {
        const box = document.getElementById('dlgBox'), yes = document.getElementById('dlgYes'), no = document.getElementById('dlgNo');
        document.getElementById('dlgTitle').textContent = title;
        document.getElementById('dlgBody').innerHTML = html;
        yes.textContent = okText;
        yes.className = 'px-3 py-2 rounded-lg text-white text-sm font-medium ' + (danger ? 'bg-red-600' : 'bg-blue-600');
        box.classList.remove('hidden'); yes.focus();
        const done = v => { box.classList.add('hidden'); yes.onclick = no.onclick = null; resolve(v); };
        yes.onclick = () => done(true); no.onclick = () => done(false);
    });
};
window.tsToast = function (msg, type) {
    const t = document.getElementById('dlgToast');
    t.textContent = msg;
    t.className = 'fixed bottom-6 right-6 z-[90] px-4 py-2.5 rounded-lg text-white text-sm shadow-lg max-w-md ' + (type === 'error' ? 'bg-red-700' : 'bg-green-700');
    clearTimeout(window.tsToast.h);
    window.tsToast.h = setTimeout(() => t.classList.add('hidden'), type === 'error' ? 6000 : 3500);
};
</script>
@endonce
