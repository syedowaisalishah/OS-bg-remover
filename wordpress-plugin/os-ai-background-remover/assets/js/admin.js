(() => {
    'use strict';
    const button = document.querySelector('[data-osbg-test]');
    const output = document.querySelector('[data-osbg-connection]');
    if (!button || !output) return;

    function render(lines) {
        output.replaceChildren(...lines.filter(Boolean).map((text, index) => {
            const paragraph = document.createElement('p');
            const item = index === 0 ? document.createElement('strong') : paragraph;
            item.textContent = text;
            if (item !== paragraph) paragraph.append(item);
            return paragraph;
        }));
    }

    button.addEventListener('click', async () => {
        button.disabled = true;
        render(['Checking backend…']);
        try {
            const request = new FormData();
            request.set('action', 'osbg_test');
            request.set('nonce', osbgAdmin.nonce);
            const response = await fetch(osbgAdmin.url, { method: 'POST', body: request });
            const payload = await response.json();
            if (!response.ok || !payload.success) {
                throw new Error(payload.data?.message || 'The connection check failed.');
            }
            const report = payload.data;
            render([
                report.connected ? 'Connected' : 'Disconnected',
                report.message,
                report.model ? `Current model: ${report.model}` : '',
                report.version ? `Backend version ${report.version}` : '',
                Number.isInteger(report.elapsed) ? `Health response: ${report.elapsed} ms` : '',
                report.auth,
                report.models?.length ? `Models listed: ${report.models.join(', ')}` : '',
            ]);
        } catch (error) {
            render(['Connection check failed', error.message]);
        } finally {
            button.disabled = false;
        }
    });
})();
