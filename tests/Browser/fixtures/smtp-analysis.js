import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import axios from 'axios';
import Page from '../../../resources/js/Pages/Centro/SmtpAnalysis.vue';
window.axios = axios;
window.route = name => '/fixture/' + name;
createInertiaApp({ page: { component: 'SmtpAnalysis', url: '/', version: 'test', props: {} }, resolve: () => Page,
    setup: ({ el, App, props, plugin }) => { const app = createApp({ render: () => h(App, props) }).use(plugin); app.config.globalProperties.route = window.route; app.mount(el); },
});
