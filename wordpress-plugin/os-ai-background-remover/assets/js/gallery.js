(() => {
    'use strict';
    document.querySelectorAll('[data-osbg-gallery]').forEach((panel) => {
        const summary = panel.querySelector('[data-gallery-summary]');
        const message = panel.querySelector('[data-gallery-feedback]');
        let timer;
        let busy = false;
        let active = Number(summary.dataset.active);

        async function request(operation, image = '') {
            const body = new URLSearchParams({
                action: 'osbg_gallery', nonce: osbgGallery.nonce, product: panel.dataset.osbgGallery,
                operation, image,
            });
            const response = await fetch(osbgGallery.url, { method: 'POST', body });
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.data?.message || 'The gallery request failed.');
            return result.data;
        }

        function update(data) {
            const counts = data.counts;
            const words = {pending:'Waiting', processing:'Working now', completed:'White background saved', failed:'Needs a look', conflict:'Needs a look', cancelled:'Stopped', skipped:'Left as it is', preview:'Waiting'};
            summary.textContent = counts.completed + ' whitened · ' + counts.pending + ' waiting · ' + counts.processing + ' working now · ' + ((counts.failed || 0) + (counts.conflict || 0)) + ' need a look';
            panel.querySelectorAll('[data-gallery-image]').forEach((element) => {
                const job = data.images[element.dataset.galleryImage];
                if (job && element.textContent !== 'Stays as it is') {
                    element.textContent = (words[job.status] || job.status) + (job.error ? ' · ' + job.error : '');
                }
            });
            active = counts.pending + counts.processing;
        }

        function poll() {
            clearTimeout(timer);
            if (!active) return;
            timer = setTimeout(async () => {
                if (busy || document.hidden) return poll();
                try {
                    const data = await request('status');
                    update(data);
                    if (!active && panel.hasAttribute('data-refresh')) window.location.reload();
                } catch (error) {
                    message.textContent = error.message;
                }
                poll();
            }, 6000);
        }

        panel.addEventListener('click', async (event) => {
            const button = event.target.closest('[data-operation]');
            if (!button || busy) return;
            const operation = button.dataset.operation;
            const image = button.dataset.image || '';
            if (panel.hasAttribute('data-editor')) {
                const dirty = window.wp?.data?.select('core/editor')?.isEditedPostDirty?.();
                if (dirty || !window.confirm('Save any unsaved product gallery changes before continuing. Continue with the saved gallery?')) {
                    message.textContent = 'Save the product, then try again.';
                    return;
                }
            }
            if ((operation === 'queue' || operation === 'retry' || operation === 'restore') && !image &&
                !window.confirm(operation === 'restore' ? 'Restore eligible original references for this product?' : 'Queue the eligible images for this product?')) return;
            busy = true;
            button.disabled = true;
            message.textContent = 'Updating gallery jobs…';
            try {
                const data = await request(operation, image);
                update(data);
                if (operation === 'restore') {
                    message.textContent = data.result.count + ' restored. ' + data.result.errors.join(' ');
                    if (data.result.count && !data.result.errors.length && panel.hasAttribute('data-refresh')) window.location.reload();
                } else {
                    message.textContent = data.result ? data.result + (operation === 'cancel' ? ' cancelled.' : ' queued.') : 'No eligible jobs changed.';
                }
            } catch (error) {
                message.textContent = error.message;
            } finally {
                busy = false;
                button.disabled = false;
                poll();
            }
        });
        poll();
    });
})();
