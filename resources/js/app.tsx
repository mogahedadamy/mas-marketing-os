import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import type { ComponentType } from 'react';
import '../css/app.css';

const pages = import.meta.glob<{ default: ComponentType }>( './Pages/*.tsx', { eager: true });

void createInertiaApp({
    title: (title) => title ? `${title} | MAS Marketing OS` : 'MAS Marketing OS',
    resolve: (name) => {
        const page = pages[`./Pages/${name}.tsx`];
        if (!page) throw new Error(`Unknown page: ${name}`);
        return page.default;
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
    progress: { color: '#138267' },
});
