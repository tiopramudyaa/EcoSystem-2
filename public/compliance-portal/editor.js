window.setupComplianceArticleMedia = ({ area, wrap, body, load, exec, sync, uploadUrl, previewUrl, token }) => {
    const tools = document.createElement('div');
    tools.className = 'cp-article-tools';
    tools.innerHTML = `<div>
        <input data-url aria-label="Media URL" placeholder="Image, document or video URL">
        <input data-caption aria-label="Caption" placeholder="Caption or link text">
        <label>Width <input data-width type="range" min="20" max="100" step="5" value="100"></label>
    </div><div>
        <button type="button" class="rt-btn" data-action="link">Insert link</button>
        <button type="button" class="rt-btn" data-action="image">Insert image</button>
        <button type="button" class="rt-btn" data-action="embed">Insert embed</button>
        <button type="button" class="rt-btn" data-action="upload">Upload image</button>
        <button type="button" class="rt-btn" data-action="resize">Resize selected image</button>
        <button type="button" class="rt-btn" data-action="source" aria-pressed="false">HTML source</button>
        <button type="button" class="rt-btn" data-action="preview">Preview</button>
        <input type="file" accept="image/jpeg,image/png,image/gif,image/webp" hidden aria-label="Choose article image">
    </div><p role="status"></p>`;
    wrap.querySelector('.rt-bar').after(tools);
    const source = document.createElement('textarea');
    source.className = 'cp-article-source';
    source.setAttribute('aria-label', 'Article HTML source');
    const preview = document.createElement('div');
    preview.className = 'cp-article-preview cp-article-media';
    preview.setAttribute('aria-label', 'Article preview');
    body.classList.add('cp-article-media');
    body.after(source, preview);
    const url = tools.querySelector('[data-url]');
    const caption = tools.querySelector('[data-caption]');
    const width = tools.querySelector('[data-width]');
    const file = tools.querySelector('input[type=file]');
    const status = tools.querySelector('[role=status]');
    const sourceButton = tools.querySelector('[data-action=source]');
    let selection = null;
    let selectedImage = null;

    const setMode = editingSource => {
        source.hidden = !editingSource;
        body.hidden = editingSource;
        sourceButton.setAttribute('aria-pressed', String(editingSource));
    };
    const request = async (endpoint, data) => {
        const response = await fetch(endpoint, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: data });
        if (!response.ok) {
            const error = await response.json().catch(() => ({}));
            throw new Error(error.message || 'Media could not be loaded.');
        }
        return response.json();
    };
    const sanitized = async content => (await request(previewUrl, new URLSearchParams({ content }))).html;
    const insert = async element => {
        const safe = await sanitized(element.outerHTML);
        if (!safe || (element.tagName === 'IFRAME' && !safe.includes('<iframe'))) {
            throw new Error('Use a supported image or embed URL.');
        }
        if (!source.hidden) {
            source.value += safe;
            area.value = source.value;
        } else {
            body.focus();
            if (selection && body.contains(selection.commonAncestorContainer)) {
                const current = window.getSelection();
                current.removeAllRanges();
                current.addRange(selection);
            }
            exec('insertHTML', safe);
        }
    };
    const validUrl = (value, image = false) => {
        if (image && /^\/compliance\/media\/[a-f0-9]{64}\.(jpg|png|gif|webp)$/.test(value)) return value;
        const target = new URL(value);
        if (!['http:', 'https:'].includes(target.protocol) && (image || target.protocol !== 'mailto:')) throw new Error('Enter a valid media URL.');
        return target.href;
    };
    const insertImage = value => {
        const figure = document.createElement('figure');
        const image = document.createElement('img');
        image.setAttribute('src', validUrl(value, true));
        image.dataset.width = width.value;
        image.alt = caption.value.trim();
        figure.append(image);
        if (image.alt !== '') {
            const label = document.createElement('figcaption');
            label.textContent = image.alt;
            figure.append(label);
        }
        return insert(figure);
    };
    body.addEventListener('mouseup', event => {
        const current = window.getSelection();
        if (current.rangeCount && body.contains(current.anchorNode)) selection = current.getRangeAt(0).cloneRange();
        selectedImage = event.target.closest('img');
        if (selectedImage) width.value = selectedImage.dataset.width || '100';
    });
    body.addEventListener('keyup', () => {
        const current = window.getSelection();
        if (current.rangeCount && body.contains(current.anchorNode)) selection = current.getRangeAt(0).cloneRange();
    });
    source.addEventListener('input', () => { area.value = source.value; });
    area.addEventListener('cs:set', () => {
        preview.hidden = true;
        preview.replaceChildren();
        status.textContent = '';
        selection = null;
        selectedImage = null;
        file.value = '';
        url.value = '';
        caption.value = '';
        width.value = '100';
        setMode(false);
    });
    tools.addEventListener('click', async event => {
        const button = event.target.closest('[data-action]');
        if (!button) return;
        status.textContent = '';
        button.disabled = true;
        try {
            switch (button.dataset.action) {
                case 'source':
                    if (source.hidden) {
                        source.value = area.value;
                        setMode(true);
                        source.focus();
                    } else {
                        load(await sanitized(source.value));
                        setMode(false);
                        body.focus();
                    }
                    break;
                case 'preview':
                    preview.innerHTML = await sanitized(area.value);
                    preview.hidden = false;
                    break;
                case 'upload':
                    file.click();
                    break;
                case 'resize':
                    if (!selectedImage || !body.contains(selectedImage) || !source.hidden) throw new Error('Select an image in the editor first.');
                    selectedImage.dataset.width = width.value;
                    selectedImage.style.width = width.value + '%';
                    sync();
                    break;
                case 'image':
                    await insertImage(url.value.trim());
                    break;
                case 'embed': {
                    const frame = document.createElement('iframe');
                    frame.setAttribute('src', validUrl(url.value.trim(), true));
                    frame.title = caption.value.trim() || 'Compliance media';
                    await insert(frame);
                    break;
                }
                case 'link': {
                    const link = document.createElement('a');
                    link.href = validUrl(url.value.trim());
                    link.textContent = caption.value.trim() || link.href;
                    await insert(link);
                    break;
                }
            }
        } catch (error) {
            status.textContent = error.message;
        } finally {
            button.disabled = false;
        }
    });
    file.addEventListener('change', async () => {
        if (!file.files.length) return;
        status.textContent = 'Uploading…';
        try {
            const data = new FormData();
            data.append('image', file.files[0]);
            const uploaded = await request(uploadUrl, data);
            await insertImage(uploaded.url);
            status.textContent = 'Image inserted.';
        } catch (error) {
            status.textContent = error.message;
        } finally {
            file.value = '';
        }
    });

    preview.hidden = true;
    setMode(false);

    return () => source.hidden
        ? body.textContent.trim() === '' && !body.querySelector('img,iframe')
        : !/<(?:img|iframe)\b/i.test(source.value) && source.value.replace(/<[^>]*>/g, '').trim() === '';
};
