(() => {
    'use strict';
    const panel = document.querySelector('[data-osbg-bulk]');
    if (!panel) return;
    const message = panel.querySelector('[data-bulk-feedback]');
    const campaign = panel.dataset.campaign;
    let busy = false;

    async function request(operation, body = new FormData()) {
        body.set('action', 'osbg_campaign');
        body.set('operation', operation);
        body.set('nonce', osbgBulk.nonce);
        body.set('campaign', campaign);
        const response = await fetch(osbgBulk.url, { method: 'POST', body });
        const payload = await response.json();
        if (!response.ok || !payload.success) throw new Error(payload.data?.message || 'Campaign request failed.');
        return payload.data;
    }

    if (campaign === '0') {
        const form = panel.querySelector('[data-campaign-create]');
        const chosen = new Map();
        const draw = () => {
            const holder = form.querySelector('[data-selected-products]');
            holder.replaceChildren(...Array.from(chosen, ([id, product]) => {
                const button = document.createElement('button');
                button.className = 'button';
                button.type = 'button';
                button.textContent = product.name + ' ×';
                button.addEventListener('click', () => { chosen.delete(id); draw(); });
                return button;
            }));
        };
        form.elements.scope.addEventListener('change', () => {
            const scope = form.elements.scope.value;
            form.querySelectorAll('[data-scope]').forEach(node => { node.hidden = node.dataset.scope !== scope; });
            form.querySelector('[data-create-mode=create]').textContent = {store:'Scan Entire Store', products:'Scan Selected Products', categories:'Scan Selected Categories'}[scope];
        });
        form.querySelector('[data-search-products]').addEventListener('click', async () => {
            const data = new FormData();
            data.set('search', form.querySelector('[data-product-search]').value);
            try {
                const results = await request('search', data);
                const holder = form.querySelector('[data-product-results]');
                holder.replaceChildren(...results.map(product => {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'button';
                    button.textContent = product.name + ' #' + product.id + (product.sku ? ' · ' + product.sku : '');
                    button.addEventListener('click', () => { chosen.set(product.id, product); draw(); });
                    return button;
                }));
                if (!results.length) holder.textContent = 'No editable products matched.';
            } catch (error) { message.textContent = error.message; }
        });
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (busy) return;
            busy = true;
            const mode = event.submitter?.dataset.createMode || 'create';
            message.textContent = mode === 'draft' ? 'Saving draft…' : 'Creating a dry-run scan…';
            try {
                const data = new FormData(form);
                chosen.forEach((product, id) => data.append('products[]', id));
                const result = await request(mode, data);
                window.location.assign(result.url);
            } catch (error) { message.textContent = error.message; }
            finally { busy = false; }
        });
        return;
    }

    const states = {
        scan:['draft'], start:['ready'], pause:['queued','processing'], resume:['paused'],
        cancel:['draft','scanning','ready','queued','processing','paused'],
        retry:['completed_errors','completed','failed','paused'],
        restore:['completed','completed_errors','cancelled','restore_errors','failed'],
    };
    function render(report) {
        const counts = report.counts;
        const stats = report.scan;
        const status = report.status.replaceAll('_', ' ');
        panel.querySelector('[data-campaign-status]').textContent = status.charAt(0).toUpperCase() + status.slice(1);
        panel.querySelector('[data-campaign-progress]').value = report.percent;
        panel.querySelector('[data-campaign-metrics]').replaceChildren(...Object.entries({
            'Products scanned':stats.products, 'Products with galleries':stats.products_with_galleries,
            'Products with eligible images':stats.eligible_products, 'Gallery references':stats.references,
            'Featured images protected':stats.featured, 'Previously processed':stats.previously_processed,
            'Unique eligible attachments':stats.unique_sources, 'Eligible jobs':report.eligible,
            'Pending':(counts.pending || 0) + (counts.preview || 0), 'Active':counts.processing,
            'Completed':counts.completed, 'Reused':report.reused, 'Failed':(counts.failed || 0) + (counts.conflict || 0),
            'Cancelled':counts.cancelled, 'Excluded or skipped':(counts.excluded || 0) + (counts.skipped || 0),
            'Unsupported':stats.unsupported, 'Missing':stats.missing, 'Oversized':stats.oversized,
            'Restored':counts.restored, 'Restore conflicts':counts.restore_conflict,
        }).map(([label,value]) => {
            const card = document.createElement('div');
            card.className = 'osbg-card';
            const title = document.createElement('div');
            title.className = 'osbg-label';
            title.textContent = label;
            const count = document.createElement('strong');
            count.textContent = (value || 0).toLocaleString();
            card.append(title,count);
            return card;
        }));
        const storage = (2 * (stats.input_bytes || 0) / 1048576).toFixed(1);
        panel.querySelector('[data-campaign-estimates]').textContent =
            (report.status === 'ready' && !report.eligible ? 'No eligible references found. ' : '') + report.percent + '% of eligible jobs terminal · ' + report.elapsed_seconds + ' s elapsed · ' +
            (report.average_ms / 1000).toFixed(1) + ' s average per successful job · ' +
            (report.eta_seconds === null ? 'ETA unavailable' : Math.ceil(report.eta_seconds / 60) + ' min estimated remaining') +
            ' · ' + storage + ' MiB estimated before reuse · ' + (report.storage_bytes / 1048576).toFixed(1) + ' MiB recorded for new files and measured thumbnails' +
            (report.recent_products.length ? ' · Recent product IDs: ' + report.recent_products.join(', ') : '');
        panel.querySelectorAll('[data-campaign-operation]').forEach(button => {
            const operation = button.dataset.campaignOperation;
            button.hidden = !states[operation].includes(report.status) ||
                (operation === 'start' && !report.eligible) ||
                (operation === 'retry' && !(counts.failed || counts.conflict)) ||
                (operation === 'restore' && !(counts.completed || counts.restore_conflict));
        });
    }

    panel.addEventListener('click', async event => {
        const button = event.target.closest('[data-campaign-operation]');
        if (!button || busy) return;
        const op = button.dataset.campaignOperation;
        const prompts = {
            start:'Start processing the eligible references found by this scan?',
            cancel:'Cancel pending work and keep results already applied?',
            restore:'Restore the original references changed by this campaign?',
        };
        if (prompts[op] && !window.confirm(prompts[op])) return;
        busy = true;
        button.disabled = true;
        try {
            const data = new FormData();
            if (button.dataset.job) data.set('job', button.dataset.job);
            render(await request(op, data));
            message.textContent = 'Campaign updated.';
        } catch (error) { message.textContent = error.message; }
        finally { busy = false; button.disabled = false; }
    });

    async function poll() {
        if (!busy && !document.hidden) {
            try { render(await request('status')); }
            catch (error) { message.textContent = error.message; }
        }
        setTimeout(poll, 8000);
    }
    poll();
})();
