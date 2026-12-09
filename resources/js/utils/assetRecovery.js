// A tab opened before deployment may still request an older page module.
// Retry a full navigation once; persistent/network errors must not cause a loop.
export function registerAssetRecovery(browser = window) {
    browser.addEventListener('vite:preloadError', (event) => {
        const key = 'centro:asset-recovery';
        const now = Date.now();
        try {
            const previous = Number(browser.sessionStorage.getItem(key));
            if (previous && now - previous < 60000) return;
            browser.sessionStorage.setItem(key, String(now));
        } catch {
            // Without persistent state we cannot safely limit reloads.
            return;
        }
        event.preventDefault();
        browser.location.reload();
    });
}
