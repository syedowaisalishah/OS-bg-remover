(() => {
    'use strict';
    const root = document.querySelector('[data-osbg-queue]');
    if (!root || !window.osbgQueue) {
        return;
    }
    const refresh = async () => {
        const body = new FormData();
        body.set('action', 'osbg_queue_stats');
        body.set('nonce', osbgQueue.nonce);
        const response = await fetch(osbgQueue.url, { method: 'POST', body, credentials: 'same-origin' });
        const payload = await response.json();
        if (!response.ok || !payload.success) {
            return;
        }
        Object.entries(payload.data).forEach(([key, value]) => {
            const node = root.querySelector(`[data-count="${key}"]`);
            if (node) {
                node.textContent = String(value);
            }
        });
    };
    window.setInterval(refresh, 15000);
})();
