import assert from 'node:assert/strict';
import fs from 'node:fs';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';
import { createServer } from 'vite';
import vue from '@vitejs/plugin-vue';
const require = createRequire(import.meta.url);
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const root = fileURLToPath(new URL('../../', import.meta.url));
let server, browser;
try {
    server = await createServer({ configFile: false, root, plugins: [vue(), {
        name: 'testing-layout-fixture',
        resolveId(id) { if (id === 'fixture-layout') return '\0fixture-layout'; },
        load(id) { if (id === '\0fixture-layout') return 'import { h } from "vue"; export default { setup(p, {slots}) { return () => h("main", [h("header", slots.header?.()), slots.default?.()]); } };'; },
    }], resolve: { alias: [{ find: '@/Layouts/AuthenticatedLayout.vue', replacement: 'fixture-layout' }, { find: '@', replacement: root + 'resources/js' }] }, server: { host: '127.0.0.1', port: 0 } });
    await server.listen();
    browser = await chromium.launch({ headless: true });
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    let polledOperations = [];
    await page.route('**/fixture/**', route => route.fulfill({ contentType: 'application/json', body: JSON.stringify({ operations: polledOperations }) }));
    const cssDir = process.env.TESTING_SITES_CSS_DIR || '/tmp/centro-testing-export-build/assets';
    const css = fs.readdirSync(cssDir).filter(name => name.endsWith('.css')).map(name => fs.readFileSync(`${cssDir}/${name}`, 'utf8')).join('\n');
    for (const width of [1440, 390]) {
        await page.setViewportSize({ width, height: 1000 });
        await page.goto(`http://127.0.0.1:${server.httpServer.address().port}/tests/Browser/fixtures/testing-sites.html`);
        await page.addStyleTag({ content: css });
        await page.getByRole('button', { name: 'Elimina example-test-site', exact: true }).click();
        const dialog = page.locator('dialog');
        await dialog.waitFor({ state: 'visible' });
        const submit = page.getByRole('button', { name: 'Elimina sito e svuota DB', exact: true });
        assert.equal(await submit.isDisabled(), true);
        await page.getByRole('textbox', { name: 'Scrivi example-test-site per confermare' }).fill('example-test-site');
        assert.equal(await page.getByRole('checkbox').count(), 0);
        await page.getByText('Nessun backup verrà creato.', { exact: false }).waitFor();
        assert.equal(await submit.isEnabled(), true);
        const bounds = await dialog.boundingBox();
        assert.ok(bounds.x >= 0 && bounds.x + bounds.width <= width + 1);
        assert.equal(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth), true);
        await page.waitForTimeout(500);
        await page.screenshot({ path: `/tmp/centro-testing-delete-${width}.png` });
        await page.getByRole('button', { name: 'Annulla', exact: true }).click();
        const downloadPromise = page.waitForEvent('download');
        await page.getByRole('button', { name: 'Esporta tutte le righe in PNG' }).click();
        const download = await downloadPromise;
        assert.match(download.suggestedFilename(), /^siti-di-test-.*\.png$/);
        const png = fs.readFileSync(await download.path());
        assert.equal(png.subarray(1, 4).toString(), 'PNG');
        assert.ok(png.readUInt32BE(20) > 1000, 'Image includes rows below the viewport');
        await download.saveAs(`/tmp/centro-testing-export-${width}.png`);
        assert.ok(png.length > 20000, 'Rendered image contains content');
        // Deliberately never submit a deletion, even in this isolated fixture.
        polledOperations = [{ id: 'progress-fixture', folder: 'example-test-site', database_name: 'example_db', status: 'running' }];
        await page.goto(`http://127.0.0.1:${server.httpServer.address().port}/tests/Browser/fixtures/testing-sites.html?progress`);
        await page.addStyleTag({ content: css });
        const progress = page.getByRole('region', { name: 'Avanzamento richieste' });
        await progress.getByText('Richiesta in coda').waitFor();
        assert.equal(await page.locator('details').evaluate(el => el.open), false);
        await progress.getByText('Verifica e pulizia in corso', { exact: true }).waitFor({ timeout: 10000 });
        assert.equal(await page.getByRole('link', { name: 'Apri example-test-site', exact: true }).count(), 1);
        await page.screenshot({ path: `/tmp/centro-testing-progress-${width}.png`, fullPage: true });
        polledOperations = [{ ...polledOperations[0], status: 'complete', message: 'Database svuotato senza backup.' }];
        await progress.getByText('Pulizia completata').waitFor({ timeout: 10000 });
        assert.equal(await page.getByRole('link', { name: 'Apri example-test-site', exact: true }).count(), 0);
        await page.getByText('40 cartelle', { exact: true }).waitFor();
        await page.locator('summary').click();
        assert.equal(await page.locator('details').evaluate(el => el.open), true);
        await page.getByRole('button', { name: 'Nascondi esito' }).click();
        assert.equal(await progress.count(), 0);
        polledOperations = [];
        await page.goto(`http://127.0.0.1:${server.httpServer.address().port}/tests/Browser/fixtures/testing-sites.html?tools`);
        await page.addStyleTag({ content: css });
        const cards = page.locator('a.surface');
        assert.match(await cards.nth(0).innerText(), /Repository Web/);
        assert.match(await cards.nth(1).innerText(), /Gestione siti di test/);
        assert.match(await cards.nth(1).innerText(), /libera i database per il riutilizzo/);
        assert.equal(await cards.nth(1).evaluate(el => el.scrollWidth <= el.clientWidth), true);
        await page.screenshot({ path: `/tmp/centro-tools-featured-${width}.png`, fullPage: true });
        await page.goto(`http://127.0.0.1:${server.httpServer.address().port}/tests/Browser/fixtures/testing-sites.html?tools&restricted`);
        assert.equal(await page.locator('a.testing-sites-card').count(), 0);
    }
    assert.deepEqual(errors, []);
    console.log('PASS: desktop/mobile confirmation fits; exact name required and no-backup warning visible. No deletion submitted.');
} finally {
    await browser?.close();
    await server?.close();
}
