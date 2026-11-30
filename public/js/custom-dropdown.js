/**
 * Custom dropdown component - notification-style panels.
 *
 * A minified copy (custom-dropdown.min.js) is used by pages that opt into it -
 * run `npm run minify:js` after editing this file to regenerate it, otherwise
 * those pages keep serving the old, now-mismatched behavior.
 *
 * Usage: add class `custom-dd` to a wrapper div with:
 *   data-onchange="myFunction"  (optional - called after selection)
 *   data-fixed="true"           (optional - use fixed positioning, needed inside overflow:auto modals)
 * Children:
 *   .custom-dd-btn   - the visible button trigger
 *   .custom-dd-label - text inside the button showing current selection
 *   .custom-dd-arrow - chevron SVG that rotates when open
 *   .custom-dd-panel - the dropdown panel (initially hidden)
 *   .custom-dd-item[data-value] - each option row
 *   input[type=hidden] - hidden input that holds the value (read via getElementById)
 *
 * Keyboard navigation:
 *   ArrowDown / ArrowUp - highlight next/previous visible item (wraps around)
 *   Enter               - select highlighted item (or the only visible result when searching)
 *   Escape              - close dropdown
 */

// Threshold item count untuk otomatis menampilkan search input.
// Dropdown dengan ≤ jumlah ini tidak perlu search (mis. Type, Priority, Status).
// Bisa di-override per dropdown via data-searchable="true|false".
const _DD_SEARCH_THRESHOLD = 7;

// Inject highlight CSS sekali saja - self-contained agar tidak perlu edit stylesheet.
(function _injectDdStyles() {
    if (document.getElementById('_dd_kb_style')) return;
    const s = document.createElement('style');
    s.id = '_dd_kb_style';
    s.textContent = '.custom-dd-highlight { background: #fef2f2 !important; color: #111827 !important; font-weight: 500; outline: none; }';
    document.head.appendChild(s);
})();

function initCustomDropdowns(root) {
    const scope = root || document;
    scope.querySelectorAll('.custom-dd').forEach(dd => {
        if (dd._ddInited) return;
        dd._ddInited = true;

        const btn      = dd.querySelector('.custom-dd-btn');
        const panel    = dd.querySelector('.custom-dd-panel');
        const hidden   = dd.querySelector('input[type="hidden"]');
        const useFixed = dd.dataset.fixed === 'true';

        if (!btn || !panel || !hidden) return;

        // Store panel ref so _selectItem can find it even when detached (fixed mode)
        dd._ddPanel = panel;
        _ddAria(dd, btn, panel);

        // Multi-select mode (data-multi="true"): pre-fill checked state + label
        // from the hidden input's comma-separated value (set server-side for
        // edit/show pages where some items are already selected).
        if (dd.dataset.multi === 'true') {
            _syncMultiVisualState(dd);
        }

        // Wire up search input. Tiga kondisi yang trigger:
        // 1. Hardcoded di HTML (`<input class="custom-dd-search">` sudah ada di markup)
        //    - selalu wire up, tidak peduli threshold. Ini pattern yang dipakai untuk
        //    panel yang programmer ingin selalu punya search regardless of item count.
        // 2. data-searchable="true" eksplisit di .custom-dd
        // 3. Auto-inject jika item count > _DD_SEARCH_THRESHOLD (dan tidak data-searchable="false")
        const explicit           = dd.dataset.searchable;
        const itemCount          = panel.querySelectorAll('.custom-dd-item').length;
        const hasHardcodedSearch = !!panel.querySelector('.custom-dd-search');
        const wantSearch = hasHardcodedSearch
            || explicit === 'true'
            || (explicit !== 'false' && itemCount > _DD_SEARCH_THRESHOLD);
        if (wantSearch) {
            _injectSearch(dd, panel);
        }

        btn.addEventListener('click', e => {
            e.stopPropagation();
            const isOpen = !panel.classList.contains('hidden');
            _closeAllDropdowns();
            if (!isOpen) {
                if (useFixed) {
                    // Order: detach ke body → set inline positioning (panel masih
                    // hidden, tidak masalah karena _positionFixed pakai estimasi
                    // tinggi dari inline max-height, bukan scrollHeight) → lepas
                    // class hidden. Saat panel jadi visible, sudah di posisi
                    // benar - tidak ada flash di posisi salah.
                    document.body.appendChild(panel);
                    panel._ddOwner = dd;
                    _positionFixed(btn, panel);
                }
                panel.classList.remove('hidden');
                btn.setAttribute('aria-expanded', 'true');
                _ddAria(dd, btn, panel); // items may have been injected since init
                const arrow = dd.querySelector('.custom-dd-arrow');
                if (arrow) arrow.classList.add('rotate-180');

                // Keep the trigger in place while focusing the search field.
                panel._ddSearch?.focus({ preventScroll: true });
            }
        });

        // Keyboard: button trigger - Enter/Space/ArrowDown buka panel;
        // Arrow juga highlights item pertama/terakhir untuk dropdown tanpa search.
        btn.addEventListener('keydown', e => {
            const isOpen = !panel.classList.contains('hidden');

            // Buka dropdown
            if (!isOpen && (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
                e.preventDefault();
                btn.click();
                // Untuk dropdown tanpa search: langsung highlight item pertama/terakhir
                if (!panel._ddSearch) {
                    requestAnimationFrame(() => {
                        const items = _getVisibleItems(panel);
                        if (!items.length) return;
                        const idx = e.key === 'ArrowUp' ? items.length - 1 : 0;
                        _highlightItem(panel, items[idx]);
                    });
                }
                return;
            }

            if (isOpen && e.key === 'Tab') { _closeAllDropdowns(); return; }

            // Navigasi saat panel terbuka (hanya dropdown tanpa search;
            // yang ada search input ditangani di _injectSearch).
            if (isOpen && !panel._ddSearch) {
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    e.preventDefault();
                    _navigateHighlight(panel, e.key === 'ArrowDown' ? 1 : -1);
                    return;
                }
                if (e.key === 'Enter') {
                    e.preventDefault();
                    _selectHighlightedOrFirst(panel, dd);
                    return;
                }
                if (e.key === 'Escape') {
                    e.preventDefault();
                    _closeAllDropdowns();
                    btn.focus({ preventScroll: true });
                    return;
                }
            }
        });

        // Panel-level event delegation - handles both static and dynamically injected items
        panel.addEventListener('click', e => {
            const item = e.target.closest('.custom-dd-item');
            if (!item) return;
            e.stopPropagation();
            const val        = item.dataset.value;
            const text       = item.textContent.trim();
            const owner      = panel._ddOwner || dd;
            const onchangeFn = owner.dataset.onchange;
            if (owner.dataset.multi === 'true') {
                _toggleMultiItem(owner, item, val);
            } else {
                _selectItem(owner, val, text);
            }
            if (onchangeFn && typeof window[onchangeFn] === 'function') {
                window[onchangeFn](val);
            }
        });
    });

    if (!window._customDdListenerAdded) {
        window._customDdListenerAdded = true;
        document.addEventListener('click', _closeAllDropdowns);
        window.addEventListener('scroll', _onScrollMaybeClose, true);
        window.addEventListener('resize', _closeAllDropdowns);
    }
}

function _onScrollMaybeClose(e) {
    // Scroll di dalam panel itu sendiri (user sedang scroll daftar opsi) → biarkan.
    const t = e.target;
    if (t && t.nodeType === 1 && t.closest && t.closest('.custom-dd-panel')) return;

    // Tutup semua panel yang sedang terbuka begitu ada scroll di luar panel -
    // baik mode fixed (di-detach ke <body>) maupun non-fixed.
    //
    // Sebelumnya panel mode fixed di-REPOSISI mengikuti tombol trigger lewat
    // getBoundingClientRect() setiap event scroll. Itu pecah pada halaman
    // dengan wrapper yang scroll horizontal terpisah (mis. tabel lebar dengan
    // header freeze): getBoundingClientRect() tetap melaporkan posisi
    // geometris tombol walau tombolnya sudah tersembunyi di balik tepi
    // wrapper - jadi panel dipindah ke koordinat yang sudah tidak valid
    // secara visual (bisa nongol jauh di luar tabel, menimpa elemen lain
    // seperti sidebar). Tutup-saat-scroll menghindari kelas bug ini sama
    // sekali karena tidak pernah menghitung ulang posisi - sama seperti
    // perilaku panel non-fixed (mis. ECI di Master Employee) yang dari awal
    // memang menutup, bukan mengikuti, saat discroll.
    _closeAllDropdowns();
}

function _positionFixed(btn, panel) {
    const r = btn.getBoundingClientRect();

    // Simpan inline max-height ASLI (dari markup) sekali saja.
    if (panel._origMaxHeight === undefined) {
        panel._origMaxHeight = panel.style.maxHeight || '';
    }

    // Set core fixed positioning properties.
    panel.style.position = 'fixed';
    panel.style.zIndex   = '9999';
    // Match the panel width to the trigger button so it doesn't stretch to the
    // viewport edge via the `right-0` Tailwind class (which means right:0 in
    // fixed context = full-viewport width).
    panel.style.width = `${r.width}px`;
    panel.style.right = 'auto'; // override right-0 class
    panel.style.left  = `${r.left}px`;

    // Estimasi tinggi panel hanya dari inline max-height (lebih reliable
    // daripada scrollHeight yang bisa 0 di edge case render). Default 280
    // kalau markup tidak set max-height.
    const margin     = 8;
    const spaceBelow = window.innerHeight - r.bottom - margin;
    const spaceAbove = r.top - margin;
    const estimateH  = parseInt(panel._origMaxHeight, 10) || 280;

    // Reset max-height ke nilai asli sebelum hitung penempatan.
    panel.style.maxHeight = panel._origMaxHeight;

    // PENTING: saat flip ke atas (set bottom), kita HARUS set `top: auto` -
    // bukan `top: ''`. Markup punya class Tailwind `top-full` (top:100%) yang
    // jadi aktif kembali begitu inline top di-clear, dan kombinasi `top:100%`
    // + `bottom:Ypx` → panel height jadi 0 → invisible.
    // Sebaliknya, saat tampil di bawah (set top), `bottom: auto` mencegah
    // residual inline bottom dari run sebelumnya.
    //
    // Pilih sisi & cap tinggi:
    // 1. Cukup di bawah → tampil di bawah dengan max-height asli
    // 2. Tidak cukup di bawah tapi cukup di atas → flip ke atas
    // 3. Dua-duanya sempit → pilih yang lebih luas + cap max-height ke ruang itu
    if (estimateH <= spaceBelow) {
        panel.style.top    = `${r.bottom + 4}px`;
        panel.style.bottom = 'auto';
    } else if (estimateH <= spaceAbove) {
        panel.style.top    = 'auto';
        panel.style.bottom = `${window.innerHeight - r.top + 4}px`;
    } else {
        // Dua-duanya sempit - pilih sisi yang lebih luas, cap max-height
        const cap = Math.max(120, Math.max(spaceBelow, spaceAbove));
        if (spaceBelow >= spaceAbove) {
            panel.style.top    = `${r.bottom + 4}px`;
            panel.style.bottom = 'auto';
        } else {
            panel.style.top    = 'auto';
            panel.style.bottom = `${window.innerHeight - r.top + 4}px`;
        }
        panel.style.maxHeight = `${cap}px`;
    }
}

// Setup sticky search input di atas panel + real-time filter.
// Dipanggil saat init untuk dropdown dengan item count > threshold
// atau yang punya data-searchable="true".
//
// Mendukung dua mode:
// 1. Hardcoded - jika di HTML panel sudah ada `<input class="custom-dd-search">`
//    (mis. dibuat manual di Blade), fungsi ini cukup wire up event filter.
// 2. Auto-inject - jika belum ada, fungsi ini buat sticky search bar di atas panel.
// Panel dengan kotak cari: tanpa padding atas supaya kepala cari yang lengket menutup penuh dan item yang digulir tak tampak
// "menembus" di atas kotak cari (padding py-1.5 pada panel menyisakan celah 6 px di atasnya).
(function () {
    if (document.getElementById('custom-dd-search-fix')) return;
    const s = document.createElement('style');
    s.id = 'custom-dd-search-fix';
    s.textContent = '.custom-dd-panel.has-search{padding-top:0!important;scroll-padding-top:3.25rem}'
        + '.custom-dd-panel.has-search>.custom-dd-search-wrap{z-index:3!important;box-shadow:0 6px 8px -8px rgba(15,23,42,.35);border-radius:.75rem .75rem 0 0}';
    (document.head || document.documentElement).appendChild(s);
})();

function _injectSearch(dd, panel) {
    if (panel._ddSearch) return; // already wired
    panel.classList.add('has-search');

    // Cek apakah search input sudah di-hardcode di HTML
    let input = panel.querySelector('.custom-dd-search');
    let empty = panel.querySelector('.custom-dd-empty');

    if (!input) {
        // Auto-inject: buat sticky search bar
        const placeholder = dd.dataset.searchPlaceholder || 'Search…';

        const wrap = document.createElement('div');
        wrap.className = 'custom-dd-search-wrap sticky top-0 bg-white border-b border-gray-100 px-2 py-2';
        wrap.style.zIndex = '1';
        // Cancel the panel's own top padding (e.g. Tailwind `pt-*`/`py-*`) so this
        // sticky bar sits flush against the scrollport's top edge. Without this,
        // that padding is a gap the sticky bar doesn't cover - scrolled list items
        // peek through above it instead of staying hidden behind an opaque bar.
        const panelPaddingTop = parseFloat(getComputedStyle(panel).paddingTop) || 0;
        if (panelPaddingTop > 0) wrap.style.marginTop = `-${panelPaddingTop}px`;

        input = document.createElement('input');
        input.type = 'text';
        input.placeholder = placeholder;
        input.className = 'custom-dd-search w-full px-3 py-1.5 text-sm border border-gray-200 rounded-md focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400';
        input.setAttribute('autocomplete', 'off');
        input.setAttribute('spellcheck', 'false');

        wrap.appendChild(input);
        panel.insertBefore(wrap, panel.firstChild);
    }

    if (!empty) {
        // Empty-state placeholder ketika tidak ada item yang cocok
        empty = document.createElement('div');
        empty.className = 'custom-dd-empty hidden px-4 py-3 text-sm text-gray-400 text-center';
        empty.textContent = 'No results';
        panel.appendChild(empty);
    }

    // Cegah klik di search input meng-trigger document click handler
    // (yang akan menutup dropdown via _closeAllDropdowns).
    input.addEventListener('click',     e => e.stopPropagation());
    input.addEventListener('mousedown', e => e.stopPropagation());

    // Keyboard navigation dari search input
    input.addEventListener('keydown', e => {
        if (e.key === 'Tab') { _closeAllDropdowns(); return; }
        if (e.key === 'Escape') {
            e.preventDefault();
            _closeAllDropdowns();
            // Kembalikan fokus ke button trigger
            const owner = panel._ddOwner || dd;
            const btn   = owner.querySelector('.custom-dd-btn');
            if (btn) btn.focus({ preventScroll: true });
            return;
        }
        if (e.key === 'Enter') {
            e.preventDefault();
            _selectHighlightedOrFirst(panel, panel._ddOwner || dd);
            return;
        }
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            _navigateHighlight(panel, 1);
            return;
        }
        if (e.key === 'ArrowUp') {
            e.preventDefault();
            _navigateHighlight(panel, -1);
            return;
        }
    });

    // Real-time filter - match by item textContent
    input.addEventListener('input', () => {
        // Reset highlight saat query berubah agar posisi ulang dari awal
        _clearHighlight(panel);
        const q = input.value.trim().toLowerCase();
        let visible = 0;
        panel.querySelectorAll('.custom-dd-item').forEach(item => {
            const val = item.dataset.value;
            // Saat search aktif, sembunyikan placeholder option (data-value="")
            if (val === '' && q !== '') {
                item.style.display = 'none';
                return;
            }
            const text  = item.textContent.toLowerCase();
            const match = !q || text.includes(q);
            item.style.display = match ? '' : 'none';
            if (match && val !== '') visible++;
        });
        empty.classList.toggle('hidden', !q || visible > 0);
    });

    panel._ddSearch = input;
    panel._ddEmpty  = empty;
}

// ──────────────────────────────────────────────
// Keyboard navigation helpers
// ──────────────────────────────────────────────

// Kembalikan semua item yang saat ini terlihat (tidak hidden, bukan placeholder).
function _getVisibleItems(panel) {
    return Array.from(panel.querySelectorAll('.custom-dd-item')).filter(
        i => i.dataset.value !== ''
          && i.style.display !== 'none'
          && !i.classList.contains('hidden')
    );
}

// Highlight satu item, hapus highlight dari item sebelumnya, scroll ke item.
function _highlightItem(panel, item) {
    if (panel._ddHiItem) panel._ddHiItem.classList.remove('custom-dd-highlight');
    panel._ddHiItem = item || null;
    if (item) {
        item.classList.add('custom-dd-highlight');
        item.scrollIntoView({ block: 'nearest' });
    }
    // Screen readers follow the highlight: the focused control (search box, else the trigger) points at the active option.
    const owner  = panel._ddOwner || panel.closest('.custom-dd');
    const driver = panel._ddSearch || (owner && owner.querySelector('.custom-dd-btn'));
    if (driver) {
        if (item && item.id) driver.setAttribute('aria-activedescendant', item.id);
        else driver.removeAttribute('aria-activedescendant');
    }
}

// ARIA roles for the listbox pattern; idempotent, so it can run again after items are injected.
let _ddUid = 0;
function _ddAria(dd, btn, panel) {
    if (!panel.id) panel.id = 'custom-dd-panel-' + (++_ddUid);
    btn.setAttribute('aria-haspopup', 'listbox');
    btn.setAttribute('aria-controls', panel.id);
    if (!btn.hasAttribute('aria-expanded')) btn.setAttribute('aria-expanded', 'false');
    panel.setAttribute('role', 'listbox');
    if (dd.dataset.multi === 'true') panel.setAttribute('aria-multiselectable', 'true');
    const hidden = dd.querySelector('input[type="hidden"]');
    const picked = hidden && hidden.value ? hidden.value.split(',') : [];
    panel.querySelectorAll('.custom-dd-item').forEach(item => {
        if (!item.id) item.id = panel.id + '-opt-' + (++_ddUid);
        item.setAttribute('role', 'option');
        item.setAttribute('aria-selected', picked.includes(item.dataset.value) && item.dataset.value !== '' ? 'true' : 'false');
    });
}

// Hapus highlight tanpa memilih item manapun.
function _clearHighlight(panel) {
    if (panel._ddHiItem) {
        panel._ddHiItem.classList.remove('custom-dd-highlight');
        panel._ddHiItem = null;
    }
}

// Geser highlight ke item berikutnya (dir=1) atau sebelumnya (dir=-1), dengan wrap-around.
function _navigateHighlight(panel, dir) {
    const items = _getVisibleItems(panel);
    if (!items.length) return;
    const cur = panel._ddHiItem;
    let idx   = cur ? items.indexOf(cur) : -1;
    idx = (idx + dir + items.length) % items.length;
    _highlightItem(panel, items[idx]);
}

// Pilih item yang ter-highlight; jika tidak ada dan hanya satu hasil → pilih itu.
function _selectHighlightedOrFirst(panel, dd) {
    const hi = panel._ddHiItem;
    if (hi && !hi.classList.contains('hidden') && hi.style.display !== 'none') {
        const val        = hi.dataset.value;
        const text       = hi.textContent.trim();
        const owner      = panel._ddOwner || dd;
        const onchangeFn = owner.dataset.onchange;
        if (owner.dataset.multi === 'true') {
            _toggleMultiItem(owner, hi, val);
        } else {
            _selectItem(owner, val, text);
        }
        if (onchangeFn && typeof window[onchangeFn] === 'function') {
            window[onchangeFn](val);
        }
        return;
    }
    // Tidak ada yang di-highlight - auto-select jika hanya satu item visible
    const items = _getVisibleItems(panel);
    if (items.length === 1) {
        items[0].click();
    }
}

// ──────────────────────────────────────────────

// Helper: bersihkan property fixed-mode dan restore max-height asli markup.
function _clearFixedStyles(panel) {
    panel.style.position = '';
    panel.style.top      = '';
    panel.style.bottom   = '';
    panel.style.left     = '';
    panel.style.right    = '';
    panel.style.width    = '';
    panel.style.zIndex   = '';
    // Restore max-height asli (yang dari markup `style="max-height:..."`).
    // Jika _positionFixed sempat override, sini kembalikan ke nilai semula.
    if (panel._origMaxHeight !== undefined) {
        panel.style.maxHeight = panel._origMaxHeight;
    }
}

// Helper: reset search input + munculkan kembali semua item saat panel ditutup.
// Tanpa ini, search filter sebelumnya akan tetap aktif saat panel dibuka lagi.
function _resetSearchState(panel) {
    _clearHighlight(panel);
    if (!panel._ddSearch) return;
    panel._ddSearch.value = '';
    panel.querySelectorAll('.custom-dd-item').forEach(item => {
        // Jangan ubah item yang di-hide oleh logika eksternal (.hidden class).
        if (item.classList.contains('hidden')) return;
        item.style.display = '';
    });
    if (panel._ddEmpty) panel._ddEmpty.classList.add('hidden');
}

// Helper: tutup satu panel (dipakai oleh _onScrollMaybeClose untuk panel non-fixed)
function _closeDropdown(p) {
    p.classList.add('hidden');
    _resetSearchState(p);
    const owner = p._ddOwner || p.closest('.custom-dd');
    if (owner) {
        const arrow = owner.querySelector('.custom-dd-arrow');
        if (arrow) arrow.classList.remove('rotate-180');
        if (p._ddOwner && p.parentElement !== p._ddOwner) {
            p._ddOwner.appendChild(p);
            _clearFixedStyles(p);
        }
    }
}

function _selectItem(dd, val, text) {
    // Panel may be detached from dd when fixed mode is active - use stored ref
    const panel  = dd.querySelector('.custom-dd-panel') || dd._ddPanel;
    const label  = dd.querySelector('.custom-dd-label');
    const arrow  = dd.querySelector('.custom-dd-arrow');
    const hidden = dd.querySelector('input[type="hidden"]');

    if (hidden) hidden.value = val;

    if (label) {
        label.textContent = text;
        label.className   = val ? 'custom-dd-label text-gray-700' : 'custom-dd-label text-gray-500';
    }

    if (panel) {
        panel.querySelectorAll('.custom-dd-item').forEach(i => i.classList.remove('bg-gray-50', 'font-medium', 'text-gray-900'));
        if (val) {
            const active = panel.querySelector(`.custom-dd-item[data-value="${CSS.escape(val)}"]`);
            if (active) active.classList.add('bg-gray-50', 'font-medium', 'text-gray-900');
        }
    }

    if (panel) {
        // Picked with the keyboard (focus is inside the panel / its search box): hand focus back to the trigger.
        const trigger = dd.querySelector('.custom-dd-btn');
        if (trigger) {
            trigger.setAttribute('aria-expanded', 'false');
            trigger.removeAttribute('aria-activedescendant');
            if (panel.contains(document.activeElement)) trigger.focus({ preventScroll: true });
        }
        panel.querySelectorAll('.custom-dd-item').forEach(i => i.setAttribute('aria-selected', i.dataset.value === String(val) && val ? 'true' : 'false'));
        panel.classList.add('hidden');
        _resetSearchState(panel);
        // Re-attach to original owner if detached via fixed mode
        if (panel._ddOwner && panel.parentElement !== panel._ddOwner) {
            panel._ddOwner.appendChild(panel);
            // Hanya bersihkan property fixed-mode - pertahankan inline style asli
            // (mis. `style="max-height:280px"`) supaya tidak hilang saat reuse.
            _clearFixedStyles(panel);
        }
    }
    if (arrow) arrow.classList.remove('rotate-180');
}

function _closeAllDropdowns() {
    document.querySelectorAll('.custom-dd-panel:not(.hidden)').forEach(p => {
        p.classList.add('hidden');
        _resetSearchState(p);
        const owner = p._ddOwner || p.closest('.custom-dd');
        if (owner) {
            const trigger = owner.querySelector('.custom-dd-btn');
            if (trigger) { trigger.setAttribute('aria-expanded', 'false'); trigger.removeAttribute('aria-activedescendant'); }
            const arrow = owner.querySelector('.custom-dd-arrow');
            if (arrow) arrow.classList.remove('rotate-180');
            // Re-attach fixed panel back to its owner
            if (p._ddOwner && p.parentElement !== p._ddOwner) {
                p._ddOwner.appendChild(p);
                _clearFixedStyles(p);
            }
        }
    });
}

// ──────────────────────────────────────────────
// MULTI-SELECT MODE (opt-in via data-multi="true" on the .custom-dd wrapper)
// ──────────────────────────────────────────────
// Unlike _selectItem (single value, closes panel), this toggles one item
// on/off and keeps the panel open so several items can be picked in one
// interaction. Selection is stored as a comma-separated string of values
// in the same hidden input that single-select uses for one value.

// Toggle one item; update hidden input + label. Panel stays open.
function _toggleMultiItem(dd, item, val) {
    const hidden = dd.querySelector('input[type="hidden"]');
    if (!hidden) return;

    // The "All" option (data-value="") clears every selection instead of
    // toggling itself - there's nothing meaningful to "check" for it.
    if (val === '') {
        _clearMultiSelection(dd);
        return;
    }

    let ids = hidden.value ? hidden.value.split(',').filter(Boolean) : [];
    if (ids.includes(val)) {
        ids = ids.filter(id => id !== val);
        item.classList.remove('bg-gray-50', 'font-medium', 'text-gray-900');
        item.querySelector('.custom-dd-check')?.classList.add('opacity-0');
    } else {
        ids.push(val);
        item.classList.add('bg-gray-50', 'font-medium', 'text-gray-900');
        item.querySelector('.custom-dd-check')?.classList.remove('opacity-0');
    }
    hidden.value = ids.join(',');
    item.setAttribute('aria-selected', ids.includes(val) ? 'true' : 'false');

    _updateMultiLabel(dd, ids);
}

// Uncheck every item and clear the hidden input for a multi-select dropdown.
function _clearMultiSelection(dd) {
    const hidden = dd.querySelector('input[type="hidden"]');
    if (!hidden) return;
    hidden.value = '';
    const panel = dd.querySelector('.custom-dd-panel') || dd._ddPanel;
    panel?.querySelectorAll('.custom-dd-item').forEach(i => {
        i.classList.remove('bg-gray-50', 'font-medium', 'text-gray-900');
        i.querySelector('.custom-dd-check')?.classList.add('opacity-0');
    });
    _updateMultiLabel(dd, []);
}

// Rebuild the button label from the currently selected ids.
function _updateMultiLabel(dd, ids) {
    const label = dd.querySelector('.custom-dd-label');
    if (!label) return;

    const panel = dd.querySelector('.custom-dd-panel') || dd._ddPanel;
    const names = ids
        .map(id => panel?.querySelector(`.custom-dd-item[data-value="${CSS.escape(id)}"] .custom-dd-item-text`)?.textContent.trim())
        .filter(Boolean);

    if (names.length) {
        label.textContent = names.join(', ');
        label.className   = 'custom-dd-label text-gray-700';
    } else {
        label.textContent = dd.dataset.placeholder || 'Select…';
        label.className   = 'custom-dd-label text-gray-500';
    }
}

// Called once during init for data-multi dropdowns - marks items as checked
// and sets the initial label from the hidden input's pre-filled CSV value
// (used by edit/show pages where some items are already selected).
function _syncMultiVisualState(dd) {
    const hidden = dd.querySelector('input[type="hidden"]');
    const panel  = dd.querySelector('.custom-dd-panel');
    if (!hidden || !panel) return;

    const ids = hidden.value ? hidden.value.split(',').filter(Boolean) : [];
    ids.forEach(id => {
        const item = panel.querySelector(`.custom-dd-item[data-value="${CSS.escape(id)}"]`);
        if (item) {
            item.classList.add('bg-gray-50', 'font-medium', 'text-gray-900');
            item.querySelector('.custom-dd-check')?.classList.remove('opacity-0');
        }
    });
    _updateMultiLabel(dd, ids);
}

/**
 * Programmatically set a custom dropdown's value and update its label.
 * @param {string} hiddenId  - the id of the hidden input inside the dropdown
 * @param {string} value     - the value to select ('' for the "All …" option)
 */
function setCustomDropdownValue(hiddenId, value) {
    const hidden = document.getElementById(hiddenId);
    if (!hidden) return;
    const dd    = hidden.closest('.custom-dd');
    if (!dd)     return;
    const panel = dd.querySelector('.custom-dd-panel') || dd._ddPanel;
    const item  = panel?.querySelector(`.custom-dd-item[data-value="${CSS.escape(value)}"]`);
    // Nilai cocok dengan opsi → pakai label opsi. Nilai TIDAK cocok (mis. hasil
    // import dengan istilah di luar daftar dropdown) → tampilkan nilai mentahnya
    // apa adanya, jangan jatuh ke placeholder (data sudah benar di hidden input).
    // Nilai kosong → pakai teks placeholder ("Select …").
    let text;
    if (item) {
        text = item.textContent.trim();
    } else if (value !== '' && value != null) {
        text = String(value);
    } else {
        text = panel?.querySelector('.custom-dd-item[data-value=""]')?.textContent.trim() || '';
    }
    _selectItem(dd, value, text);
}

/**
 * Programmatically clear all selections for a multi-select custom dropdown
 * (data-multi="true"). Counterpart to setCustomDropdownValue() for single-select.
 * @param {string} hiddenId - the id of the hidden input inside the dropdown
 */
function clearCustomDropdownMulti(hiddenId) {
    const hidden = document.getElementById(hiddenId);
    if (!hidden) return;
    const dd = hidden.closest('.custom-dd');
    if (!dd) return;
    _clearMultiSelection(dd);
}

/**
 * Programmatically select a set of values in a multi-select dropdown
 * (data-multi="true"), replacing whatever was selected before. Lets a page
 * drive a column filter from somewhere else in the UI (e.g. a summary card)
 * while keeping the dropdown itself as the single source of truth.
 * @param {string} hiddenId - the id of the hidden input inside the dropdown
 * @param {string[]|string} values - values to select; empty clears everything
 */
function setCustomDropdownMulti(hiddenId, values) {
    const hidden = document.getElementById(hiddenId);
    if (!hidden) return;
    const dd = hidden.closest('.custom-dd');
    if (!dd) return;

    // Selalu mulai dari kondisi bersih supaya centang sisa pilihan sebelumnya
    // tidak tertinggal di panel.
    _clearMultiSelection(dd);

    const list = (Array.isArray(values) ? values : String(values || '').split(','))
        .map(v => String(v).trim())
        .filter(Boolean);
    if (!list.length) return;

    const panel = dd.querySelector('.custom-dd-panel') || dd._ddPanel;
    list.forEach(val => {
        const item = panel?.querySelector(`.custom-dd-item[data-value="${CSS.escape(val)}"]`);
        if (!item) return;
        item.classList.add('bg-gray-50', 'font-medium', 'text-gray-900');
        item.querySelector('.custom-dd-check')?.classList.remove('opacity-0');
    });

    hidden.value = list.join(',');
    _updateMultiLabel(dd, list);
}
