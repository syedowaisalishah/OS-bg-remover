/* Run against a disposable site using Playwright Core and Chrome. */
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const { chromium } = require(process.env.OSBG_PLAYWRIGHT || 'playwright-core');

async function main() {
    const base = process.env.OSBG_WP_URL || 'http://127.0.0.1:8093';
    const password = process.env.OSBG_WP_PASSWORD;
    const key = process.env.OSBG_TEST_KEY;
    const fixture = process.env.OSBG_TEST_IMAGE;
    const ids = JSON.parse(await fs.readFile(process.env.OSBG_FIXTURES, 'utf8'));
    assert(password && key && fixture);
    const browser = await chromium.launch({
        executablePath: process.env.OSBG_CHROME || '/usr/bin/google-chrome',
        args: ['--disable-dev-shm-usage', '--disable-gpu', '--renderer-process-limit=1'],
    });
    try {
        const page = await browser.newPage({ viewport: { width: 1280, height: 900 }, acceptDownloads: true });
        const admin = (slug) => `${base}/wp-admin/admin.php?page=${slug}`;
        const login = async (tab, username) => {
            await tab.route('**/*', (route) => {
                const url = route.request().url();
                return url.startsWith(base + '/') || url.startsWith('blob:') || url.startsWith('data:') ? route.continue() : route.abort();
            });
            await tab.request.get(`${base}/wp-login.php`);
            const auth = await tab.request.post(`${base}/wp-login.php`, {
                form: { log: username, pwd: password, testcookie: '1', redirect_to: `${base}/wp-admin/` },
                maxRedirects: 0,
            });
            assert.equal(auth.status(), 302, 'WordPress login failed.');
            assert((await tab.context().cookies()).some((cookie) => cookie.name.startsWith('wordpress_logged_in_')));
        };
        await login(page, 'osbg_admin');
        await page.goto(admin('osbg'));
        await page.getByRole('heading', { name: 'Dashboard', exact: true }).waitFor();
        assert.equal(await page.locator('.osbg-nav a').count(), 7);
        assert((await page.locator('.osbg').innerText()).includes('Processing requests'));
        const baselineCompleted = Number((await page.locator('.osbg-metrics .osbg-card').nth(1).locator('strong').innerText()).replace(/[^0-9]/g, ''));
        await page.setViewportSize({ width: 425, height: 900 });
        assert(await page.locator('.osbg').evaluate((node) => node.scrollWidth <= node.clientWidth));
        await page.setViewportSize({ width: 1280, height: 900 });
        console.log('Dashboard, seven menu pages and responsive layout verified.');

        async function settings(testKey, outcome) {
            await page.goto(admin('osbg-settings'));
            const field = page.getByLabel('API key', { exact: true });
            assert.equal(await field.inputValue(), '');
            await field.fill(testKey);
            await page.getByLabel('Quality (%)').fill('91');
            await Promise.all([
                page.waitForURL((url) => url.searchParams.get('settings-updated') === 'true'),
                page.getByRole('button', { name: 'Save Settings' }).click(),
            ]);
            assert.equal(await page.getByLabel('Quality (%)').inputValue(), '91');
            assert.equal(await page.getByLabel('API key', { exact: true }).inputValue(), '');
            await page.getByRole('button', { name: 'Test Backend Connection' }).click();
            await page.locator('[data-osbg-connection]').getByText(outcome, { exact: true }).waitFor({ timeout: 45000 });
        }

        await settings('deliberately-invalid-test-key', 'The backend rejected the API key.');
        await settings(key, 'API key verified.');
        console.log('Settings persistence, backend readiness and valid/invalid authentication verified.');

        const nonce = await page.request.post(`${base}/wp-admin/admin-ajax.php`, {
            form: { action: 'osbg_process', nonce: 'invalid' },
        });
        assert.equal(nonce.status(), 403);
        const subscriber = await browser.newPage();
        await login(subscriber, 'osbg_subscriber');
        const denied = await subscriber.request.post(`${base}/wp-admin/admin-ajax.php`, {
            form: { action: 'osbg_process', nonce: 'invalid' },
        });
        assert.equal(denied.status(), 403);
        assert.match((await denied.json()).data.message, /permission/);
        await subscriber.close();
        console.log('Nonce and subscriber permissions verified.');

        await page.goto(admin('osbg-single'));
        const file = page.locator('[data-osbg-file]');
        await file.setInputFiles({ name: 'fake.jpg', mimeType: 'image/jpeg', buffer: Buffer.from('not an image') });
        await page.getByRole('button', { name: 'Remove Background', exact: true }).click();
        await page.getByText(/Use a valid JPEG/).waitFor();
        await page.getByRole('button', { name: 'Reset' }).click();
        await file.setInputFiles(fixture);
        await page.locator('[data-osbg-original-box] img').waitFor();
        const form = page.locator('[data-osbg-form]');
        const preview = page.locator('[data-osbg-result-box] img');
        const download = page.locator('[data-osbg-download]');
        async function processImage() {
            const [response] = await Promise.all([
                Promise.race([
                    page.waitForResponse((res) => res.url().endsWith('/admin-ajax.php') && Boolean(res.headers()['x-osbg-filename']), { timeout: 240000 }),
                    page.locator('[data-osbg-status][data-kind=error]').waitFor({ timeout: 240000 }).then(async () => {
                        throw new Error(await page.locator('[data-osbg-status]').innerText());
                    }),
                ]),
                page.getByRole('button', { name: 'Remove Background', exact: true }).click(),
            ]);
            assert.equal(response.status(), 200, response.ok() ? '' : await response.text());
            await preview.waitFor({ timeout: 15000 });
            await page.waitForFunction(() => {
                const img = document.querySelector('[data-osbg-result-box] img');
                return img.complete && img.naturalWidth > 0;
            });
            return response;
        }
        const white = await processImage();
        assert.equal(white.headers()['content-type'], 'image/jpeg');
        const [jpeg] = await Promise.all([page.waitForEvent('download'), download.click()]);
        assert.match(jpeg.suggestedFilename(), /-osbg-white\.jpg$/);
        assert.equal((await fs.readFile(await jpeg.path())).subarray(0, 3).toString('hex'), 'ffd8ff');
        assert.match(await page.locator('[data-osbg-output-meta]').innerText(), /480 × 360 px/);
        console.log('White JPEG, preview and download verified.');

        await form.locator('[name=background_type]').selectOption('transparent');
        assert.equal(await form.locator('[name=format]').inputValue(), 'PNG');
        const transparent = await processImage();
        assert.equal(transparent.headers()['content-type'], 'image/png');
        const alpha = await preview.evaluate((img) => {
            const canvas = document.createElement('canvas');
            canvas.width = img.naturalWidth;
            canvas.height = img.naturalHeight;
            const ctx = canvas.getContext('2d');
            ctx.drawImage(img, 0, 0);
            return ctx.getImageData(0, 0, 1, 1).data[3];
        });
        assert.equal(alpha, 0);
        console.log('Invalid content, direct upload, previews, JPEG download and transparent PNG verified.');

        await page.goto(admin('osbg-media'));
        await page.locator('[data-osbg-media]').click();
        await page.locator(`.media-modal .attachment[data-id="${ids.gallery}"]`).click();
        await page.getByRole('button', { name: 'Use Image', exact: true }).click();
        assert.match(await page.locator('[data-osbg-source]').innerText(), /gallery fixture/i);
        await form.locator('[name=background_type]').selectOption('custom');
        await form.locator('[name=color]').fill('#204060');
        await form.locator('[name=format]').selectOption('PNG');
        await form.locator('[name=dimension_mode]').selectOption('custom');
        await form.locator('[name=width]').fill('640');
        await form.locator('[name=height]').fill('640');
        await form.locator('[name=padding]').fill('24');
        const custom = await processImage();
        const pixel = await preview.evaluate((img) => {
            const canvas = document.createElement('canvas');
            const ctx = canvas.getContext('2d');
            ctx.drawImage(img, 0, 0);
            return [img.naturalWidth, img.naturalHeight, ...ctx.getImageData(0, 0, 1, 1).data];
        });
        assert.deepEqual(pixel, [640, 640, 32, 64, 96, 255]);
        const record = custom.headers()['x-osbg-record'];
        await page.locator('[data-osbg-save]').click();
        const notification = page.locator('[data-osbg-status]');
        await page.getByText(/Saved as Media Library attachment/).waitFor({ timeout: 30000 });
        const saved = Number((await notification.innerText()).match(/#(\d+)/)[1]);
        assert(saved && record);
        const reused = await processImage();
        assert.equal(Number(reused.headers()['x-osbg-saved']), saved);
        console.log('Media Library selection, exact custom color, resize, new attachment and deduplication verified.');

        await page.goto(`${admin('osbg-woocommerce')}&osbg_product=${ids.product}`);
        const wcText = await page.locator('.osbg-card').innerText();
        assert.match(wcText, /Protected featured image/);
        assert.match(wcText, /Protected variation image/);
        assert.match(wcText, /Eligible gallery image/);
        assert.match(wcText, new RegExp(`Processed attachment #${saved}`));
        await page.goto(admin('osbg-history'));
        assert.equal(await page.locator('.osbg tbody tr').count(), baselineCompleted + 3);
        assert(await page.locator('.osbg tbody').getByText(`#${saved}`, { exact: true }).isVisible());
        console.log('WooCommerce gallery inspection and real processing history verified.');
        await fs.writeFile(process.env.OSBG_BROWSER_RESULT, JSON.stringify({ saved, record }));
    } finally {
        await browser.close();
    }
}

main().catch((error) => {
    console.error(error.message);
    process.exitCode = 1;
});
