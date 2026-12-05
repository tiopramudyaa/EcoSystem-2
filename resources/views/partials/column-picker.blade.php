{{-- Global column picker: pilih kolom yang tampil di tabel list, pribadi per karyawan.
     Usage:
       ColumnPicker.apply(tableEl, hiddenKeys)                       // sembunyikan kolom (tiap <th> punya data-col)
       ColumnPicker.open({ list: 'ticket', title: '...', onSave: (hiddenKeys) => ... })
     Disimpan lewat /list-columns/{list}. Template kolom bersifat personal saja (tidak ada Global). CSS berprefix .cp- dan berdiri sendiri (tidak bergantung
     pada kelas Tailwind yang ter-compile). z-index 9500: di atas header sticky dan sidebar, di bawah
     konfirmasi global (9990) dan panel dropdown kustom (9999). --}}
<style>
    #columnPickerModal { display: none; position: fixed; inset: 0; z-index: 9500; align-items: center; justify-content: center; padding: 16px;
        background: rgba(17, 24, 39, .55); -webkit-backdrop-filter: blur(3px); backdrop-filter: blur(3px); }
    #columnPickerModal.cp-open { display: flex; }
    #columnPickerModal .cp-card { background: #fff; width: 100%; max-width: 560px; max-height: calc(100vh - 32px); display: flex; flex-direction: column;
        border-radius: 16px; box-shadow: 0 25px 60px -12px rgba(0, 0, 0, .35); overflow: hidden; font-family: inherit; }
    #columnPickerModal .cp-head { display: flex; align-items: flex-start; gap: 12px; padding: 18px 22px; border-bottom: 1px solid #eef0f3; }
    #columnPickerModal .cp-icon { flex: none; width: 40px; height: 40px; border-radius: 10px; background: #fef2f2; color: #b91c1c; display: flex; align-items: center; justify-content: center; }
    #columnPickerModal .cp-title { margin: 0; font-size: 15px; font-weight: 700; color: #111827; line-height: 1.3; }
    #columnPickerModal .cp-sub { margin: 2px 0 0; font-size: 12px; color: #6b7280; line-height: 1.4; }
    #columnPickerModal .cp-x { margin-left: auto; flex: none; border: 0; background: transparent; color: #9ca3af; cursor: pointer; width: 30px; height: 30px; border-radius: 8px; display: flex; align-items: center; justify-content: center; }
    #columnPickerModal .cp-x:hover { background: #f3f4f6; color: #374151; }
    #columnPickerModal .cp-body { padding: 18px 22px; overflow-y: auto; display: flex; flex-direction: column; gap: 10px; }
    #columnPickerModal .cp-head-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
    #columnPickerModal .cp-label { font-size: 11px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: #6b7280; }
    #columnPickerModal .cp-pill { font-size: 11px; font-weight: 600; color: #b91c1c; background: #fef2f2; border-radius: 999px; padding: 3px 10px; margin-left: 6px; }
    #columnPickerModal .cp-links { font-size: 12px; display: flex; gap: 12px; }
    #columnPickerModal .cp-link { border: 0; background: none; padding: 0; color: #2563eb; cursor: pointer; font-size: 12px; font-weight: 600; }
    #columnPickerModal .cp-link:hover { text-decoration: underline; }
    #columnPickerModal .cp-input { width: 100%; height: 40px; border: 1px solid #d1d5db; border-radius: 10px; padding: 0 12px; font-size: 13px; color: #111827; background: #fff; outline: none; box-sizing: border-box; }
    #columnPickerModal .cp-input:focus { border-color: #b91c1c; box-shadow: 0 0 0 3px rgba(185, 28, 28, .12); }
    #columnPickerModal .cp-list { border: 1px solid #e5e7eb; border-radius: 12px; padding: 8px; background: #fafafa; max-height: 340px; overflow-y: auto; display: grid; grid-template-columns: 1fr 1fr; gap: 4px; }
    #columnPickerModal .cp-item { display: flex; align-items: center; gap: 9px; padding: 8px 10px; border-radius: 8px; background: #fff; border: 1px solid transparent; font-size: 13px; color: #374151; cursor: pointer; user-select: none; min-width: 0; }
    #columnPickerModal .cp-item:hover { border-color: #e5e7eb; }
    #columnPickerModal .cp-item.cp-on { background: #fef2f2; border-color: #fecaca; color: #7f1d1d; }
    #columnPickerModal .cp-item.cp-locked { cursor: default; opacity: .75; }
    #columnPickerModal .cp-item input { accent-color: #b91c1c; width: 15px; height: 15px; margin: 0; flex: none; cursor: pointer; }
    #columnPickerModal .cp-item.cp-locked input { cursor: default; }
    #columnPickerModal .cp-item span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    #columnPickerModal .cp-item small { margin-left: auto; flex: none; font-size: 10px; color: #9ca3af; }
    #columnPickerModal .cp-empty { grid-column: 1 / -1; text-align: center; padding: 18px 0; font-size: 12px; color: #9ca3af; }
    #columnPickerModal .cp-row { display: flex; gap: 8px; align-items: center; }
    #columnPickerModal .cp-row .se-wrap { flex: 1; min-width: 0; }
    #columnPickerModal .se-btn { height: 40px; border-radius: 10px; font-size: 13px; color: #111827; padding: 0 12px; }
    #columnPickerModal .se-btn:focus { box-shadow: 0 0 0 3px rgba(185, 28, 28, .15); }
    #columnPickerModal .se-label.is-placeholder { color: #111827; }
    #columnPickerModal .cp-btn-danger { color: #b91c1c; border-color: #fecaca; padding: 0 12px; }
    #columnPickerModal .cp-btn-danger:hover { background: #fef2f2; }
    #columnPickerModal .cp-save { background: #f9fafb; border: 1px solid #eef0f3; border-radius: 12px; padding: 14px; }
    #columnPickerModal .cp-hint { margin: 0; font-size: 12px; color: #6b7280; line-height: 1.45; }
    #columnPickerModal .cp-msg { min-height: 16px; margin: 0; font-size: 12px; font-weight: 600; color: #b91c1c; }
    #columnPickerModal .cp-msg.ok { color: #15803d; }
    #columnPickerModal .cp-foot { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 14px 22px; border-top: 1px solid #eef0f3; background: #fff; }
    #columnPickerModal .cp-foot-note { font-size: 12px; color: #6b7280; }
    #columnPickerModal .cp-actions { display: flex; gap: 8px; }
    #columnPickerModal .cp-btn { height: 40px; padding: 0 16px; border-radius: 10px; font-size: 13px; font-weight: 600; cursor: pointer; border: 1px solid #d1d5db; background: #fff; color: #374151; white-space: nowrap; }
    #columnPickerModal .cp-btn:hover { background: #f9fafb; }
    #columnPickerModal .cp-btn-primary { border: 0; color: #fff; padding: 0 22px; background: linear-gradient(135deg, rgb(var(--primary-dark-rgb, 153, 27, 27)), rgb(var(--primary-rgb, 220, 38, 38))); }
    #columnPickerModal .cp-btn-primary:hover { background: linear-gradient(135deg, rgb(var(--primary-dark-rgb, 153, 27, 27)), rgb(var(--primary-rgb, 220, 38, 38))); opacity: .9; }
    #columnPickerModal .cp-btn-primary[disabled] { opacity: .45; cursor: not-allowed; }
    #columnPickerModal .cp-hidden { display: none !important; }
    @media (max-width: 560px) {
        #columnPickerModal .cp-list { grid-template-columns: 1fr; }
        #columnPickerModal .cp-foot { flex-direction: column-reverse; align-items: stretch; }
        #columnPickerModal .cp-actions { justify-content: flex-end; }
    }
</style>

<div id="columnPickerModal" role="dialog" aria-modal="true" aria-labelledby="columnPickerTitle">
    <div class="cp-card">
        <div class="cp-head">
            <div class="cp-icon" aria-hidden="true">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16M15 4v16"/></svg>
            </div>
            <div>
                <h3 id="columnPickerTitle" class="cp-title">Columns</h3>
                <p class="cp-sub">Choose which columns appear in this list. Apply changes this list for your account only.</p>
            </div>
            <button type="button" id="columnPickerClose" class="cp-x" aria-label="Close">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </div>

        <div class="cp-body">
            <div>
                <label for="columnPickerTemplate" class="cp-label" style="display:block;margin-bottom:6px">Template</label>
                <div class="cp-row">
                    <select id="columnPickerTemplate"></select>
                    <button type="button" id="columnPickerDelete" class="cp-btn cp-btn-danger cp-hidden" title="Delete this template">Delete</button>
                </div>
            </div>
            <div class="cp-head-row">
                <span class="cp-label">Columns <span id="columnPickerCount" class="cp-pill"></span></span>
                <span class="cp-links">
                    <button type="button" id="columnPickerAll" class="cp-link">Select all</button>
                    <button type="button" id="columnPickerNone" class="cp-link">Unselect all</button>
                </span>
            </div>
            <input id="columnPickerSearch" type="text" class="cp-input" placeholder="Search columns" autocomplete="off">
            <div id="columnPickerList" class="cp-list"></div>
            <div class="cp-save">
                <label for="columnPickerName" class="cp-label" style="display:block;margin-bottom:6px">Save these columns as a template</label>
                <div class="cp-row">
                    <input id="columnPickerName" type="text" maxlength="80" placeholder="Template name" class="cp-input" autocomplete="off">
                    <button type="button" id="columnPickerSaveTpl" class="cp-btn">Save</button>
                </div>
                <p class="cp-hint" style="margin-top:6px">A template is only visible to you. Saving a template does not change the list; choose Apply for that.</p>
            </div>
            <p class="cp-hint">Filters you already set on a hidden column stay active. Clear them first if you do not want them to apply.</p>
            <p id="columnPickerMsg" class="cp-msg"></p>
        </div>

        <div class="cp-foot">
            <span id="columnPickerFootNote" class="cp-foot-note"></span>
            <div class="cp-actions">
                <button type="button" id="columnPickerCancel" class="cp-btn">Cancel</button>
                <button type="button" id="columnPickerSave" class="cp-btn cp-btn-primary">Apply</button>
            </div>
        </div>
    </div>
</div>

<script>
window.ColumnPicker = (function () {
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const $ = id => document.getElementById(id);

    let state = null; // { list, columns: [{key,label,locked}], templates: [{id,name,hidden}], current: [], onSave }

    /**
     * Sembunyikan kolom tabel berdasarkan key (atribut data-col di <th>). Memakai aturan CSS
     * :nth-child dari posisi header, jadi sel baris yang dirender ulang otomatis ikut tersembunyi.
     * Baris bertanda .lc-skip (mis. "No tickets found" dengan colspan) tidak disentuh.
     * Lebar minimum tabel dihitung ulang dari kolom yang tersisa.
     */
    function apply(table, hidden) {
        if (!table) return 0;
        if (!table.id) table.id = 'lc-table-' + Math.random().toString(36).slice(2, 8);
        const hide = new Set(hidden || []);
        const ths = Array.from(table.querySelectorAll('thead th[data-col]'));
        const rules = [];
        let shown = 0, total = 0;

        ths.forEach(th => {
            const w = parseInt(th.style.minWidth, 10) || 100;
            total += w;
            if (hide.has(th.dataset.col)) {
                const n = th.cellIndex + 1;
                rules.push('#' + table.id + ' thead th:nth-child(' + n + '),#' + table.id + ' tbody tr:not(.lc-skip) td:nth-child(' + n + '){display:none !important}');
            } else {
                shown += w;
            }
        });

        const styleId = 'lc-style-' + table.id;
        let style = document.getElementById(styleId);
        if (!style) {
            style = document.createElement('style');
            style.id = styleId;
            document.head.appendChild(style);
        }
        style.textContent = rules.join('\n');

        // Lebar minimum tabel diskalakan sebanding dengan kolom yang tersisa (angka aslinya
        // memang lebih kecil dari jumlah lebar kolom, jadi dihitung proporsional, bukan dijumlah).
        if (table.dataset.lcBaseMinWidth === undefined) table.dataset.lcBaseMinWidth = table.style.minWidth || '';
        const base = parseInt(table.dataset.lcBaseMinWidth, 10);
        table.style.minWidth = !rules.length || !base || !total
            ? table.dataset.lcBaseMinWidth
            : Math.max(Math.round(base * shown / total), 600) + 'px';

        return ths.length - rules.length;
    }

    /** Jumlah kolom header yang sedang terlihat (untuk colspan baris kosong). */
    function visibleCount(table) {
        if (!table) return 0;
        return Array.from(table.querySelectorAll('thead th')).filter(th => getComputedStyle(th).display !== 'none').length;
    }

    function say(text, ok) {
        const el = $('columnPickerMsg');
        el.textContent = text || '';
        el.className = 'cp-msg' + (ok ? ' ok' : '');
    }

    function show(on) {
        $('columnPickerModal').classList.toggle('cp-open', on);
        if (on) { try { $('columnPickerSave').focus(); } catch (e) {} }
    }

    function boxes() { return Array.from($('columnPickerList').querySelectorAll('input[type=checkbox]')); }
    function shownKeys() { return boxes().filter(b => b.checked).map(b => b.value); }
    function hiddenKeys() { return boxes().filter(b => !b.checked && !b.disabled).map(b => b.value); }

    function refresh() {
        const n = shownKeys().length, total = state ? state.columns.length : 0;
        $('columnPickerCount').textContent = n + ' of ' + total + ' shown';
        $('columnPickerFootNote').textContent = n === total && total > 0 ? 'Standard view (all columns)' : (total - n) + ' column' + (total - n === 1 ? '' : 's') + ' hidden';
        $('columnPickerList').querySelectorAll('.cp-item').forEach(l => l.classList.toggle('cp-on', l.querySelector('input').checked));
    }

    function applySearch() {
        const q = $('columnPickerSearch').value.trim().toLowerCase();
        let visible = 0;
        $('columnPickerList').querySelectorAll('.cp-item').forEach(l => {
            const match = !q || l.textContent.toLowerCase().includes(q);
            l.classList.toggle('cp-hidden', !match);
            if (match) visible++;
        });
        let empty = $('columnPickerList').querySelector('.cp-empty');
        if (!visible) {
            if (!empty) {
                empty = document.createElement('div');
                empty.className = 'cp-empty';
                empty.textContent = 'No column matches your search.';
                $('columnPickerList').appendChild(empty);
            }
        } else if (empty) { empty.remove(); }
    }

    const STANDARD = '', CURRENT = '__current';

    function sameSet(a, b) {
        return a.length === b.length && a.every(x => b.includes(x));
    }

    function currentTemplate() {
        const v = $('columnPickerTemplate').value;
        return state.templates.find(t => String(t.id) === v) || null;
    }

    /** Isi dropdown template; selected: id template, STANDARD, atau CURRENT. */
    function renderTemplates(selected) {
        const sel = $('columnPickerTemplate');
        sel.replaceChildren();
        const add = (value, text) => { const o = document.createElement('option'); o.value = value; o.textContent = text; sel.appendChild(o); };
        add(STANDARD, 'Standard view (all columns)');
        if (state.current.length && !state.templates.some(t => sameSet(t.hidden, state.current))) {
            add(CURRENT, 'Current view (not saved as a template)');
        }
        state.templates.forEach(t => add(String(t.id), t.name));
        sel.value = String(selected);
        if (sel.value !== String(selected)) sel.value = STANDARD;
        applyTemplate(false);
    }

    /** Pilihan dropdown berubah: centang kolom sesuai template. */
    function applyTemplate(fromUser) {
        const v = $('columnPickerTemplate').value;
        const t = currentTemplate();
        const hidden = t ? t.hidden : (v === CURRENT ? state.current : []);
        const hide = new Set(hidden);
        boxes().forEach(b => { if (!b.disabled) b.checked = !hide.has(b.value); });
        $('columnPickerDelete').classList.toggle('cp-hidden', !t);
        if (t) { $('columnPickerName').value = t.name; }
        else if (fromUser) { $('columnPickerName').value = ''; }
        refresh();
        say('');
    }

    function render(hidden) {
        const hide = new Set(hidden);
        const list = $('columnPickerList');
        list.replaceChildren();
        state.columns.forEach(col => {
            const label = document.createElement('label');
            label.className = 'cp-item' + (col.locked ? ' cp-locked' : '');
            const cb = document.createElement('input');
            cb.type = 'checkbox';
            cb.value = col.key;
            cb.checked = col.locked || !hide.has(col.key);
            cb.disabled = !!col.locked;
            cb.addEventListener('change', refresh);
            const span = document.createElement('span');
            span.textContent = col.label;
            span.title = col.label;
            label.append(cb, span);
            if (col.locked) {
                const tag = document.createElement('small');
                tag.textContent = 'Always shown';
                label.appendChild(tag);
            }
            list.appendChild(label);
        });
        $('columnPickerSearch').value = '';
        refresh();
    }

    async function api(url, body) {
        const res = await fetch(url, {
            method: body ? 'POST' : 'GET',
            headers: Object.assign({ 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() }, body ? { 'Content-Type': 'application/json' } : {}),
            credentials: 'same-origin',
            body: body ? JSON.stringify(body) : undefined,
        });
        let data = {};
        try { data = await res.json(); } catch (e) {}
        if (!res.ok || data.success === false) throw new Error(data.message || 'Request failed');
        return data;
    }

    async function saveTemplate() {
        const name = $('columnPickerName').value.trim();
        const hidden = hiddenKeys();
        if (!name) { say('Enter a template name.'); return; }
        if (!hidden.length) { say('Hide at least one column to save a template. Use Standard view to show every column.'); return; }
        try {
            const data = await api('/list-columns/' + encodeURIComponent(state.list) + '/templates', { name, hidden });
            const t = data.template;
            const i = state.templates.findIndex(x => x.id === t.id);
            if (i >= 0) state.templates[i] = t; else state.templates.push(t);
            state.templates.sort((a, b) => a.name.localeCompare(b.name));
            renderTemplates(t.id);
            say('Template saved. Choose Apply to use it on the list.', true);
        } catch (e) { say(e.message); }
    }

    async function removeTemplate() {
        const t = currentTemplate();
        if (!t) return;
        // Konfirmasi global punya z-index lebih rendah, jadi sembunyikan jendela ini sebentar.
        show(false);
        const ok = typeof showConfirm === 'function'
            ? await showConfirm('Delete template "' + t.name + '"?', 'Delete template', 'danger')
            : true;
        show(true);
        if (!ok) return;
        try {
            await api('/list-columns/template/' + t.id + '/delete', {});
            state.templates = state.templates.filter(x => x.id !== t.id);
            renderTemplates(STANDARD);
            $('columnPickerName').value = '';
            say('Template deleted.', true);
        } catch (e) { say(e.message); }
    }

    async function save() {
        const hidden = hiddenKeys();
        $('columnPickerSave').disabled = true;
        try {
            const data = await api('/list-columns/' + encodeURIComponent(state.list), { hidden });
            const cb = state.onSave;
            show(false);
            if (typeof cb === 'function') cb(data.hidden || []);
        } catch (e) {
            say('Could not save: ' + e.message);
        } finally {
            $('columnPickerSave').disabled = false;
        }
    }

    async function open(opts) {
        state = { list: opts.list, columns: [], templates: [], current: [], onSave: opts.onSave };
        $('columnPickerTitle').textContent = opts.title || 'Columns';
        $('columnPickerList').replaceChildren();
        $('columnPickerCount').textContent = '';
        $('columnPickerFootNote').textContent = '';
        $('columnPickerSave').disabled = true;
        say('Loading columns...', true);
        show(true);
        try {
            const data = await api('/list-columns/' + encodeURIComponent(opts.list));
            state.columns = data.columns;
            state.templates = data.templates || [];
            state.current = data.hidden || [];
            render(state.current);
            // Pilih template yang cocok dengan tampilan sekarang (kalau ada).
            const match = state.templates.find(t => sameSet(t.hidden, state.current));
            renderTemplates(match ? match.id : (state.current.length ? CURRENT : STANDARD));
            $('columnPickerName').value = match ? match.name : '';
            $('columnPickerSave').disabled = false;
            say('');
        } catch (e) {
            say('Could not load columns: ' + e.message);
        }
    }

    function init() {
        $('columnPickerClose').addEventListener('click', () => show(false));
        $('columnPickerCancel').addEventListener('click', () => show(false));
        $('columnPickerModal').addEventListener('mousedown', e => { if (e.target.id === 'columnPickerModal') show(false); });
        document.addEventListener('keydown', e => {
            if (e.key !== 'Escape' || !$('columnPickerModal').classList.contains('cp-open')) return;
            if (document.querySelector('.se-wrap.is-open')) return;   // Esc menutup dropdown dulu
            show(false);
        }, true);
        $('columnPickerAll').addEventListener('click', () => { boxes().forEach(b => { b.checked = true; }); refresh(); });
        $('columnPickerNone').addEventListener('click', () => { boxes().forEach(b => { if (!b.disabled) b.checked = false; }); refresh(); });
        $('columnPickerSearch').addEventListener('input', applySearch);
        $('columnPickerSave').addEventListener('click', save);
        $('columnPickerSaveTpl').addEventListener('click', saveTemplate);
        $('columnPickerDelete').addEventListener('click', removeTemplate);
        $('columnPickerTemplate').addEventListener('change', () => applyTemplate(true));
        $('columnPickerName').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); saveTemplate(); } });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();

    return { open, apply, visibleCount };
})();
</script>
