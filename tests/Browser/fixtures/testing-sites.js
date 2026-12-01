import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import TestingSites from '../../../resources/js/Pages/Centro/TestingSites.vue';
window.route = name => '/fixture/' + name;
createInertiaApp({
    page: { component: 'TestingSites', url: '/', version: 'test', props: {
        sites: [{ folder: 'example-test-site', database: 'example_db', url: '#', status: 'verified', detail: 'Database e URL coerenti', confirmation_token: 'fixture-only' }],
        operations: [], deletionReady: true, error: null,
    } },
    resolve: () => TestingSites,
    setup: ({ el, App, props, plugin }) => {
        const app = createApp({ render: () => h(App, props) }).use(plugin);
        app.config.globalProperties.route = window.route;
        app.mount(el);
    },
});
