import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import TestingSites from '../../../resources/js/Pages/Centro/TestingSites.vue';
import ToolsIndex from '../../../resources/js/Pages/Centro/ToolsIndex.vue';
const query = new URLSearchParams(location.search);
window.route = name => '/fixture/' + name;
createInertiaApp({
    page: { component: 'TestingSites', url: '/', version: 'test', props: {
        sites: [{ folder: 'example-test-site', database: 'example_db', url: '#', status: 'verified', detail: 'Database e URL coerenti', confirmation_token: 'fixture-only' }, ...Array.from({ length: 40 }, (_, i) => ({ folder: `export-site-${i}`, database: `export_db_${i}`, url: '#', status: 'verified', detail: 'Database e URL coerenti' }))],
        operations: [], deletionReady: true, error: null,
        showTestingSites: !query.has('restricted'), showWebRepositories: true,
    } },
    resolve: () => query.has('tools') ? ToolsIndex : TestingSites,
    setup: ({ el, App, props, plugin }) => {
        const app = createApp({ render: () => h(App, props) }).use(plugin);
        app.config.globalProperties.route = window.route;
        app.mount(el);
    },
});
