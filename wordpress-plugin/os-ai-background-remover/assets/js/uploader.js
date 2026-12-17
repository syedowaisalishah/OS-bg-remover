(() => {
    'use strict';
    const ui = document.querySelector('[data-osbg-uploader]');
    if (!ui) return;
    const find = (name) => ui.querySelector(`[data-osbg-${name}]`);
    const form = find('form');
    const input = find('file');
    const original = find('original-box').querySelector('img');
    const processed = find('result-box').querySelector('img');
    const download = find('download');
    const save = find('save');
    const edit = find('edit');
    const button = find('process');
    const drop = find('drop');
    const types = ['image/jpeg', 'image/png', 'image/webp'];
    const photos = find('photos');
    const saveAll = find('save-all');
    const stop = find('stop');
    const batchLimit = 20;
    let items = [];
    let selected = 0;
    let stopped = false;
    let lastSettings = '';
    let originalUrl = '';
    let resultUrl = '';
    let inFlight = false;
    let library;

    function notify(message, kind = '') {
        const status = find('status');
        status.textContent = message;
        status.dataset.kind = kind;
    }

    function bytes(value) {
        if (!value) return '';
        if (value < 1024) return `${value} B`;
        if (value < 1048576) return `${(value / 1024).toFixed(1)} KiB`;
        return `${(value / 1048576).toFixed(1)} MiB`;
    }

    function show(img, url) {
        img.hidden = !url;
        img.previousElementSibling.hidden = Boolean(url);
        if (url) img.src = url;
        else img.removeAttribute('src');
    }

    function describe(img, node, length, extra = '') {
        const update = () => {
            if (img.hidden || !img.naturalWidth) return;
            node.textContent = [`${img.naturalWidth} × ${img.naturalHeight} px`, bytes(length), extra].filter(Boolean).join(' · ');
        };
        img.onload = update;
        if (img.complete) update();
    }

    function clearResult() {
        if (resultUrl) URL.revokeObjectURL(resultUrl);
        resultUrl = '';
        show(processed, '');
        find('output-meta').textContent = '';
        download.hidden = true;
        download.removeAttribute('href');
        save.hidden = true;
        edit.hidden = true;
        edit.removeAttribute('href');
    }

    function canSave(item) {
        return item?.result?.record && !item.attachment && item.result.blob.size <= osbgUpload.saveLimit;
    }

    function refreshPicker() {
        photos.replaceChildren(...items.map((item, index) => {
            const label = item.attachment ? 'Saved' : item.result ? 'Ready' : item.error ? 'Failed' : 'Waiting';
            return new Option(`${item.name} · ${label}`, index);
        }));
        photos.value = selected;
        find('photo-picker').hidden = items.length < 2;
        saveAll.hidden = items.length < 2 || !items.some(canSave);
    }

    function preview(index) {
        selected = index;
        const item = items[index];
        photos.value = index;
        if (originalUrl) URL.revokeObjectURL(originalUrl);
        originalUrl = item?.file ? URL.createObjectURL(item.file) : '';
        clearResult();
        show(original, originalUrl || item?.url || '');
        find('source').textContent = item?.name || 'No image selected';
        find('input-meta').textContent = '';
        if (item) describe(original, find('input-meta'), item.bytes);
        if (!item?.result) return;
        const { blob, name, duration } = item.result;
        resultUrl = URL.createObjectURL(blob);
        show(processed, resultUrl);
        describe(processed, find('output-meta'), blob.size, duration ? `${(duration / 1000).toFixed(2)} s` : '');
        download.href = resultUrl;
        download.download = name;
        download.hidden = false;
        save.hidden = !canSave(item);
        if (item.attachment?.edit) {
            edit.href = item.attachment.edit;
            edit.hidden = false;
        }
    }

    function choose(next) {
        if (inFlight) return;
        items = next;
        selected = 0;
        lastSettings = '';
        refreshPicker();
        preview(0);
        button.disabled = !items.length;
        updateProcessLabel();
        notify('');
    }

    function chooseFiles(files) {
        const valid = Array.from(files).filter((file) => (
            (!file.type || types.includes(file.type)) && /\.(jpe?g|png|webp)$/i.test(file.name)
            && file.size > 0 && file.size <= osbgUpload.limit
        ));
        if (!valid.length) {
            notify('Choose a non-empty JPEG, PNG or WebP within the upload limit.', 'error');
            return;
        }
        choose(valid.slice(0, batchLimit).map((file) => ({ file, name: file.name, bytes: file.size })));
        const skipped = files.length - items.length;
        if (skipped) notify(`${skipped} skipped. Select up to ${batchLimit} supported photos within the upload limit.`, 'error');
    }

    function options() {
        const transparent = form.elements.background_type.value === 'transparent';
        const jpeg = form.elements.format.querySelector('[value="JPEG"]') || Array.from(form.elements.format.options).find((item) => item.value === 'JPEG');
        jpeg.disabled = transparent;
        if (transparent && form.elements.format.value === 'JPEG') form.elements.format.value = 'PNG';
        find('color').hidden = form.elements.background_type.value !== 'custom';
        ui.querySelectorAll('[data-osbg-dimension]').forEach((item) => {
            item.hidden = form.elements.dimension_mode.value !== 'custom';
        });
        updateProcessLabel();
    }

    function busy(value) {
        inFlight = value;
        button.disabled = value || !items.length;
        photos.disabled = value;
        saveAll.disabled = value;
        save.disabled = value;
        find('browse').disabled = value;
        find('media').disabled = value;
        form.querySelectorAll('.osbg-fields input, .osbg-fields select').forEach((field) => { field.disabled = value; });
        form.querySelector('[type="reset"]').disabled = value;
        find('spinner').classList.toggle('is-active', value);
        ui.setAttribute('aria-busy', String(value));
    }

    async function errorMessage(response) {
        try {
            const payload = await response.json();
            return payload.data?.message || 'The request could not be completed. Reload the page and try again.';
        } catch {
            return 'WordPress did not return a valid response. Check its upload limits and server logs.';
        }
    }

    function request(action) {
        const data = new FormData();
        data.set('action', action);
        data.set('nonce', osbgUpload.nonce);
        return data;
    }

    find('browse').addEventListener('click', () => input.click());
    input.addEventListener('change', () => {
        chooseFiles(input.files);
        input.value = '';
    });
    ['dragover', 'dragenter'].forEach((event) => drop.addEventListener(event, (e) => {
        e.preventDefault();
        if (!inFlight) drop.classList.add('is-dragging');
    }));
    drop.addEventListener('dragleave', (e) => {
        if (!drop.contains(e.relatedTarget)) drop.classList.remove('is-dragging');
    });
    drop.addEventListener('drop', (e) => {
        e.preventDefault();
        drop.classList.remove('is-dragging');
        if (!inFlight) chooseFiles(e.dataTransfer.files);
    });

    find('media').addEventListener('click', () => {
        if (!library) {
            library = wp.media({ title: 'Choose photos', button: { text: 'Use Photos' }, library: { type: 'image' }, multiple: true });
            library.on('select', () => {
                const selection = library.state().get('selection').toJSON();
                const valid = selection.filter((item) => types.includes(item.mime));
                choose(valid.slice(0, batchLimit).map((item) => ({
                    id: item.id, name: item.filename, url: item.url, bytes: Number(item.filesizeInBytes) || 0,
                })));
                if (items.length !== selection.length) notify(`Choose up to ${batchLimit} JPEG, PNG or WebP attachments.`, 'error');
            });
        }
        library.open();
    });

    form.addEventListener('reset', () => {
        choose([]);
        setTimeout(options, 0);
    });
    form.addEventListener('change', options);
    options();

    photos.addEventListener('change', () => {
        preview(Number(photos.value));
        const item = items[selected];
        notify(item.error || (item.attachment ? `Saved as Media Library attachment #${item.attachment.id}.` : ''), item.error ? 'error' : '');
    });
    stop.addEventListener('click', () => {
        stopped = true;
        stop.disabled = true;
        notify('Stopping after the current photo…');
    });

    function processingFields() {
        const fields = form.elements;
        const values = Object.fromEntries(['model', 'format', 'quality', 'padding'].map((key) => [key, fields[key].value]));
        values.background = { white: '#FFFFFF', transparent: 'transparent', custom: fields.color.value }[fields.background_type.value];
        if (fields.dimension_mode.value === 'custom') {
            ['width', 'height'].forEach((key) => {
                if (fields[key].value) values[key] = fields[key].value;
            });
        }
        ['maintain_aspect_ratio', 'center_subject'].forEach((key) => values[key] = String(fields[key].checked));
        return values;
    }

    function canContinue(settings) {
        return lastSettings === settings && items.some((item) => item.result) && items.some((item) => !item.result);
    }

    function updateProcessLabel() {
        if (canContinue(JSON.stringify(processingFields()))) {
            button.textContent = `Process Remaining (${items.filter((item) => !item.result).length})`;
        } else {
            button.textContent = items.length > 1 ? `Remove Backgrounds (${items.length})` : 'Remove Background';
        }
    }

    async function processPhoto(item, values) {
        const data = request('osbg_process');
        if (item.file) data.set('image', item.file);
        else data.set('attachment_id', item.id);
        Object.entries(values).forEach(([key, value]) => data.set(key, value));
        let response;
        for (let attempt = 0; attempt < 3; attempt++) {
            response = await fetch(osbgUpload.url, { method: 'POST', body: data });
            if (response.status !== 429 || attempt === 2 || stopped) break;
            const seconds = Math.min(60, Math.max(1, Number(response.headers.get('Retry-After')) || 5));
            notify(`Backend busy. Retrying ${item.name} in ${seconds}s…`);
            await response.body?.cancel();
            for (let elapsed = 0; elapsed < seconds && !stopped; elapsed++) {
                await new Promise((resolve) => setTimeout(resolve, 1000));
            }
            if (stopped) return;
        }
        if (!response.ok) throw new Error(await errorMessage(response));
        const blob = await response.blob();
        if (!types.includes(blob.type) || !blob.size || !response.headers.has('X-OSBG-Filename')) {
            throw new Error('WordPress did not return an image.');
        }
        item.result = {
            blob, name: decodeURIComponent(response.headers.get('X-OSBG-Filename')),
            record: Number(response.headers.get('X-OSBG-Record')),
            duration: Number(response.headers.get('X-OSBG-Duration')),
        };
        item.bytes = Number(response.headers.get('X-OSBG-Input-Bytes')) || item.bytes;
        const reused = Number(response.headers.get('X-OSBG-Saved'));
        if (reused) item.attachment = { id: reused };
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!items.length || inFlight) return;
        if (form.elements.dimension_mode.value === 'custom' && !form.elements.width.value && !form.elements.height.value) {
            notify('Enter a width, a height, or both.', 'error');
            return;
        }
        const values = processingFields();
        const settings = JSON.stringify(values);
        if (!canContinue(settings)) {
            items.forEach((item) => { delete item.result; delete item.attachment; delete item.error; });
        }
        lastSettings = settings;
        stopped = false;
        stop.disabled = false;
        stop.hidden = items.length < 2;
        busy(true);
        try {
            for (const [index, item] of items.entries()) {
                if (stopped) break;
                if (item.result) continue;
                delete item.error;
                refreshPicker();
                preview(index);
                notify(items.length === 1 ? 'Removing background…' : `Processing ${index + 1} of ${items.length}: ${item.name}`);
                try {
                    await processPhoto(item, values);
                } catch (error) {
                    item.error = error.message || 'Processing failed.';
                }
            }
            const done = items.filter((item) => item.result).length;
            const failed = items.filter((item) => item.error).length;
            const firstResult = items.findIndex((item) => item.result);
            preview(Math.max(0, firstResult));
            refreshPicker();
            updateProcessLabel();
            if (items.length === 1) {
                const item = items[0];
                const message = item.error || (item.attachment ? `Reused Media Library attachment #${item.attachment.id}.`
                    : !canSave(item) ? 'Processed image ready to download.' : 'Processed image ready.');
                notify(message, item.error ? 'error' : 'success');
            } else {
                notify(`${done} of ${items.length} photos ready${failed ? `, ${failed} failed` : ''}${stopped ? ' · stopped' : ''}.`, failed ? 'error' : 'success');
            }
        } finally {
            stop.hidden = true;
            busy(false);
        }
    });

    async function savePhoto(item) {
        const data = request('osbg_save');
        data.set('record', item.result.record);
        data.set('image', item.result.blob, item.result.name);
        const response = await fetch(osbgUpload.url, { method: 'POST', body: data });
        if (!response.ok) throw new Error(await errorMessage(response));
        const payload = await response.json();
        if (!payload.success) throw new Error(payload.data?.message || 'The image could not be saved.');
        item.attachment = payload.data;
        delete item.error;
    }

    async function savePhotos(selection) {
        const pending = selection.filter(canSave);
        if (!pending.length || inFlight) return;
        busy(true);
        let saved = 0;
        try {
            for (const item of pending) {
                notify(`Saving ${item.name}…`);
                try {
                    await savePhoto(item);
                    saved++;
                } catch (error) {
                    item.error = error.message || 'Saving failed.';
                }
            }
            refreshPicker();
            preview(selected);
            const message = pending.length === 1
                ? pending[0].error || `Saved as Media Library attachment #${pending[0].attachment.id}.`
                : `Saved ${saved} of ${pending.length} photos to the Media Library.`;
            notify(message, saved === pending.length ? 'success' : 'error');
        } finally {
            busy(false);
        }
    }

    save.addEventListener('click', () => savePhotos([items[selected]]));
    saveAll.addEventListener('click', () => savePhotos(items));
})();
