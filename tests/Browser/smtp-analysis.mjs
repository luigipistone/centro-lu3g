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
    await page.addInitScript(() => Object.defineProperty(navigator, 'clipboard', { value: { writeText: async value => window.lastCopied = value } }));
    const operation = { id: 'test', domain: 'example.com', localPart: 'smtp', mailbox: 'smtp@example.com', status: 'complete', result: { created: ['mailbox', 'dkim'] } };
    const dkim = 'v=DKIM1; p=' + 'A'.repeat(430);
    let sendCount = 0;
    let expired = false;
    await page.route('**/fixture/tools.smtp-provision.history*', r => r.fulfill({ json: { operations: [{ id: 'test', domain: 'example.com', local_part: 'smtp', status: 'complete', created_at: '2026-12-04T12:00:00Z' }], page: 1, hasMore: false } }));
    await page.route('**/fixture/tools.smtp-provision.tests', r => r.fulfill({ json: { attempts: [] } }));
    await page.route('**/fixture/tools.smtp-provision.password', r => r.fulfill({ json: { password: 'fixture-only-secret' } }));
    await page.route('**/fixture/tools.smtp-provision.status', r => r.fulfill({ json: operation }));
    await page.route('**/fixture/tools.smtp-provision.plan', r => r.fulfill({ json: { domain: 'example.com', localPart: 'smtp', actions: ['mailbox', 'dkim'], token: 'test', expiresAt: new Date(Date.now() + (expired ? -1000 : 300000)).toISOString() } }));
    await page.route('**/fixture/tools.smtp-provision.create', r => r.fulfill({ json: operation }));
    await page.route('**/fixture/tools.smtp-provision.send-test', r => { sendCount++; assert.equal(r.request().postDataJSON().confirmed, true); return r.fulfill({ json: { attempt: { id: 'attempt', status: 'accepted', recipient: 'recipient@example.org', created_at: '2026-12-04T12:00:00Z' } } }); });
    await page.route('**/fixture/tools.smtp-analysis.analyze', r => r.fulfill({ json: {
        domain: 'example.com', checkedAt: '2026-12-04T12:00:00Z', operation,
        server: { database: { state: 'checked', domainExists: true, domainActive: true, mailboxExists: true, mailboxActive: true }, dkim: { state: 'present' } },
        records: { DKIM: { state: 'present', values: [dkim] } },
        checks: [
            { kind: 'SPF', name: '@', state: 'review', detail: 'Proposta che conserva i meccanismi esistenti. Aggiornare un solo record SPF.', current: ['v=spf1 a include:example.org ~all'], proposal: 'v=spf1 include:_spf.lu3g.com a include:example.org ~all' },
            { kind: 'DKIM', name: 'c4e79ee190eed._domainkey', state: 'match', detail: 'TXT corrispondente alla chiave pubblica generata. Firma effettiva da verificare sul messaggio ricevuto.', current: [dkim], proposal: dkim },
            { kind: 'DMARC', name: '_dmarc', state: 'present', detail: 'Policy none presente. Allineamento da verificare nelle intestazioni.', current: ['v=DMARC1; p=none;'], proposal: null },
        ],
    } }));
    const css = fs.readdirSync('/tmp/centro-smtp-analysis/assets').filter(f => f.endsWith('.css')).map(f => fs.readFileSync('/tmp/centro-smtp-analysis/assets/' + f, 'utf8')).join('\n');
    for (const width of [1440, 390]) {
        await page.setViewportSize({ width, height: 900 });
        await page.goto(`http://127.0.0.1:${server.httpServer.address().port}/tests/Browser/fixtures/smtp-analysis.html`);
        await page.addStyleTag({ content: css });
        await page.getByLabel('Dominio', { exact: true }).fill('example.com');
        await page.getByRole('button', { name: 'Verifica', exact: true }).click();
        await page.getByRole('button', { name: 'Mostra password', exact: true }).waitFor();
        await page.getByRole('button', { name: 'Mostra password', exact: true }).click();
        await page.getByText('fixture-only-secret', { exact: true }).waitFor();
        await page.getByRole('button', { name: 'Nascondi password' }).click();
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await page.screenshot({ path: `/tmp/smtp-configuration-${width}.png`, fullPage: true });
        await page.locator('nav').getByRole('button', { name: 'Record DNS' }).click();
        await page.getByRole('button', { name: 'Copia Nome / Host DKIM', exact: true }).click();
        assert.equal(await page.evaluate(() => window.lastCopied), 'c4e79ee190eed._domainkey');
        await page.getByRole('button', { name: 'Copia Valore DKIM', exact: true }).click();
        assert.equal(await page.evaluate(() => window.lastCopied), dkim);
        for (const theme of ['light', 'dark', 'natale']) {
            await page.evaluate(theme => { document.documentElement.classList.toggle('dark', theme === 'dark'); if (theme === 'natale') document.documentElement.dataset.eventTheme = 'natale'; else delete document.documentElement.dataset.eventTheme; }, theme);
            assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            if (theme === 'natale') assert.equal(await page.locator('.work-tabs .selected').evaluate(el => getComputedStyle(el).color), 'rgb(255, 210, 140)');
            await page.screenshot({ path: `/tmp/smtp-dns-${theme}-${width}.png`, fullPage: true });
        }
        await page.evaluate(() => delete document.documentElement.dataset.eventTheme);
        await page.locator('nav').getByRole('button', { name: 'Prova invio' }).click();
        await page.getByLabel('Email destinatario').fill('recipient@example.org');
        const before = sendCount;
        await page.getByRole('button', { name: 'Prepara invio' }).click();
        assert.equal(sendCount, before);
        assert(await page.getByRole('button', { name: 'Conferma e invia' }).isDisabled());
        await page.getByLabel("Confermo l'invio a questo destinatario.").check();
        await page.waitForTimeout(400);
        await page.screenshot({ path: `/tmp/smtp-send-confirm-${width}.png` });
        await page.evaluate(() => document.documentElement.dataset.eventTheme = 'natale');
        await page.screenshot({ path: `/tmp/smtp-send-confirm-natale-${width}.png` });
        await page.evaluate(() => delete document.documentElement.dataset.eventTheme);
        await page.getByRole('button', { name: 'Conferma e invia' }).click();
        await page.getByText('Accettata dal server SMTP', { exact: true }).waitFor();
        assert.equal(sendCount, before + 1);
        expired = true;
        await page.getByRole('button', { name: 'Prepara creazione' }).click();
        await page.getByText('Conferma creazione SMTP', { exact: true }).waitFor();
        await page.getByText('Piano scaduto. Nessuna creazione avviata.', { exact: false }).waitFor();
        assert(await page.getByRole('button', { name: 'Conferma e crea' }).isDisabled());
        expired = false;
        await page.getByRole('button', { name: 'Aggiorna piano' }).click();
        await page.getByLabel('Scrivi example.com per confermare').fill('example.com');
        await page.getByLabel('Confermo la creazione delle sole risorse mancanti.').check();
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await page.screenshot({ path: `/tmp/smtp-provision-${width}.png` });
        await page.getByRole('button', { name: 'Conferma e crea' }).click();
        await page.locator('.account-heading').getByText(/Completato/).waitFor();
    }
    assert.deepEqual(errors, []); console.log('PASS: desktop/mobile, light/dark/Christmas, copy fields, confirmed send, expired-plan refresh');
} finally { await browser.close(); await server.close(); }
