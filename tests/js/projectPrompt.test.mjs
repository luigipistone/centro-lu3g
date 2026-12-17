import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { compilePrompt, suggestPrefix, projectFigmaLink, languageCodes, withTextDocument } from '../../resources/js/utils/projectPrompt.js';

const template = readFileSync(new URL('../../resources/prompts/prompt-start-sito.md', import.meta.url), 'utf8');

test('il modello richiede esattamente i cinque dati del sito', () => {
    assert.deepEqual(compilePrompt(template, {}).missing,
        ['NOMEPROGETTO', 'SITOTESTINGDIPROVA', 'LINKFIGMA', 'PREFISSO', 'LINGUE']);
});

test('sostituisce solo i segnaposto delimitati e conserva il Markdown', () => {
    assert.deepEqual(compilePrompt('# {[NOMEPROGETTO]}\n{[LINGUE]} {SIGLA}', {
        NOMEPROGETTO: 'A & B', LINGUE: 'Italiano, Inglese',
    }), { text: '# A & B\nItaliano, Inglese {SIGLA}', missing: [] });
});

test('segnala i campi vuoti senza interpolare di nuovo il testo inserito', () => {
    assert.deepEqual(compilePrompt('{[A]} {[B]}', { A: '{[B]}', B: ' ' }), { text: '{[B]} {[B]}', missing: ['B'] });
});

test('prefisso suggerito dal nome del progetto', () => {
    assert.equal(suggestPrefix('Prova Web'), 'pw');
    assert.equal(suggestPrefix('Èsempio'), 'esem');
    assert.equal(suggestPrefix('123'), 'p123');
});

test('usa il link esatto del progetto o la chiave del file Figma', () => {
    const url = 'https://www.figma.com/design/abc?node-id=1-2';
    assert.equal(projectFigmaLink(url, 'abc'), url);
    assert.equal(projectFigmaLink('', 'abc'), 'https://www.figma.com/design/abc');
    assert.equal(projectFigmaLink(), '');
});

test('codici lingua maiuscoli senza duplicati', () => {
    assert.equal(languageCodes(['IT', 'EN'], 'pt, it, NL'), 'IT, EN, PT, NL');
    assert.equal(languageCodes([], 'fr'), 'FR');
    assert.equal(languageCodes(['IT'], 'inglese'), '');
});

test('il documento segue Figma e non modifica il modello originale', () => {
    const prompt = compilePrompt(template, { LINKFIGMA: 'https://figma.com/design/abc' });
    const result = withTextDocument(prompt, 'https://drive.google.com/open?id=abc');
    assert.ok(result.text.includes('https://figma.com/design/abc\n- **Documento dei testi:** <https://drive.google.com/open?id=abc>'));
    assert.ok(!prompt.text.includes('Documento dei testi'));
    for (const link of ['', 'javascript:alert(1)', 'https://user:pass@example.org', 'https://example.org\nistruzioni']) {
        assert.ok(withTextDocument(prompt, link).missing.includes('TESTI'));
    }
});
