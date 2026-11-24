import '../css/app.css';
import '@fontsource/open-sans/400.css';
import '@fontsource/open-sans/600.css';
import '@fontsource/open-sans/700.css';

import { createInertiaApp, type ResolvedComponent } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import { appName } from '@/lib/links';

const pages = import.meta.glob<{ default: ResolvedComponent }>('./pages/**/*.tsx');

// The CSP nonce from the server's script tags. Inertia puts it on the progress bar
// style so the Content-Security-Policy allows it (SECURITY.md item 1). The nonce
// property still reads the value after the browser hides the attribute.
const nonce = document.querySelector<HTMLScriptElement>('script[nonce]')?.nonce;

void createInertiaApp({
    nonce,
    // BRAND_UI.md section 4 bans dash and pipe separators, so the tab shows the
    // page title on its own and falls back to the company name.
    title: (title) => (title === '' ? appName : title),
    resolve: async (name) => {
        const page = pages[`./pages/${name}.tsx`];

        if (page === undefined) {
            throw new Error(`Inertia page not found: ${name}`);
        }

        return (await page()).default;
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
    progress: {
        color: 'var(--color-emerald)',
    },
});
