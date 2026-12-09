import test from 'node:test';
import assert from 'node:assert/strict';
import { registerAssetRecovery } from '../../resources/js/utils/assetRecovery.js';

function browser(storage = new Map()) {
    const listeners = {};
    const result = {
        reloads: 0,
        addEventListener(name, callback) { listeners[name] = callback; },
        sessionStorage: { getItem: key => storage.get(key), setItem: (key, value) => storage.set(key, value) },
        location: { reload() { result.reloads++; } },
        missingPage() { listeners.unhandledrejection({ reason: new Error('Page not found: ./Pages/Centro/WebRepositories.vue'), preventDefault() {} }); },
        fail() { let prevented = false; listeners['vite:preloadError']({ preventDefault() { prevented = true; } }); return prevented; },
    };
    registerAssetRecovery(result);
    return result;
}
test('reloads after a missing module, but prevents a loop across page loads', () => {
    const storage = new Map();
    const first = browser(storage);
    assert.equal(first.fail(), true);
    assert.equal(first.reloads, 1);
    const next = browser(storage);
    assert.equal(next.fail(), false);
    assert.equal(next.reloads, 0);
});
test('does not reload when storage cannot enforce the retry limit', () => {
    const page = browser();
    page.sessionStorage.getItem = () => { throw new Error('Storage disabled'); };
    assert.equal(page.fail(), false);
    assert.equal(page.reloads, 0);
});

test('recovers when an old bundle does not know a new page', () => {
    const page = browser();
    page.missingPage();
    assert.equal(page.reloads, 1);
    page.missingPage();
    assert.equal(page.reloads, 1);
});
