import '../css/app.css';
import '../css/halloween-studio.css';
import '../css/christmas-studio.css';
import '../css/easter-studio.css';
import '../css/summer-studio.css';
import '../css/content-links.css';
import './bootstrap';
import { registerAssetRecovery } from './utils/assetRecovery';
import { descriptionLinks } from './utils/descriptionLinks';

import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h } from 'vue';
import { route } from '../../vendor/tightenco/ziggy';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import { ensureCentroPushSubscription, registerCentroServiceWorker, requestCentroBrowserPermission } from './utils/browserNotifications';

const appName = import.meta.env.VITE_APP_NAME || 'Il Centro';

registerAssetRecovery();

// Release marker for checking deployment updates in an already open tab.
document.documentElement.dataset.centroRelease = '2026-12-09-refresh-check-2';

window.route = route;

function openNativeDatePicker(event) {
    const input = event.target;
    if (!(input instanceof HTMLInputElement)) return;
    if (!['date', 'time', 'datetime-local', 'month', 'week'].includes(input.type)) return;

    try {
        input.showPicker?.();
    } catch (error) {
        input.focus?.();
    }
}

function enableBrowserNotificationsFromNativeClick(event) {
    const trigger = event.target?.closest?.('[data-enable-browser-notifications]');
    if (!trigger) return;
    if (typeof window === 'undefined' || !('Notification' in window)) return;
    if (window.Notification.permission !== 'default') return;

    event.preventDefault();
    event.stopImmediatePropagation();

    const vapidPublicKey = window.CentroPush?.vapidPublicKey;
    trigger.dataset.notificationActivation = 'pending';

    requestCentroBrowserPermission()
        .then((permission) => {
            trigger.dataset.notificationActivation = permission;
            window.dispatchEvent(new CustomEvent('centro:browser-notification-permission', {
                detail: { permission },
            }));

            if (permission === 'granted') {
                return ensureCentroPushSubscription(vapidPublicKey);
            }

            return false;
        })
        .then((subscribed) => {
            if (subscribed) {
                trigger.dataset.notificationActivation = 'subscribed';
            }
            window.dispatchEvent(new CustomEvent('centro:browser-push-subscription', {
                detail: { subscribed },
            }));
        })
        .catch((error) => {
            trigger.dataset.notificationActivation = 'failed';
            console.warn('Attivazione notifiche browser non riuscita', error);
        });
}

document.addEventListener('click', enableBrowserNotificationsFromNativeClick, true);
document.addEventListener('click', openNativeDatePicker, true);
document.addEventListener('focusin', openNativeDatePicker, true);
registerCentroServiceWorker();

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        return createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .directive('description-links', descriptionLinks)
            .mount(el);
    },
    progress: {
        color: '#0B6EF3',
    },
});
