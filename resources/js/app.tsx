import { createInertiaApp } from '@inertiajs/react';
import { createTheme, CssBaseline, ThemeProvider } from '@mui/material';
import { createRoot } from 'react-dom/client';
import type { ReactNode } from 'react';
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

createInertiaApp({
    nonce,
    resolve: (name) => {
        const pages = import.meta.glob('./Pages/**/*.tsx', { eager: true });
        const page = pages[`./Pages/${name}.tsx`] as {
            default: React.ComponentType & { layout?: (page: ReactNode) => ReactNode };
        };
        page.default.layout ??= (pageNode) => <Notices>{pageNode}</Notices>;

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
