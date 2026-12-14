<script @isset($nonce) nonce="{{ $nonce }}" @endisset>
(() => {
    const root = document.documentElement;
    const icon = document.querySelector('link[rel="icon"][type="image/svg+xml"]');
    if (!icon) return;

    const original = {{ Illuminate\Support\Js::from(file_get_contents(public_path('brand/logo-gestionale-webapp.svg'))) }};
    const fallback = icon.href;
    let previous;
    function updateIcon() {
        const primary = getComputedStyle(root).getPropertyValue('--primary-app').trim();
        if (primary === previous) return;
        previous = primary;
        const parts = primary.match(/^([\d.]+)\s+([\d.]+)%\s+([\d.]+)%$/);
        if (!parts) {
            icon.href = fallback;
            return;
        }

        // Preserve the logo's three gradient rows, tinting each from the theme accent.
        const [, hue, saturation, light] = parts;
        const shades = [0.62, 0.52, 0.35, 0.25, 0.08, 0];
        let index = 0;
        const svg = original.replace(/stop-color="#[\da-f]{6}"/gi, () => {
            const l = Number(light) + (100 - light) * (shades[index++] ?? 0);
            return 'stop-color="hsl(' + hue + ',' + saturation + '%,' + Math.round(l) + '%)"';
        });
        icon.href = 'data:image/svg+xml,' + encodeURIComponent(svg);
    }

    updateIcon();
    new MutationObserver(updateIcon).observe(root, { attributeFilter: ['class', 'data-event-theme'] });
})();
</script>
