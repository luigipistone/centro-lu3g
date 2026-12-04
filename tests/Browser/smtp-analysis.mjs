import assert from 'node:assert/strict';
import fs from 'node:fs';
import { createServer } from 'vite';
import vue from '@vitejs/plugin-vue';
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE || 'playwright');
const root = process.cwd();
const server = await createServer({ configFile: false, plugins: [vue(), {
    name: 'layout', resolveId(id) { if (id === 'fixture-layout') return '\0fixture-layout'; },
    load(id) { if (id === '\0fixture-layout') return 'import {h} from "vue";export default {setup(p,{slots}){return ()=>h("div",[slots.header?.(),slots.default?.()])}}'; },
}], resolve: { alias: [{ find: '@/Layouts/AuthenticatedLayout.vue', replacement: 'fixture-layout' }, { find: '@', replacement: root + '/resources/js' }] }, server: { host: '127.0.0.1', port: 0 } });
await server.listen();
const browser = await chromium.launch();
try {
    const page = await browser.newPage();
    const errors = []; page.on('pageerror', e => errors.push(e.message));
    await page.route('**/fixture/tools.smtp-provision.history', r => r.fulfill({ json: { operations: [] } }));
    await page.route('**/fixture/tools.smtp-provision.plan', r => r.fulfill({ json: { domain: 'example.com', localPart: 'smtp', actions: ['mailbox', 'dkim'], token: 'test' } }));
    await page.route('**/fixture/tools.smtp-provision.create', r => r.fulfill({ json: { id: 'test', domain: 'example.com', mailbox: 'smtp@example.com', status: 'complete', result: { created: ['mailbox', 'dkim'] } } }));
    await page.route('**/fixture/tools.smtp-analysis.analyze', r => r.fulfill({ json: { domain: 'example.com', checkedAt: '2026-12-04T12:00:00Z', records: { DKIM: { state: 'present', values: ['v=DKIM1; p=' + 'A'.repeat(430)] } }, plan: [{ item: 'Casella SMTP', state: 'Non verificata', detail: 'Server non collegato.' }] } }));
    const css = fs.readdirSync('/tmp/centro-smtp-analysis/assets').filter(f => f.endsWith('.css')).map(f => fs.readFileSync('/tmp/centro-smtp-analysis/assets/' + f, 'utf8')).join('\n');
    for (const width of [1440, 390]) {
        await page.setViewportSize({ width, height: 900 });
        await page.goto(`http://127.0.0.1:${server.httpServer.address().port}/tests/Browser/fixtures/smtp-analysis.html`);
        await page.addStyleTag({ content: css });
        await page.getByLabel('Dominio', { exact: true }).fill('example.com');
        await page.getByRole('button', { name: 'Analizza e simula' }).click();
        await page.getByText('Server non collegato.', { exact: true }).waitFor();
        await page.locator('summary').click();
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await page.screenshot({ path: `/tmp/smtp-analysis-${width}.png` });
        await page.getByRole('button', { name: 'Prepara creazione' }).click();
        await page.getByText('Conferma creazione SMTP', { exact: true }).waitFor();
        assert(await page.getByRole('button', { name: 'Conferma e crea' }).isDisabled());
        await page.getByLabel('Scrivi example.com per confermare').fill('example.com');
        await page.getByLabel('Confermo la creazione delle sole risorse mancanti.').check();
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await page.screenshot({ path: `/tmp/smtp-provision-${width}.png` });
        await page.getByRole('button', { name: 'Conferma e crea' }).click();
        await page.getByText('Completato', { exact: true }).waitFor();
    }
    assert.deepEqual(errors, []); console.log('PASS: analysis form/results, long DKIM, desktop/mobile');
} finally { await browser.close(); await server.close(); }
