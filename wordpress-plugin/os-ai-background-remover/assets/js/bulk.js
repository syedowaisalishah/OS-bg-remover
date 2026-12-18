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
        const whiten = panel.querySelector('[data-whiten-store]');
        if (whiten) {
            whiten.addEventListener('click', async () => {
                if (busy) return;
                busy = true;
                message.textContent = 'Finding gallery photos. Front photos stay unchanged.';
                try {
                    const data = new FormData();
                    data.set('name', 'Store gallery backgrounds');
                    data.set('scope', 'store');
                    data.set('mode', 'unprocessed');
                    data.set('autostart', '1');
                    data.set('model', 'u2net-product');
                    data.set('background', '#FFFFFF');
                    data.set('format', 'JPEG');
                    data.set('quality', '95');
                    data.set('batch', '50');
                    data.set('retries', '3');
                    data.set('retry_delay', '30');
                    data.set('timeout', '180');
                    data.set('reserve_mb', '256');
                    ['publish', 'draft', 'private'].forEach((status) => data.append('statuses[]', status));
                    ['simple', 'variable', 'grouped', 'external'].forEach((type) => data.append('types[]', type));
                    const result = await request('create', data);
                    window.location.assign(result.url);
                } catch (error) { message.textContent = error.message; }
                finally { busy = false; }
            });
        }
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
    const stories = {
        scanning:'Finding gallery photos. Front photos are skipped.',
        ready:'Found the gallery photos. Front photos are not in this list.',
        queued:'Whitening gallery photos. Leave this page open.',
        processing:'Whitening gallery photos. Leave this page open.',
        completed:'Finished. Front photos were left as they were.',
        completed_errors:'Finished. A few gallery photos need a look.',
        paused:'Paused. Photos already whitened stay whitened.',
        cancelled:'Stopped. Photos already whitened stay whitened.',
        failed:'Stopped before it finished.',
    };
    function card(label, value) {
        const node = document.createElement('div');
        node.className = 'osbg-card';
        const title = document.createElement('div');
        title.className = 'osbg-label';
        title.textContent = label;
        const count = document.createElement('strong');
        count.textContent = (value || 0).toLocaleString();
        node.append(title, count);
        return node;
    }
    function render(report) {
        const counts = report.counts;
        const stats = report.scan;
        const waiting = (counts.pending || 0) + (counts.preview || 0);
        const trouble = (counts.failed || 0) + (counts.conflict || 0);
        const done = counts.completed || 0;
        panel.querySelector('[data-campaign-status]').textContent = stories[report.status] || report.status;
        panel.querySelector('[data-campaign-progress]').value = report.percent;
        panel.querySelector('[data-campaign-metrics]').replaceChildren(
            card('Front photos kept', stats.featured),
            card('Gallery photos done', done),
            card('Still waiting', waiting),
            card('Needs a look', trouble)
        );
        const left = report.eta_seconds === null ? '' : ' About ' + Math.ceil(report.eta_seconds / 60) + ' minutes left.';
        panel.querySelector('[data-campaign-estimates]').textContent = report.status === 'ready' && !report.eligible
            ? 'No gallery photos need a white background.'
            : done.toLocaleString() + ' of ' + (report.eligible || 0).toLocaleString() + ' gallery photos have a white background.' + left;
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
            start:'Whiten these gallery photos now? Front photos stay as they are.',
            cancel:'Stop the photos still waiting? Photos already whitened stay whitened.',
            restore:'Put the original gallery photos back?',
        };
        if (prompts[op] && !window.confirm(prompts[op])) return;
        busy = true;
        button.disabled = true;
        try {
            const data = new FormData();
            if (button.dataset.job) data.set('job', button.dataset.job);
            render(await request(op, data));
            message.textContent = 'Updated.';
        } catch (error) { message.textContent = error.message; }
        finally { busy = false; button.disabled = false; }
    });

    let started = false;
    async function poll() {
        if (!busy && !document.hidden) {
            try {
                let report = await request('status');
                if (report.autostart && report.status === 'ready' && report.eligible && !started) {
                    started = true;
                    busy = true;
                    message.textContent = 'Front photos stay. Starting the gallery photos.';
                    report = await request('start');
                    busy = false;
                }
                if (['scanning', 'queued', 'processing'].includes(report.status)) {
                    busy = true;
                    message.textContent = report.status === 'scanning' ? 'Finding gallery photos.' : 'Whitening one photo. Leave this page open.';
                    report = await request('work');
                    busy = false;
                }
                render(report);
                if (report.note) {
                    message.textContent = report.note;
                } else if (report.status === 'processing' || report.status === 'queued') {
                    message.textContent = 'One gallery photo at a time. Leave this page open.';
                } else if (report.status === 'completed' || report.status === 'completed_errors') {
                    message.textContent = 'Finished. Front photos were left as they were.';
                }
            } catch (error) {
                message.textContent = error.message;
                busy = false;
            }
        }
        setTimeout(poll, 2000);
    }
    poll();
})();
