import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import type { DefineComponent } from 'vue';
import { createApp, h } from 'vue';

import '../css/app.css';
import { initializeTheme } from './composables/useAppearance';
import { setLocale, t, tc } from './lib/i18n';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),

    resolve: (name) =>
        resolvePageComponent(
            `./pages/${name}.vue`,
            import.meta.glob<DefineComponent>('./pages/**/*.vue'),
        ),

    setup({ el, App, props, plugin }) {
        const app = createApp({ render: () => h(App, props) }).use(plugin);
        app.config.globalProperties.$t = t;
        app.config.globalProperties.$tc = tc;

        // Les textes de la langue sont chargés avant le premier affichage, pour ne pas
        // montrer la page en anglais puis la traduire.
        setLocale(props.initialPage.props.locale as string).finally(() =>
            app.mount(el),
        );

        // Changement de langue (ou langue différente après connexion) : les textes suivent.
        router.on('navigate', (event) => {
            setLocale(event.detail.page.props.locale as string);
        });
    },

    progress: {
        color: '#4B5563',
    },
});

initializeTheme();
