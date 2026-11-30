(() => {
    const canvas = document.querySelector('.org-canvas');
    const board = canvas?.querySelector('.org-level-board');
    if (!board) return;

    const svg = canvas.querySelector('svg');
    const layer = svg.querySelector('g');
    const toolbar = canvas.querySelector('.org-line-toolbar');
    const cards = new Map(Array.from(board.querySelectorAll('[data-node-id]'), card => [card.dataset.nodeId, card]));
    const editable = canvas.dataset.editable === '1';
    const {state, version: initialVersion} = window.organizationChartLayout;
    const maxOffset = 12000;
    const pairKey = (from, to) => [from, to].sort().join(':');
    const systemLines = new Map();
    const paths = new Map();
    const svgNS = 'http://www.w3.org/2000/svg';
    let version = initialVersion;
    let revision = 0;
    let savedRevision = 0;
    let saving = false;
    let needsReload = false;
    let saveTimer;
    let renderFrame;
    let selectedLine;
    let cardSelection;
    let drag;

    const status = canvas.querySelector('[data-save-indicator]');
    const retry = canvas.querySelector('[data-retry]');
    const reload = canvas.querySelector('[data-reload]');

    for (const [id, card] of cards) {
        const manager = card.dataset.managerId;
        if (cards.has(manager)) {
            systemLines.set(pairKey(manager, id), {from: manager, to: id});
        }

        const photo = card.querySelector('img');
        if (photo) {
            const showInitial = () => {
                photo.hidden = true;
                photo.nextElementSibling.hidden = false;
            };
            photo.addEventListener('error', showInitial);
            if (photo.complete && !photo.naturalWidth) showInitial();
        }
    }

    function updateStatus(mode, message, action) {
        status.parentElement.className = 'org-save-indicator is-' + mode;
        status.textContent = message;
        retry.hidden = action !== 'retry';
        reload.hidden = action !== 'reload';
    }

    async function save() {
        clearTimeout(saveTimer);
        if (saving || needsReload || savedRevision === revision) return;

        const pendingRevision = revision;
        saving = true;
        updateStatus('saving', 'Menyimpan…');
        try {
            const response = await fetch(canvas.dataset.saveUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({department: canvas.dataset.department, version, state}),
            });
            if (response.status === 409 || response.status === 422 || response.status === 419) {
                needsReload = true;
                updateStatus('error', response.status === 409 ? 'Tata letak telah diubah' : 'Bagan perlu dimuat ulang', 'reload');
                return;
            }
            if (!response.ok) throw new Error('Layout save failed');

            const result = await response.json();
            version = result.version;
            savedRevision = pendingRevision;
            if (savedRevision === revision) updateStatus('saved', 'Tersimpan');
        } catch {
            updateStatus('error', 'Gagal menyimpan', 'retry');
        } finally {
            saving = false;
            if (!needsReload && revision !== pendingRevision) scheduleSave();
        }
    }

    function scheduleSave() {
        clearTimeout(saveTimer);
        saveTimer = setTimeout(save, 500);
    }

    function changed() {
        revision++;
        if (!needsReload) {
            updateStatus('saving', 'Menyimpan…');
            scheduleSave();
        }
        scheduleRender();
    }

    function visibleLines() {
        const relations = new Map();
        const hidden = new Set(state.hiddenSystemKeys);
        for (const [key, relation] of systemLines) {
            if (!hidden.has(key)) relations.set(key, {...relation, custom: false});
        }
        for (const {from, to} of state.customRelations) {
            relations.set(pairKey(from, to), {from, to, custom: true});
        }
        return relations;
    }

    function cardBoxes() {
        const origin = canvas.getBoundingClientRect();
        const boxes = new Map();
        for (const [id, card] of cards) {
            const bounds = card.getBoundingClientRect();
            const left = bounds.left - origin.left + canvas.scrollLeft;
            const top = bounds.top - origin.top + canvas.scrollTop;
            boxes.set(id, {left, top, width: bounds.width, height: bounds.height});
        }
        return boxes;
    }

    function pathFor(source, target) {
        const x1 = source.left + source.width / 2;
        const x2 = target.left + target.width / 2;
        if (Math.abs(source.top - target.top) < 2) {
            const y = Math.min(source.top, target.top) - 10;
            return 'M ' + x1 + ' ' + source.top + ' V ' + y + ' H ' + x2 + ' V ' + target.top;
        }

        const down = source.top < target.top;
        const y1 = down ? source.top + source.height : source.top;
        const y2 = down ? target.top : target.top + target.height;
        if (Math.abs(x2 - x1) <= 48) return 'M ' + x1 + ' ' + y1 + ' V ' + y2;

        const middle = (y1 + y2) / 2;
        return 'M ' + x1 + ' ' + y1 + ' V ' + middle + ' H ' + x2 + ' V ' + y2;
    }

    function makeLine(key) {
        const group = document.createElementNS(svgNS, 'g');
        group.setAttribute('class', 'org-line-group');
        const line = document.createElementNS(svgNS, 'path');
        group.append(line);

        let hit;
        if (editable) {
            hit = document.createElementNS(svgNS, 'path');
            hit.setAttribute('class', 'org-line-hit');
            hit.dataset.relationKey = key;
            group.append(hit);
        }
        layer.append(group);

        return {group, line, hit};
    }

    function render() {
        renderFrame = null;
        const boxes = cardBoxes();
        const relations = visibleLines();
        const dashed = new Set(state.dashedKeys);
        let width = canvas.clientWidth;
        let height = canvas.clientHeight;
        for (const box of boxes.values()) {
            width = Math.max(width, box.left + box.width + 24);
            height = Math.max(height, box.top + box.height + 24);
        }
        svg.style.width = Math.ceil(width) + 'px';
        svg.style.height = Math.ceil(height) + 'px';

        for (const [key, path] of paths) {
            if (relations.has(key)) continue;
            path.group.remove();
            paths.delete(key);
        }

        for (const [key, relation] of relations) {
            if (!paths.has(key)) paths.set(key, makeLine(key));
            const {line, hit} = paths.get(key);
            const coordinates = pathFor(boxes.get(relation.from), boxes.get(relation.to));
            line.setAttribute('d', coordinates);
            line.setAttribute('class', 'org-line');
            line.classList.toggle('is-custom', relation.custom);
            line.classList.toggle('is-dashed', dashed.has(key));
            line.classList.toggle('is-selected', selectedLine === key);
            hit?.setAttribute('d', coordinates);
        }

        if (selectedLine && !relations.has(selectedLine)) hideToolbar();
    }

    function scheduleRender() {
        if (renderFrame === null || renderFrame === undefined) {
            renderFrame = requestAnimationFrame(render);
        }
    }

    function setOffset(card, x) {
        card.style.transform = 'translateX(' + x + 'px)';
    }

    function applyOffsets() {
        for (const [id, card] of cards) {
            setOffset(card, Math.max(state.offsets[id]?.x ?? 0, -card.offsetLeft));
        }
    }

    function hideToolbar() {
        selectedLine = null;
        if (toolbar) {
            toolbar.hidden = true;
            toolbar.classList.remove('is-visible');
        }
        scheduleRender();
    }

    function showToolbar(key, event) {
        const bounds = canvas.getBoundingClientRect();
        selectedLine = key;
        toolbar.hidden = false;
        toolbar.classList.add('is-visible');
        const x = event.clientX - bounds.left + canvas.scrollLeft;
        const y = event.clientY - bounds.top + canvas.scrollTop;
        const size = toolbar.getBoundingClientRect();
        const above = y - size.height - 8;
        toolbar.style.left = Math.max(8, x - size.width / 2) + 'px';
        toolbar.style.top = (above < canvas.scrollTop + 8 ? y + 8 : above) + 'px';
        scheduleRender();
    }

    function deleteLine(key) {
        if (systemLines.has(key) && !state.hiddenSystemKeys.includes(key)) {
            state.hiddenSystemKeys.push(key);
        }
        state.customRelations = state.customRelations.filter(({from, to}) => pairKey(from, to) !== key);
        state.dashedKeys = state.dashedKeys.filter(value => value !== key);
        hideToolbar();
        changed();
    }

    function toggleDashed(key) {
        if (state.dashedKeys.includes(key)) {
            state.dashedKeys = state.dashedKeys.filter(value => value !== key);
        } else {
            state.dashedKeys.push(key);
        }
        changed();
    }

    function selectCard(id, action) {
        const previous = cardSelection;
        if (previous) cards.get(previous.id).classList.remove('is-' + previous.action + '-source');
        cardSelection = null;
        if (!previous || previous.action !== action) {
            cardSelection = {id, action};
            cards.get(id).classList.add('is-' + action + '-source');
            return;
        }
        if (previous.id === id) return;

        const key = pairKey(previous.id, id);
        const exists = visibleLines().has(key);
        if (action === 'connect' && !exists) {
            state.customRelations.push({from: previous.id, to: id});
            changed();
        }
        if (action === 'delete' && exists) deleteLine(key);
    }

    if (editable) {
        let cardClickTimer;
        board.addEventListener('pointerdown', event => {
            const card = event.target.closest('[data-node-id]');
            if (!card || drag || event.button !== 0 || needsReload) return;

            const id = card.dataset.nodeId;
            drag = {
                card, id, pointer: event.pointerId, startX: event.clientX,
                x: state.offsets[id]?.x ?? 0, moved: false,
            };
        });
        board.addEventListener('pointermove', event => {
            if (drag?.pointer !== event.pointerId) return;

            const distance = event.clientX - drag.startX;
            if (!drag.moved && Math.abs(distance) < 4) return;
            if (!drag.moved) {
                drag.moved = true;
                drag.card.setPointerCapture(event.pointerId);
                drag.card.classList.add('is-dragging');
                clearTimeout(cardClickTimer);
            }

            const minOffset = Math.max(-maxOffset, -drag.card.offsetLeft);
            const x = Math.max(minOffset, Math.min(maxOffset, drag.x + distance));
            state.offsets[drag.id] = {x};
            setOffset(drag.card, x);
            scheduleRender();
        });

        function endDrag(event) {
            if (drag?.pointer !== event.pointerId) return;
            drag.card.classList.remove('is-dragging');
            if (drag.moved) {
                if (event.type === 'pointercancel') {
                    state.offsets[drag.id] = {x: drag.x};
                    applyOffsets();
                    scheduleRender();
                } else {
                    changed();
                }
            }
            drag = null;
        }
        window.addEventListener('pointerup', endDrag);
        window.addEventListener('pointercancel', endDrag);
        board.addEventListener('click', event => {
            const id = event.target.closest('[data-node-id]')?.dataset.nodeId;
            if (!id || needsReload) return;
            if (event.detail === 2) cardClickTimer = setTimeout(() => selectCard(id, 'connect'), 250);
            if (event.detail === 3) {
                clearTimeout(cardClickTimer);
                selectCard(id, 'delete');
            }
        });

        layer.addEventListener('click', event => {
            const key = event.target.dataset.relationKey;
            if (!key || needsReload) return;
            if (event.detail === 3) {
                deleteLine(key);
            } else {
                showToolbar(key, event);
            }
        });
        layer.addEventListener('dblclick', event => {
            const key = event.target.dataset.relationKey;
            if (key && !needsReload) toggleDashed(key);
        });
        toolbar.addEventListener('click', event => {
            const action = event.target.closest('[data-line-action]')?.dataset.lineAction;
            if (!selectedLine || needsReload) return;
            if (action === 'dash') toggleDashed(selectedLine);
            if (action === 'delete') deleteLine(selectedLine);
        });
        canvas.addEventListener('click', event => {
            if (!event.target.closest('.org-line-hit, .org-line-toolbar')) hideToolbar();
        });

        canvas.querySelector('[data-reset-layout]').addEventListener('click', () => {
            if (needsReload) return;
            clearTimeout(cardClickTimer);
            if (cardSelection) {
                cards.get(cardSelection.id).classList.remove('is-' + cardSelection.action + '-source');
                cardSelection = null;
            }
            state.offsets = {};
            state.customRelations = [];
            state.hiddenSystemKeys = [];
            state.dashedKeys = [];
            hideToolbar();
            applyOffsets();
            changed();
        });
        retry.addEventListener('click', save);
        reload.addEventListener('click', () => {
            savedRevision = revision;
            location.reload();
        });
        window.addEventListener('beforeunload', event => {
            if (savedRevision === revision) return;
            event.preventDefault();
            event.returnValue = '';
        });
    }

    const refresh = () => {
        applyOffsets();
        scheduleRender();
    };
    if ('ResizeObserver' in window) new ResizeObserver(refresh).observe(canvas);
    else window.addEventListener('resize', refresh);
    canvas.addEventListener('scroll', scheduleRender, {passive: true});
    refresh();
})();
