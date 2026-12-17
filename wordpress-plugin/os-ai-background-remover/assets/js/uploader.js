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
    let source = null;
    let result = null;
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
        result = null;
        show(processed, '');
        find('output-meta').textContent = '';
        download.hidden = true;
        download.removeAttribute('href');
        save.hidden = true;
        edit.hidden = true;
        edit.removeAttribute('href');
    }

    function choose(next) {
        if (inFlight) return;
        if (originalUrl) URL.revokeObjectURL(originalUrl);
        originalUrl = '';
        clearResult();
        source = next;
        if (next?.file) originalUrl = URL.createObjectURL(next.file);
        show(original, originalUrl || next?.url || '');
        find('source').textContent = next?.name || 'No image selected';
        find('input-meta').textContent = '';
        if (next) describe(original, find('input-meta'), next.bytes);
        button.disabled = !next;
        notify('');
    }

    function chooseFile(file) {
        if (!file) return;
        if ((file.type && !types.includes(file.type)) || !/\.(jpe?g|png|webp)$/i.test(file.name)) {
            notify('Choose a JPEG, PNG or WebP image.', 'error');
            return;
        }
        if (file.size > osbgUpload.limit || file.size === 0) {
            notify('The file is empty or exceeds the upload limit.', 'error');
            return;
        }
        choose({ file, name: file.name, bytes: file.size });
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
    }

    function busy(value) {
        inFlight = value;
        button.disabled = value || !source;
        save.disabled = value;
        find('browse').disabled = value;
        find('media').disabled = value;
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
        chooseFile(input.files[0]);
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
        if (!inFlight) chooseFile(e.dataTransfer.files[0]);
    });

    find('media').addEventListener('click', () => {
        if (!library) {
            library = wp.media({ title: 'Choose an image', button: { text: 'Use Image' }, library: { type: 'image' }, multiple: false });
            library.on('select', () => {
                const item = library.state().get('selection').first()?.toJSON();
                if (!item || !types.includes(item.mime)) {
                    notify('Choose a JPEG, PNG or WebP attachment.', 'error');
                    return;
                }
                choose({ id: item.id, name: item.filename, url: item.url, bytes: Number(item.filesizeInBytes) || 0 });
            });
        }
        library.open();
    });

    form.addEventListener('reset', () => {
        choose(null);
        setTimeout(options, 0);
    });
    form.addEventListener('change', options);
    options();

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!source || inFlight) return;
        if (form.elements.dimension_mode.value === 'custom' && !form.elements.width.value && !form.elements.height.value) {
            notify('Enter a width, a height, or both.', 'error');
            return;
        }
        clearResult();
        busy(true);
        notify('Removing background…');
        try {
            const fields = form.elements;
            const data = request('osbg_process');
            if (source.file) data.set('image', source.file);
            else data.set('attachment_id', source.id);
            ['model', 'format', 'quality', 'padding'].forEach((key) => data.set(key, fields[key].value));
            const background = { white: '#FFFFFF', transparent: 'transparent', custom: fields.color.value };
            data.set('background', background[fields.background_type.value]);
            if (fields.dimension_mode.value === 'custom') {
                ['width', 'height'].forEach((key) => {
                    if (fields[key].value) data.set(key, fields[key].value);
                });
            }
            ['maintain_aspect_ratio', 'center_subject'].forEach((key) => data.set(key, String(fields[key].checked)));
            const response = await fetch(osbgUpload.url, { method: 'POST', body: data });
            if (!response.ok) throw new Error(await errorMessage(response));
            const blob = await response.blob();
            if (!types.includes(blob.type) || !blob.size || !response.headers.has('X-OSBG-Filename')) {
                throw new Error('WordPress did not return an image.');
            }
            const name = decodeURIComponent(response.headers.get('X-OSBG-Filename'));
            const record = Number(response.headers.get('X-OSBG-Record'));
            const saved = Number(response.headers.get('X-OSBG-Saved'));
            const duration = Number(response.headers.get('X-OSBG-Duration'));
            result = { blob, name, record };
            resultUrl = URL.createObjectURL(blob);
            show(processed, resultUrl);
            describe(original, find('input-meta'), Number(response.headers.get('X-OSBG-Input-Bytes')) || source.bytes);
            describe(processed, find('output-meta'), blob.size, duration ? `${(duration / 1000).toFixed(2)} s` : '');
            download.href = resultUrl;
            download.download = name;
            download.hidden = false;
            save.hidden = !record || blob.size > osbgUpload.saveLimit;
            notify(saved ? `Reused Media Library attachment #${saved}.` : save.hidden ? 'Processed image ready to download. It exceeds the Media Library upload limit.' : 'Processed image ready.', 'success');
        } catch (error) {
            notify(error.message || 'Processing failed.', 'error');
        } finally {
            busy(false);
        }
    });

    save.addEventListener('click', async () => {
        if (!result || !result.record || inFlight) return;
        busy(true);
        notify('Saving to Media Library…');
        try {
            const data = request('osbg_save');
            data.set('record', result.record);
            data.set('image', result.blob, result.name);
            const response = await fetch(osbgUpload.url, { method: 'POST', body: data });
            if (!response.ok) throw new Error(await errorMessage(response));
            const payload = await response.json();
            if (!payload.success) throw new Error(payload.data?.message || 'The image could not be saved.');
            save.hidden = true;
            if (payload.data.edit) {
                edit.href = payload.data.edit;
                edit.hidden = false;
            }
            notify(`Saved as Media Library attachment #${payload.data.id}.`, 'success');
        } catch (error) {
            notify(error.message || 'Saving failed.', 'error');
        } finally {
            busy(false);
        }
    });
})();
