import { createInertiaApp } from '@inertiajs/react';
import { createTheme, CssBaseline, ThemeProvider } from '@mui/material';
import { createRoot } from 'react-dom/client';
import type { ComponentType, ReactNode } from 'react';
import Notices from './Notices';

const theme = createTheme({
    palette: { primary: { main: '#0f766e' }, background: { default: '#f4f7f6' } },
    typography: { fontSize: 16 },
    components: {
        MuiButton: { styleOverrides: { root: { minHeight: 44 } } },
        MuiIconButton: { styleOverrides: { root: { minWidth: 44, minHeight: 44 } } },
    },
});

const nonce = document.querySelector('meta[name="csp-nonce"]')?.getAttribute('content') ?? undefined;
type PageModule = { default: ComponentType & { layout?: (page: ReactNode) => ReactNode } };
const pages = import.meta.glob<PageModule>('./Pages/**/*.tsx');

createInertiaApp({
    nonce,
    resolve: async (name) => {
        const load = pages[`./Pages/${name}.tsx`];
        if (!load) throw new Error(`Unknown Inertia page: ${name}`);
        const { default: page } = await load();
        page.layout ??= (pageNode) => <Notices>{pageNode}</Notices>;
        return page;
    },
    setup({ el, App, props }) {
        if (!el) {
            return;
        }

        createRoot(el).render(
            <ThemeProvider theme={theme}>
                <CssBaseline />
                <App {...props} />
            </ThemeProvider>,
        );
    },
});
