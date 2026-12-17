{{-- Tab Menu Settings: status tampil per menu. Data satu payload JSON ($payload), disaring dan digambar di browser.
     CSS memakai awalan .mm- (scoped) karena tailwind-v3.css adalah berkas hasil build yang tidak memuat kelas baru. --}}
<style>
    .mm-root { --mm-line: rgba(127, 127, 127, .24); --mm-soft: rgba(127, 127, 127, .09); --mm-soft2: rgba(127, 127, 127, .16);
        --mm-green: #15803d; --mm-amber: #b45309; --mm-red: #b91c1c; --mm-accent: rgb(var(--primary-rgb, 153, 27, 27)); }
    .mm-root .mm-card { background: var(--card-bg, #fff); border: 1px solid var(--mm-line); border-radius: .75rem; box-shadow: 0 1px 2px rgba(0, 0, 0, .04); }
    .mm-root .mm-muted { opacity: .62; }
    .mm-root .mm-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
    .mm-root button, .mm-root select, .mm-root input { font: inherit; color: inherit; }
    .mm-root button { cursor: pointer; }
    .mm-root :focus-visible { outline: 2px solid var(--mm-accent); outline-offset: 2px; }
    .mm-sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }

    /* Toolbar */
    .mm-toolbar { padding: 1rem; display: flex; flex-direction: column; gap: .75rem; }
    .mm-search { position: relative; width: 100%; }
    .mm-search .mm-ico { position: absolute; left: .85rem; top: 50%; transform: translateY(-50%); font-size: .8rem; opacity: .5; pointer-events: none; }
    .mm-search input { width: 100%; box-sizing: border-box; padding: .6rem 4.2rem .6rem 2.4rem; border: 1px solid var(--mm-line); border-radius: .6rem; background: transparent; font-size: .9rem; }
    .mm-search input:focus { border-color: var(--mm-accent); box-shadow: 0 0 0 3px rgba(var(--primary-rgb, 153, 27, 27), .15); outline: none; }
    .mm-search .mm-clear { position: absolute; right: 2.4rem; top: 50%; transform: translateY(-50%); border: 0; background: var(--mm-soft2); border-radius: 999px; width: 1.4rem; height: 1.4rem; font-size: .65rem; display: none; align-items: center; justify-content: center; }
    .mm-search .mm-clear.is-on { display: inline-flex; }
    .mm-search kbd { position: absolute; right: .7rem; top: 50%; transform: translateY(-50%); font-size: .68rem; padding: .05rem .38rem; border: 1px solid var(--mm-line); border-radius: .3rem; opacity: .6; }
    .mm-filters { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .75rem; }
    .mm-chips, .mm-typeseg { display: inline-flex; flex-wrap: wrap; gap: .3rem; }
    .mm-chip { border: 1px solid var(--mm-line); background: transparent; border-radius: 999px; padding: .28rem .7rem; font-size: .78rem; display: inline-flex; align-items: center; gap: .4rem; transition: background .15s, border-color .15s; }
    .mm-chip:hover { background: var(--mm-soft); }
    .mm-chip[aria-pressed="true"] { background: var(--mm-accent); border-color: var(--mm-accent); color: #fff; }
    .mm-chip .mm-count { font-size: .68rem; padding: 0 .38rem; border-radius: 999px; background: var(--mm-soft2); font-variant-numeric: tabular-nums; }
    .mm-chip[aria-pressed="true"] .mm-count { background: rgba(255, 255, 255, .25); }
    .mm-select { border: 1px solid var(--mm-line); background: var(--card-bg, #fff); border-radius: .5rem; padding: .32rem .6rem; font-size: .8rem; max-width: 14rem; }
    .mm-toggle { border: 1px solid var(--mm-line); background: transparent; border-radius: .5rem; padding: .32rem .7rem; font-size: .78rem; display: inline-flex; align-items: center; gap: .4rem; }
    .mm-toggle[aria-pressed="true"] { background: var(--mm-soft2); border-color: var(--mm-accent); }
    .mm-flabel { font-size: .68rem; text-transform: uppercase; letter-spacing: .04em; opacity: .55; }
    .mm-summary { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .9rem; font-size: .78rem; }
    .mm-link { border: 0; background: none; padding: 0; text-decoration: underline; font-size: inherit; color: var(--mm-accent); }
    .mm-spacer { flex: 1 1 auto; }
    .mm-btn { border: 1px solid var(--mm-line); background: transparent; border-radius: .5rem; padding: .35rem .75rem; font-size: .78rem; display: inline-flex; align-items: center; gap: .4rem; }
    .mm-btn:hover { background: var(--mm-soft); }
    .mm-btn-primary { background: var(--mm-accent); border-color: var(--mm-accent); color: #fff; font-weight: 600; }
    .mm-btn-primary:hover { background: var(--mm-accent); opacity: .9; }
    .mm-btn[disabled] { opacity: .5; cursor: not-allowed; }

    /* Daftar */
    .mm-list { padding: .5rem; }
    .mm-list[aria-busy="true"] { opacity: .55; pointer-events: none; }
    .mm-sec { border: 1px solid var(--mm-line); border-radius: .65rem; margin-bottom: .5rem; overflow: hidden; }
    .mm-sec-head { display: flex; align-items: center; gap: .6rem; padding: .5rem .75rem; background: var(--mm-soft); flex-wrap: wrap; }
    .mm-sec-toggle { flex: 1 1 14rem; min-width: 0; display: flex; align-items: center; gap: .6rem; border: 0; background: none; text-align: left; padding: .15rem 0; }
    .mm-chev { font-size: .7rem; width: 1rem; text-align: center; transition: transform .15s; }
    .mm-sec.is-open .mm-chev { transform: rotate(90deg); }
    .mm-sec-name { font-weight: 600; font-size: .9rem; }
    .mm-sec-slug { font-size: .7rem; opacity: .55; }
    .mm-sec-meta { display: inline-flex; flex-wrap: wrap; gap: .3rem; }
    .mm-body { border-top: 1px solid var(--mm-line); }
    .mm-row { display: flex; align-items: center; gap: .75rem; padding: .45rem .75rem .45rem calc(.75rem + var(--d, 0) * 16px); border-bottom: 1px solid var(--mm-line); flex-wrap: wrap; }
    .mm-row:last-child { border-bottom: 0; }
    .mm-row:hover { background: var(--mm-soft); }
    .mm-row.is-inactive .mm-title { opacity: .7; }
    .mm-name { flex: 1 1 14rem; min-width: 0; }
    .mm-title { font-size: .86rem; font-weight: 500; display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; }
    .mm-slug { font-size: .7rem; opacity: .55; word-break: break-all; }
    .mm-note { font-size: .7rem; opacity: .6; max-width: 28rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .mm-pill { display: inline-block; font-size: .66rem; line-height: 1; padding: .22rem .5rem; border-radius: 999px; background: var(--mm-soft2); white-space: nowrap; }
    .mm-pill-ess { background: rgba(37, 99, 235, .14); color: #2563eb; text-decoration: none; }
    .mm-pill-warn { background: rgba(217, 119, 6, .16); color: var(--mm-amber); }
    .mm-pill-bad { background: rgba(220, 38, 38, .14); color: var(--mm-red); }
    .mm-lock { font-size: .7rem; opacity: .7; }
    .mm-dark .mm-pill-ess { color: #93c5fd; } .mm-dark .mm-pill-warn { color: #fbbf24; } .mm-dark .mm-pill-bad { color: #fca5a5; }
    .mm-seg { display: inline-flex; border: 1px solid var(--mm-line); border-radius: .5rem; overflow: hidden; flex: 0 0 auto; }
    .mm-seg-btn { border: 0; background: transparent; padding: .28rem .65rem; font-size: .74rem; border-right: 1px solid var(--mm-line); transition: background .15s, color .15s; }
    .mm-seg-btn:last-child { border-right: 0; }
    .mm-seg-btn:hover { background: var(--mm-soft2); }
    .mm-seg-btn.mm-visible.is-on { background: var(--mm-green); color: #fff; }
    .mm-seg-btn.mm-hidden.is-on { background: var(--mm-amber); color: #fff; }
    .mm-seg-btn.mm-disabled.is-on { background: var(--mm-red); color: #fff; }
    .mm-seg-off { opacity: .55; }
    .mm-seg-off .mm-seg-btn { cursor: not-allowed; }
    .mm-seg-off .mm-seg-btn:hover { background: transparent; }
    .mm-seg-off .mm-seg-btn.is-on:hover { background: inherit; }
    .mm-kebab { border: 0; background: transparent; width: 1.8rem; height: 1.8rem; border-radius: .4rem; opacity: .7; }
    .mm-kebab:hover { background: var(--mm-soft2); opacity: 1; }
    .mm-kebab-ph { width: 1.8rem; flex: 0 0 auto; }
    .mm-check { width: 1rem; height: 1rem; flex: 0 0 auto; accent-color: var(--mm-accent); }
    .mm-check-ph { width: 1rem; flex: 0 0 auto; }
    .mm-more { display: block; width: 100%; padding: .55rem; border: 0; border-top: 1px solid var(--mm-line); background: transparent; font-size: .78rem; color: var(--mm-accent); }
    .mm-more:hover { background: var(--mm-soft); }
    .mm-empty { text-align: center; padding: 2.5rem 1rem; }
    .mm-empty i { font-size: 1.6rem; opacity: .35; }
    .mm-sk { height: 2.6rem; margin: .4rem 0; border-radius: .5rem; background: linear-gradient(90deg, var(--mm-soft) 25%, var(--mm-soft2) 50%, var(--mm-soft) 75%); background-size: 200% 100%; animation: mm-shimmer 1.2s linear infinite; }
    @keyframes mm-shimmer { from { background-position: 200% 0; } to { background-position: -200% 0; } }

    /* Bulk bar */
    .mm-bulk { position: sticky; bottom: .75rem; z-index: 30; margin: .5rem; padding: .6rem .8rem; border-radius: .75rem; background: var(--card-bg, #fff); border: 1px solid var(--mm-accent); box-shadow: 0 8px 24px rgba(0, 0, 0, .18); display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .75rem; font-size: .8rem; }
    .mm-bulk[hidden] { display: none; }
    .mm-bulk input[type="text"] { flex: 1 1 12rem; min-width: 8rem; border: 1px solid var(--mm-line); border-radius: .5rem; padding: .35rem .6rem; background: transparent; font-size: .8rem; }
    .mm-bulk input.is-bad { border-color: var(--mm-red); }

    /* Popover dan drawer */
    .mm-pop { position: fixed; z-index: 90; min-width: 11rem; padding: .3rem; border-radius: .6rem; border: 1px solid var(--mm-line); background: var(--card-bg, #fff); box-shadow: 0 10px 30px rgba(0, 0, 0, .2); }
    .mm-pop[hidden] { display: none; }
    .mm-pop button { display: flex; width: 100%; align-items: center; gap: .5rem; border: 0; background: none; padding: .45rem .6rem; border-radius: .4rem; font-size: .8rem; text-align: left; }
    .mm-pop button:hover { background: var(--mm-soft2); }
    .mm-drawer { position: fixed; inset: 0; z-index: 95; display: flex; justify-content: flex-end; background: rgba(0, 0, 0, .38); }
    .mm-drawer[hidden] { display: none; }
    .mm-drawer-panel { width: min(26rem, 100%); height: 100%; background: var(--card-bg, #fff); color: var(--text-color, inherit); display: flex; flex-direction: column; box-shadow: -10px 0 30px rgba(0, 0, 0, .2); animation: mm-slide .2s ease-out; }
    @keyframes mm-slide { from { transform: translateX(2rem); opacity: 0; } to { transform: none; opacity: 1; } }
    .mm-drawer-head { display: flex; align-items: center; justify-content: space-between; padding: 1rem; border-bottom: 1px solid var(--mm-line); }
    .mm-drawer-body { padding: .5rem 1rem 1rem; overflow-y: auto; flex: 1; }
    .mm-hist { display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding: .6rem 0; border-bottom: 1px solid var(--mm-line); font-size: .84rem; }

    @media (max-width: 640px) {
        .mm-row { padding-left: calc(.6rem + var(--d, 0) * 10px); }
        .mm-seg { width: 100%; }
        .mm-seg-btn { flex: 1; }
        .mm-select { max-width: 100%; flex: 1 1 100%; }
        .mm-search kbd { display: none; }
        .mm-search input { padding-right: 2.6rem; }
        .mm-search .mm-clear { right: .7rem; }
    }
    @media (prefers-reduced-motion: reduce) {
        .mm-root *, .mm-drawer-panel { animation: none !important; transition: none !important; }
    }
</style>

<div class="mm-root space-y-4" id="menuSettingsRoot">
    <div class="mm-card" style="padding: 1.1rem 1.25rem;">
        <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4">
            <div>
                <h2 class="text-xl font-bold flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-lg primary-gradient text-white flex items-center justify-center text-sm shadow-sm">
                        <i class="fas fa-list-check"></i>
                    </span>
                    Menu Settings
                </h2>
                <p class="text-xs mm-muted mt-1">
                    Hide a menu from the sidebar, or disable it so its pages and API are blocked as well. This applies to everyone.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="mm-btn" id="mmRefresh" title="Reload the list from the server"><i class="fas fa-rotate text-[10px]"></i> Refresh</button>
                <button type="button" class="mm-btn" id="mmHistoryBtn"><i class="fas fa-clock-rotate-left text-[10px]"></i> History</button>
                <button type="button" class="mm-btn" id="msPruneBtn"><i class="fas fa-broom text-[10px]"></i> Clean orphan slugs</button>
            </div>
        </div>
    </div>

    <div id="msNotReady" class="hidden bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl p-4">
        The Menu Management tables are not created yet. Run the migrations first.
    </div>

    <div class="mm-card">
        <div class="mm-toolbar">
            <div class="mm-search">
                <i class="fas fa-search mm-ico" aria-hidden="true"></i>
                <label for="mmSearch" class="mm-sr">Search menu name or slug</label>
                <input type="text" id="mmSearch" placeholder="Search menu name or slug" autocomplete="off" spellcheck="false">
                <button type="button" class="mm-clear" id="mmClear" aria-label="Clear search"><i class="fas fa-xmark"></i></button>
                <kbd aria-hidden="true">/</kbd>
            </div>

            <div class="mm-filters">
                <div class="mm-chips" id="mmChips" role="group" aria-label="Filter by status">
                    <button type="button" class="mm-chip" data-status="all" aria-pressed="true">All <span class="mm-count">0</span></button>
                    <button type="button" class="mm-chip" data-status="visible" aria-pressed="false">Visible <span class="mm-count">0</span></button>
                    <button type="button" class="mm-chip" data-status="hidden" aria-pressed="false">Hidden <span class="mm-count">0</span></button>
                    <button type="button" class="mm-chip" data-status="disabled" aria-pressed="false">Disabled <span class="mm-count">0</span></button>
                    <button type="button" class="mm-chip" data-status="protected" aria-pressed="false">Protected <span class="mm-count">0</span></button>
                </div>
                <label class="mm-flabel" for="mmGroup">Group</label>
                <select id="mmGroup" class="mm-select"></select>
                <div class="mm-typeseg" id="mmTypes" role="group" aria-label="Filter by type">
                    <button type="button" class="mm-chip" data-type="all" aria-pressed="true">Any type</button>
                    <button type="button" class="mm-chip" data-type="group" aria-pressed="false">Group</button>
                    <button type="button" class="mm-chip" data-type="page" aria-pressed="false">Page</button>
                </div>
                <button type="button" class="mm-toggle" id="mmChanged" aria-pressed="false" title="Menus changed in this visit or listed in the recent history">
                    <i class="fas fa-pen text-[10px]"></i> Recently changed
                </button>
            </div>

            <div class="mm-summary">
                <span id="mmShowing" aria-live="polite">Showing 0 of 0</span>
                <button type="button" class="mm-link hidden" id="mmReset">Reset filters</button>
                <span class="mm-spacer"></span>
                <button type="button" class="mm-link" id="mmSelAll" hidden>Select all matching</button>
                <button type="button" class="mm-btn" id="mmExpand"><i class="fas fa-angles-down text-[10px]"></i> Expand all</button>
                <button type="button" class="mm-btn" id="mmCollapse"><i class="fas fa-angles-up text-[10px]"></i> Collapse all</button>
            </div>
        </div>
    </div>

    <div class="mm-card">
        <div class="mm-list" id="mmList" aria-live="polite"></div>

        <div class="mm-bulk" id="mmBulk" hidden role="region" aria-label="Bulk change">
            <span><b id="msSelectedCount">0</b> selected</span>
            <label class="mm-flabel" for="mmBulkState">Set to</label>
            <select id="mmBulkState" class="mm-select">
                <option value="visible">Visible</option>
                <option value="hidden">Hidden</option>
                <option value="disabled">Disabled</option>
            </select>
            <label class="mm-sr" for="mmBulkReason">Reason</label>
            <input type="text" id="mmBulkReason" maxlength="255" placeholder="Reason (required for Hidden and Disabled)">
            <button type="button" class="mm-btn mm-btn-primary" id="mmBulkApply">Apply</button>
            <button type="button" class="mm-btn" id="mmBulkCancel">Cancel</button>
        </div>
    </div>
</div>

<div class="mm-pop mm-root" id="mmPop" role="menu" hidden></div>

<div class="mm-drawer mm-root" id="mmDrawer" hidden>
    <div class="mm-drawer-panel" role="dialog" aria-modal="true" aria-labelledby="mmDrawerTitle">
        <div class="mm-drawer-head">
            <div>
                <h3 class="text-base font-bold" id="mmDrawerTitle">History</h3>
                <p class="text-xs mm-muted">The last 50 changes. Restore puts a menu back to how it was before that change.</p>
            </div>
            <button type="button" class="mm-btn" id="mmDrawerClose" aria-label="Close history"><i class="fas fa-xmark"></i></button>
        </div>
        <div class="mm-drawer-body" id="msHistory"></div>
    </div>
</div>

{{-- Dialog alasan: dipakai satu per satu maupun massal --}}
<div id="msModal" class="hidden fixed inset-0 z-[100] flex items-center justify-center bg-black bg-opacity-40 p-4" role="dialog" aria-modal="true" aria-labelledby="msModalTitle">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-md p-5">
        <h3 class="text-base font-bold text-gray-900" id="msModalTitle">Change menu state</h3>
        <p class="text-sm text-gray-600 mt-2" id="msModalText"></p>
        <div id="msModalWarn" class="hidden mt-3 text-xs bg-red-50 border border-red-200 text-red-800 rounded-lg p-3">
            Disabled also blocks the page URL and its API for everyone, except for protected menus. Routes that have no menu check cannot be blocked. Hidden only removes the menu from the sidebar.
        </div>
        <div id="msReasonBox">
            <label class="block text-[11px] font-medium text-gray-500 mt-3 mb-1" for="msReason">Reason (required)</label>
            <input type="text" id="msReason" maxlength="255" placeholder="Why is this menu being hidden or disabled?"
                class="w-full px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-1 primary-border">
        </div>
        <p id="msModalError" class="hidden text-xs text-red-600 mt-2"></p>
        <div class="flex justify-end gap-2 mt-4">
            <button type="button" id="msModalCancelBtn" class="px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 rounded-lg">Cancel</button>
            <button type="button" id="msModalOk" class="px-4 py-1.5 text-sm font-semibold bg-red-800 text-white rounded-lg hover:bg-red-900">Apply</button>
        </div>
    </div>
</div>

<script>
(function () {
    var CSRF = '{{ csrf_token() }}';
    var URLS = {
        data: @json(route('management.menu-settings.data')),
        state: @json(route('management.menu-settings.state')),
        protection: @json(route('management.menu-settings.protection')),
        unprotect: @json(route('management.menu-settings.protection.remove')),
        prune: @json(route('management.menu-settings.prune')),
        restore: @json(route('management.menu-settings.restore')),
        ess: @json(route('management.ess-settings.index')),
    };
    var STATES = ['visible', 'hidden', 'disabled'];
    var LABEL = { visible: 'Visible', hidden: 'Hidden', disabled: 'Disabled' };
    var CHUNK = 100;       // batas server per permintaan
    var PAGE_CAP = 200;    // baris per grup sebelum "Show more"
    var data = @json($payload);
    var can = { create: false, edit: false, delete: false };
    var f = { q: '', status: 'all', group: 'all', type: 'all', changed: false };
    var expanded = {}, limits = {}, selected = {}, touched = {}, recent = {};
    var sections = [], byslug = {}, kids = {};
    var pending = null, lastFocus = null, popFor = null, view = null, timer = null;

    var $ = function (id) { return document.getElementById(id); };
    var root = $('menuSettingsRoot');
    var list = $('mmList');

    var cs = getComputedStyle(document.documentElement);
    if ((cs.getPropertyValue('--card-bg') || '').trim().toLowerCase() === '#1f2937') {
        root.classList.add('mm-dark');
        $('mmPop').classList.add('mm-dark');
        $('mmDrawer').classList.add('mm-dark');
    }

    function esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function toast(message, type) { showToast(esc(message), type); }

    function post(url, body) {
        return fetch(url, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify(body),
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (json) {
                if (res.status === 429) json = { success: false, message: 'Too many changes. Please wait a minute and try again.' };
                json.__ok = res.ok && json.success !== false;
                return json;
            });
        });
    }

    // ── data ────────────────────────────────────────────────────────────────

    function prepare() {
        can = data.can || { create: false, edit: false, delete: false };
        byslug = {}; kids = {}; sections = []; recent = {};
        var map = {};
        var other = { key: '__top', name: 'Other top-level pages', slug: '', head: null, rows: [] };
        data.rows.forEach(function (r) {
            r.__s = (r.name + ' ' + r.slug).toLowerCase();
            byslug[r.slug] = r;
            if (r.parent) (kids[r.parent] = kids[r.parent] || []).push(r.slug);
        });
        data.rows.forEach(function (r) {
            var g = r.group || r.slug;
            var top = byslug[g];
            if (top && top.type !== 'group' && !top.children) { other.rows.push(r); return; }
            var s = map[g];
            if (!s) { s = map[g] = { key: g, name: r.groupName || g, slug: g, head: top || null, rows: [] }; sections.push(s); }
            if (r.slug !== g) s.rows.push(r);
        });
        if (other.rows.length) sections.push(other);
        sections.forEach(function (s) {
            s.hiddenN = 0; s.disabledN = 0;
            s.rows.forEach(function (r) { if (r.state === 'hidden') s.hiddenN++; else if (r.state === 'disabled') s.disabledN++; });
            s.total = s.rows.length + (s.head ? 1 : 0);
        });
        (data.history || []).forEach(function (h) { if (h.slug) recent[h.slug] = true; });
        buildGroupSelect();
    }

    function buildGroupSelect() {
        var sel = $('mmGroup');
        var html = '<option value="all">All groups (' + data.rows.length + ')</option>';
        sections.forEach(function (s) { html += '<option value="' + esc(s.key) + '">' + esc(s.name) + ' (' + s.total + ')</option>'; });
        sel.innerHTML = html;
        if (f.group !== 'all' && !sections.some(function (s) { return s.key === f.group; })) f.group = 'all';
        sel.value = f.group;
    }

    function descendants(slug) {
        var out = [], stack = (kids[slug] || []).slice();
        while (stack.length) { var s = stack.pop(); out.push(s); (kids[s] || []).forEach(function (k) { stack.push(k); }); }
        return out;
    }

    function selectable(r) { return can.edit && !r.ess && !r.protected; }

    function lockReason(r) {
        if (r.ess) return 'Managed in the ESS Settings tab';
        if (r.protected) return 'Protected menus cannot be hidden or disabled. Remove the protection first.';
        if (!can.edit) return 'You need Edit access to change a menu state.';
        return null;
    }

    // ── filter ──────────────────────────────────────────────────────────────

    function matches(r, skipStatus) {
        if (f.q && r.__s.indexOf(f.q) < 0) return false;
        if (f.type !== 'all' && r.type !== f.type) return false;
        if (f.changed && !(touched[r.slug] || recent[r.slug])) return false;
        if (!skipStatus && f.status !== 'all' && !(f.status === 'protected' ? r.protected : r.effective === f.status)) return false;
        return true;
    }

    function compute() {
        var counts = { all: 0, visible: 0, hidden: 0, disabled: 0, protected: 0 };
        var shown = 0, sel = 0, out = [];
        sections.forEach(function (s) {
            var res = { s: s, head: false, rows: [] };
            if (f.group === 'all' || f.group === s.key) {
                (s.head ? [s.head] : []).concat(s.rows).forEach(function (r) {
                    if (!matches(r, true)) return;
                    counts.all++; counts[r.effective]++; if (r.protected) counts.protected++;
                    if (!matches(r, false)) return;
                    shown++;
                    if (selectable(r)) sel++;
                    if (r === s.head) res.head = true; else res.rows.push(r);
                });
            }
            if (res.head || res.rows.length) out.push(res);
        });
        return { counts: counts, shown: shown, selectable: sel, out: out };
    }

    function filtersActive() { return !!(f.q || f.status !== 'all' || f.group !== 'all' || f.type !== 'all' || f.changed); }

    function autoOpen() { return !!(f.q || f.status === 'hidden' || f.status === 'disabled' || f.status === 'protected' || f.group !== 'all' || f.changed); }

    function isOpen(res) {
        if (expanded[res.s.key] !== undefined) return expanded[res.s.key];
        return autoOpen() && res.rows.length > 0;
    }

    // ── render ──────────────────────────────────────────────────────────────

    function segHtml(r) {
        var lock = lockReason(r);
        var h = '<div class="mm-seg' + (lock ? ' mm-seg-off' : '') + '" role="group" aria-label="State of ' + esc(r.name) + '"' + (lock ? ' title="' + esc(lock) + '"' : '') + '>';
        STATES.forEach(function (s) {
            var on = r.state === s;
            h += '<button type="button" class="mm-seg-btn mm-' + s + (on ? ' is-on' : '') + '" data-act="state" data-slug="' + esc(r.slug) + '" data-state="' + s + '" aria-pressed="' + (on ? 'true' : 'false') + '"' + (lock ? ' aria-disabled="true"' : '') + '>' + LABEL[s] + '</button>';
        });
        return h + '</div>';
    }

    function kebabHtml(r) {
        var ok = !r.ess && (r.protected ? (!r.locked && can.delete) : can.create);
        if (!ok) return '<span class="mm-kebab-ph"></span>';
        return '<button type="button" class="mm-kebab" data-act="pop" data-slug="' + esc(r.slug) + '" aria-haspopup="menu" aria-label="More actions for ' + esc(r.name) + '"><i class="fas fa-ellipsis-vertical"></i></button>';
    }

    function checkHtml(r, label) {
        if (!selectable(r)) return '<span class="mm-check-ph"></span>';
        return '<input type="checkbox" class="mm-check" data-act="check" data-slug="' + esc(r.slug) + '"' + (selected[r.slug] ? ' checked' : '') + ' aria-label="' + esc(label) + '">';
    }

    function badges(r) {
        var h = '';
        if (r.ess) h += ' <a class="mm-pill mm-pill-ess" href="' + esc(URLS.ess) + '" data-act="ess" title="This item is managed in the ESS Settings tab">ESS</a>';
        if (r.protected) h += ' <i class="fas fa-lock mm-lock" title="' + (r.locked ? 'Protected (locked)' : 'Protected') + '" aria-hidden="true"></i><span class="mm-sr">Protected</span>';
        if (!r.active) h += ' <span class="mm-pill mm-muted" title="This menu is switched off in the menu table">Inactive</span>';
        return h;
    }

    function noteHtml(r) {
        var n = '';
        if (r.state !== 'visible' && r.reason) n = esc(r.reason);
        else if (r.effective !== r.state) n = LABEL[r.effective] + ' because of its parent group';
        return n ? '<div class="mm-note" title="' + n + '">' + n + '</div>' : '';
    }

    function rowHtml(r, depth) {
        return '<div class="mm-row' + (r.active ? '' : ' is-inactive') + '" style="--d:' + depth + '">'
            + checkHtml(r, 'Select ' + r.name)
            + '<div class="mm-name"><div class="mm-title">' + esc(r.name) + badges(r) + '</div><div class="mm-slug mm-mono">' + esc(r.slug) + '</div>' + noteHtml(r) + '</div>'
            + '<span class="mm-pill">' + (r.type === 'group' ? 'Group' : 'Page') + '</span>'
            + segHtml(r)
            + kebabHtml(r)
            + '</div>';
    }

    function sectionHtml(res) {
        var s = res.s, open = isOpen(res), h = s.head;
        var meta = '<span class="mm-pill">' + s.total + (s.total === 1 ? ' item' : ' items') + '</span>';
        if (s.hiddenN) meta += '<span class="mm-pill mm-pill-warn">' + s.hiddenN + ' hidden</span>';
        if (s.disabledN) meta += '<span class="mm-pill mm-pill-bad">' + s.disabledN + ' disabled</span>';
        var out = '<section class="mm-sec' + (open ? ' is-open' : '') + '" data-key="' + esc(s.key) + '"><div class="mm-sec-head">';
        out += h ? checkHtml(h, 'Select ' + h.name + ' and everything inside it') : '';
        out += '<button type="button" class="mm-sec-toggle" data-act="toggle" data-key="' + esc(s.key) + '" aria-expanded="' + (open ? 'true' : 'false') + '">'
            + '<i class="fas fa-chevron-right mm-chev" aria-hidden="true"></i>'
            + '<span><span class="mm-sec-name">' + esc(s.name) + '</span>' + (s.slug ? ' <span class="mm-sec-slug mm-mono">' + esc(s.slug) + '</span>' : '') + '</span>'
            + '<span class="mm-sec-meta">' + meta + '</span></button>';
        if (h) out += badges(h) + segHtml(h) + kebabHtml(h);
        out += '</div>';
        if (open) {
            var lim = limits[s.key] || PAGE_CAP, rows = res.rows;
            out += '<div class="mm-body">';
            rows.slice(0, lim).forEach(function (r) { out += rowHtml(r, Math.max(0, r.depth - (h ? 1 : 0))); });
            if (!rows.length) out += '<div class="mm-row mm-muted" style="--d:0">No child menus match.</div>';
            if (rows.length > lim) out += '<button type="button" class="mm-more" data-act="more" data-key="' + esc(s.key) + '">Show ' + Math.min(PAGE_CAP, rows.length - lim) + ' more (' + (rows.length - lim) + ' not shown yet)</button>';
            out += '</div>';
        }
        return out + '</section>';
    }

    function skeleton() {
        var h = '';
        for (var i = 0; i < 8; i++) h += '<div class="mm-sk"></div>';
        list.innerHTML = h;
    }

    function render() {
        $('msNotReady').classList.toggle('hidden', !!data.tablesReady);
        $('msPruneBtn').classList.toggle('hidden', !can.delete);
        $('msPruneBtn').title = data.orphans ? data.orphans + ' orphan slug(s) found' : 'No orphan slugs found';

        view = compute();
        var html = '';
        view.out.forEach(function (res) { html += sectionHtml(res); });
        if (!view.out.length) {
            html = '<div class="mm-empty"><i class="fas fa-magnifying-glass" aria-hidden="true"></i>'
                + '<p class="text-sm font-medium mt-3">No menu matches your filters</p>'
                + '<p class="text-xs mm-muted mt-1">Try a different word, or clear the filters.</p>'
                + (filtersActive() ? '<button type="button" class="mm-btn mt-3" data-act="reset">Reset filters</button>' : '') + '</div>';
        }
        list.innerHTML = html;

        $('mmShowing').textContent = 'Showing ' + view.shown + ' of ' + data.rows.length;
        $('mmReset').classList.toggle('hidden', !filtersActive());
        document.querySelectorAll('#mmChips .mm-chip').forEach(function (b) {
            b.setAttribute('aria-pressed', b.dataset.status === f.status ? 'true' : 'false');
            b.querySelector('.mm-count').textContent = view.counts[b.dataset.status];
        });
        document.querySelectorAll('#mmTypes .mm-chip').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.type === f.type ? 'true' : 'false'); });
        $('mmChanged').setAttribute('aria-pressed', f.changed ? 'true' : 'false');
        $('mmClear').classList.toggle('is-on', !!f.q);
        $('mmGroup').value = f.group;

        var selAll = $('mmSelAll');
        selAll.hidden = !can.edit || view.selectable === 0;
        selAll.textContent = view.selectable ? (allShownSelected() ? 'Clear selection' : 'Select all ' + view.selectable + ' matching') : '';

        renderHistory();
        updateBulk();
        syncUrl();
        if (lastFocus) {
            var el = list.querySelector('[data-act="state"][data-slug="' + (window.CSS && CSS.escape ? CSS.escape(lastFocus.slug) : lastFocus.slug) + '"][data-state="' + lastFocus.state + '"]');
            if (el) el.focus();
            lastFocus = null;
        }
    }

    function shownSelectable() {
        var out = [];
        view.out.forEach(function (res) {
            if (res.head && selectable(res.s.head)) out.push(res.s.head.slug);
            res.rows.forEach(function (r) { if (selectable(r)) out.push(r.slug); });
        });
        return out;
    }

    function allShownSelected() {
        var all = shownSelectable();
        return all.length > 0 && all.every(function (s) { return selected[s]; });
    }

    function renderHistory() {
        var box = $('msHistory');
        if (!data.history || !data.history.length) { box.innerHTML = '<p class="text-sm mm-muted italic py-3">No changes yet.</p>'; return; }
        box.innerHTML = data.history.map(function (h) {
            return '<div class="mm-hist"><div class="min-w-0"><div>' + esc(h.description) + '</div>'
                + '<div class="text-xs mm-muted">' + esc(h.when) + ' by ' + esc(h.actor) + '</div></div>'
                + (h.restorable ? '<button type="button" class="mm-btn" data-act="restore" data-id="' + h.id + '">Restore</button>' : '')
                + '</div>';
        }).join('');
    }

    function updateBulk() {
        var n = Object.keys(selected).length;
        $('mmBulk').hidden = n === 0;
        $('msSelectedCount').textContent = n;
    }

    // ── URL ─────────────────────────────────────────────────────────────────

    var KEYS = { q: 'q', status: 'st', group: 'grp', type: 'ty', changed: 'chg' };

    function readUrl() {
        var p = new URLSearchParams(location.search);
        f.q = (p.get('q') || '').trim().toLowerCase();
        f.status = ['visible', 'hidden', 'disabled', 'protected'].indexOf(p.get('st')) > -1 ? p.get('st') : 'all';
        f.group = p.get('grp') || 'all';
        f.type = ['group', 'page'].indexOf(p.get('ty')) > -1 ? p.get('ty') : 'all';
        f.changed = p.get('chg') === '1';
        $('mmSearch').value = p.get('q') || '';
    }

    function syncUrl() {
        if (!window.history || !history.replaceState) return;
        var p = new URLSearchParams(location.search);
        var vals = { q: $('mmSearch').value.trim(), st: f.status === 'all' ? '' : f.status, grp: f.group === 'all' ? '' : f.group, ty: f.type === 'all' ? '' : f.type, chg: f.changed ? '1' : '' };
        Object.keys(vals).forEach(function (k) { if (vals[k]) p.set(k, vals[k]); else p.delete(k); });
        var qs = p.toString();
        history.replaceState(null, '', location.pathname + (qs ? '?' + qs : '') + location.hash);
    }

    // ── perubahan status ────────────────────────────────────────────────────

    function reload(skel) {
        if (skel) skeleton();
        list.setAttribute('aria-busy', 'true');
        return fetch(URLS.data, { headers: { 'Accept': 'application/json' } })
            .then(function (res) { return res.json(); })
            .then(function (json) { data = json; selected = {}; prepare(); })
            .catch(function () { toast('Could not reload the list.', 'error'); })
            .then(function () { list.removeAttribute('aria-busy'); render(); });
    }

    function postStates(slugs, state, reason) {
        var chunks = [];
        for (var i = 0; i < slugs.length; i += CHUNK) chunks.push(slugs.slice(i, i + CHUNK));
        var applied = 0, skipped = 0, first = null;
        return chunks.reduce(function (chain, part) {
            return chain.then(function () {
                var body = { slugs: part, state: state };
                if (reason) body.reason = reason;
                return post(URLS.state, body).then(function (json) {
                    if (json.__ok) applied += json.applied || 0;
                    if (json.failed) skipped += Object.keys(json.failed).length;
                    if (!json.__ok && !first) first = json.message || 'Failed to save.';
                    part.forEach(function (s) { touched[s] = true; });
                });
            });
        }, Promise.resolve()).then(function () { return { applied: applied, skipped: skipped, error: first }; });
    }

    function summary(res) {
        return res.applied + ' menu updated.' + (res.skipped ? ' ' + res.skipped + ' skipped.' : '');
    }

    function applyState(state, slugs, reason) {
        openModal(state, slugs, reason || '');
    }

    // Satu dialog untuk ketiga status: Hidden dan Disabled meminta alasan, Visible hanya konfirmasi.
    function openModal(state, slugs, reason) {
        var show = state === 'visible';
        var many = slugs.length > 1;
        pending = { state: state, slugs: slugs };
        $('msModalTitle').textContent = show
            ? (many ? 'Show ' + slugs.length + ' menus again?' : 'Show this menu again?')
            : LABEL[state] + ': ' + slugs.length + ' menu' + (many ? 's' : '');
        $('msModalText').textContent = show
            ? (many ? 'These menus' : 'This menu') + ' will appear in the sidebar again. If ' + (many ? 'any of them was' : 'it was') + ' Disabled, its pages and API become reachable again.'
            : (state === 'disabled'
                ? 'The menu and everything inside it will disappear from the sidebar and its URL will be blocked.'
                : 'The menu and everything inside it will disappear from the sidebar. The URL keeps working.');
        $('msModalWarn').classList.toggle('hidden', state !== 'disabled');
        $('msReasonBox').classList.toggle('hidden', show);
        $('msModalOk').textContent = show ? 'Show' : 'Apply';
        $('msModalOk').classList.toggle('bg-red-800', !show);
        $('msModalOk').classList.toggle('hover:bg-red-900', !show);
        $('msModalOk').classList.toggle('bg-green-700', show);
        $('msModalOk').classList.toggle('hover:bg-green-800', show);
        $('msReason').value = show ? '' : reason;
        $('msModalError').classList.add('hidden');
        $('msModal').classList.remove('hidden');
        (show ? $('msModalOk') : $('msReason')).focus();
    }

    function closeModal() { $('msModal').classList.add('hidden'); pending = null; }

    function modalConfirm() {
        if (!pending) return;
        var show = pending.state === 'visible';
        var reason = show ? '' : $('msReason').value.trim();
        var err = $('msModalError');
        if (!show && !reason) { err.textContent = 'Reason is required.'; err.classList.remove('hidden'); return; }
        var btn = $('msModalOk');
        btn.disabled = true;
        postStates(pending.slugs, pending.state, reason).then(function (res) {
            btn.disabled = false;
            if (!res.applied) { err.textContent = res.error || 'Failed to save.'; err.classList.remove('hidden'); return; }
            closeModal();
            $('mmBulkReason').value = '';
            toast(summary(res), 'success');
            reload();
        }).catch(function () { btn.disabled = false; err.textContent = 'An error occurred.'; err.classList.remove('hidden'); });
    }

    function bulkApply() {
        var slugs = Object.keys(selected);
        if (!slugs.length) return;
        var state = $('mmBulkState').value;
        var reasonEl = $('mmBulkReason');
        var reason = reasonEl.value.trim();
        reasonEl.classList.remove('is-bad');
        if (state === 'visible') { applyState('visible', slugs); return; } // dialog konfirmasi tanpa alasan
        if (!reason) { reasonEl.classList.add('is-bad'); reasonEl.focus(); toast('Add a reason first.', 'error'); return; }
        if (state === 'disabled') { applyState('disabled', slugs, reason); return; } // dialog menampilkan peringatan Disabled
        $('mmBulkApply').disabled = true;
        postStates(slugs, state, reason).then(function (res) {
            $('mmBulkApply').disabled = false;
            if (res.applied) { reasonEl.value = ''; toast(summary(res), 'success'); } else toast(res.error || 'Failed to save.', 'error');
            reload();
        });
    }

    // ── popover dan drawer ──────────────────────────────────────────────────

    function closePop() { var p = $('mmPop'); if (!p.hidden) { p.hidden = true; if (popFor) { popFor.focus(); } popFor = null; } }

    function openPop(btn) {
        var r = byslug[btn.dataset.slug];
        if (!r) return;
        var pop = $('mmPop');
        pop.innerHTML = r.protected
            ? '<button type="button" role="menuitem" data-act="unprotect" data-slug="' + esc(r.slug) + '"><i class="fas fa-lock-open text-xs"></i> Remove protection</button>'
            : '<button type="button" role="menuitem" data-act="protect" data-slug="' + esc(r.slug) + '"><i class="fas fa-lock text-xs"></i> Protect this menu</button>';
        pop.hidden = false;
        var b = btn.getBoundingClientRect();
        pop.style.top = Math.min(b.bottom + 4, window.innerHeight - pop.offsetHeight - 8) + 'px';
        pop.style.left = Math.max(8, Math.min(b.right - pop.offsetWidth, window.innerWidth - pop.offsetWidth - 8)) + 'px';
        popFor = btn;
        pop.querySelector('button').focus();
    }

    function openDrawer() { $('mmDrawer').hidden = false; $('mmDrawerClose').focus(); }
    function closeDrawer() { $('mmDrawer').hidden = true; $('mmHistoryBtn').focus(); }

    function protect(slug) {
        post(URLS.protection, { slug: slug }).then(function (json) {
            toast(json.message || 'Failed to save.', json.__ok ? 'success' : 'error');
            if (json.__ok) touched[slug] = true;
            reload();
        });
    }

    async function unprotect(slug) {
        var ok = await showConfirm('Remove protection from "' + slug + '"? It can then be hidden or disabled for everyone.', 'Remove Protection', 'danger', { okText: 'Remove', cancelText: 'Cancel' });
        if (!ok) return;
        post(URLS.unprotect, { slug: slug }).then(function (json) {
            toast(json.message || 'Failed to save.', json.__ok ? 'success' : 'error');
            if (json.__ok) touched[slug] = true;
            reload();
        });
    }

    async function prune() {
        var ok = await showConfirm('Remove status rows whose menu no longer exists? Menus that still exist are not touched.', 'Clean Orphan Slugs', 'warning', { okText: 'Clean', cancelText: 'Cancel' });
        if (!ok) return;
        post(URLS.prune, {}).then(function (json) {
            toast(json.message || 'Failed.', json.__ok ? 'success' : 'error');
            reload();
        });
    }

    async function restore(id) {
        var ok = await showConfirm('Put this menu back to how it was before this change?', 'Restore Previous Setting', 'warning', { okText: 'Restore', cancelText: 'Cancel' });
        if (!ok) return;
        post(URLS.restore, { log_id: id }).then(function (json) {
            toast(json.message || 'Failed.', json.__ok ? 'success' : 'error');
            reload();
        });
    }

    function toggleCheck(el) {
        var r = byslug[el.dataset.slug];
        if (!r) return;
        var targets = [r.slug].concat(r.type === 'group' ? descendants(r.slug) : []);
        targets.forEach(function (s) {
            var x = byslug[s];
            if (!x || !selectable(x)) return;
            if (el.checked) selected[s] = true; else delete selected[s];
        });
        render();
    }

    function resetFilters() {
        f = { q: '', status: 'all', group: 'all', type: 'all', changed: false };
        $('mmSearch').value = '';
        render();
    }

    // ── peristiwa ───────────────────────────────────────────────────────────

    list.addEventListener('click', function (e) {
        var t = e.target.closest('[data-act]');
        if (!t) return;
        var act = t.dataset.act;
        if (act === 'toggle') {
            var key = t.dataset.key;
            var res = view.out.filter(function (x) { return x.s.key === key; })[0];
            expanded[key] = res ? !isOpen(res) : true;
            render();
        } else if (act === 'state') {
            var r = byslug[t.dataset.slug];
            if (!r || lockReason(r) || r.state === t.dataset.state) return;
            lastFocus = { slug: r.slug, state: t.dataset.state };
            applyState(t.dataset.state, [r.slug]);
        } else if (act === 'more') {
            limits[t.dataset.key] = (limits[t.dataset.key] || PAGE_CAP) + PAGE_CAP;
            render();
        } else if (act === 'pop') {
            e.stopPropagation();
            if (!$('mmPop').hidden && popFor === t) { closePop(); return; }
            openPop(t);
        } else if (act === 'ess') {
            if (typeof switchMenuTab === 'function' && $('tab-ess')) { e.preventDefault(); switchMenuTab('ess'); }
        } else if (act === 'reset') {
            resetFilters();
        }
    });
    list.addEventListener('change', function (e) {
        if (e.target.dataset && e.target.dataset.act === 'check') toggleCheck(e.target);
    });

    $('mmPop').addEventListener('click', function (e) {
        var t = e.target.closest('[data-act]');
        if (!t) return;
        var slug = t.dataset.slug, act = t.dataset.act;
        popFor = null; $('mmPop').hidden = true;
        if (act === 'protect') protect(slug); else if (act === 'unprotect') unprotect(slug);
    });
    document.addEventListener('click', function (e) { if (!$('mmPop').hidden && !e.target.closest('#mmPop')) { $('mmPop').hidden = true; popFor = null; } });
    window.addEventListener('scroll', function () { if (!$('mmPop').hidden) { $('mmPop').hidden = true; popFor = null; } }, true);

    $('mmSearch').addEventListener('input', function () {
        $('mmClear').classList.toggle('is-on', !!this.value);
        clearTimeout(timer);
        var v = this.value;
        timer = setTimeout(function () { f.q = v.trim().toLowerCase(); render(); }, 150);
    });
    $('mmClear').addEventListener('click', function () { $('mmSearch').value = ''; f.q = ''; render(); $('mmSearch').focus(); });
    $('mmChips').addEventListener('click', function (e) { var b = e.target.closest('[data-status]'); if (b) { f.status = b.dataset.status; render(); } });
    $('mmTypes').addEventListener('click', function (e) { var b = e.target.closest('[data-type]'); if (b) { f.type = b.dataset.type; render(); } });
    $('mmGroup').addEventListener('change', function () { f.group = this.value; render(); });
    $('mmChanged').addEventListener('click', function () { f.changed = !f.changed; render(); });
    $('mmReset').addEventListener('click', resetFilters);
    $('mmExpand').addEventListener('click', function () { sections.forEach(function (s) { expanded[s.key] = true; }); render(); });
    $('mmCollapse').addEventListener('click', function () { sections.forEach(function (s) { expanded[s.key] = false; }); render(); });
    $('mmSelAll').addEventListener('click', function () {
        var all = shownSelectable();
        var clear = allShownSelected();
        all.forEach(function (s) { if (clear) delete selected[s]; else selected[s] = true; });
        render();
    });
    $('mmBulkApply').addEventListener('click', bulkApply);
    $('mmBulkCancel').addEventListener('click', function () { selected = {}; render(); });
    $('mmBulkReason').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); bulkApply(); } });
    $('mmRefresh').addEventListener('click', function () { reload(true); });
    $('msPruneBtn').addEventListener('click', prune);
    $('mmHistoryBtn').addEventListener('click', openDrawer);
    $('mmDrawerClose').addEventListener('click', closeDrawer);
    $('mmDrawer').addEventListener('click', function (e) {
        if (e.target === this) { closeDrawer(); return; }
        var t = e.target.closest('[data-act="restore"]');
        if (t) restore(parseInt(t.dataset.id, 10));
    });
    $('msModalOk').addEventListener('click', modalConfirm);
    $('msModalCancelBtn').addEventListener('click', function () { closeModal(); render(); });
    $('msReason').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); modalConfirm(); } });
    // Perangkap fokus; Enter mengonfirmasi dialog Visible (tanpa kolom alasan) kecuali fokus ada di tombol.
    $('msModal').addEventListener('keydown', function (e) {
        if (e.key === 'Tab') {
            var items = Array.prototype.filter.call(this.querySelectorAll('input, button'), function (el) { return !el.disabled && el.offsetParent !== null; });
            if (!items.length) return;
            var first = items[0], last = items[items.length - 1];
            if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
            else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
        } else if (e.key === 'Enter' && pending && pending.state === 'visible' && e.target.tagName !== 'BUTTON') {
            e.preventDefault();
            modalConfirm();
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            if (!$('msModal').classList.contains('hidden')) { closeModal(); render(); }
            else if (!$('mmDrawer').hidden) closeDrawer();
            else if (!$('mmPop').hidden) closePop();
            return;
        }
        if (e.key === '/' && !e.ctrlKey && !e.metaKey && !e.altKey && root.offsetParent !== null) {
            var tag = (e.target.tagName || '').toLowerCase();
            if (tag === 'input' || tag === 'textarea' || tag === 'select' || e.target.isContentEditable) return;
            e.preventDefault();
            $('mmSearch').focus();
            $('mmSearch').select();
        }
    });

    readUrl();
    prepare();
    render();
})();
</script>
