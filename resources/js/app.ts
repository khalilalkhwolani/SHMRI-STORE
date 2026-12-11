import '../css/app.css';
import { createApp, h, type DefineComponent } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';

// Inertia's ComponentResolver expects DefineComponent; eager glob modules expose it on .default.
const pages = import.meta.glob('./pages/**/*.vue', { eager: true }) as Record<string, { default: DefineComponent }>;

createInertiaApp({
    title: (title) => title ? `${title} | الشمري للبلاستيك` : 'الشمري للبلاستيك',
    resolve: (name) => {
        const page = pages[`./pages/${name}.vue`];
        if (!page) throw new Error(`Page not found: ${name}`);
        return page.default;
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el);
    },
    progress: { color: '#006638' },
});
