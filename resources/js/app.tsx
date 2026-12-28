import { createInertiaApp, router, type ResolvedComponent } from '@inertiajs/react';
import { createTheme, CssBaseline, ThemeProvider } from '@mui/material';
import { createRoot } from 'react-dom/client';
import { sendShownCompany } from './lib/companyHeader';
import AppLayout from './layouts/AppLayout';
import AuthLayout from './layouts/AuthLayout';
import Notices from './Notices';

const theme = createTheme({
    palette: { primary: { main: '#3f50b5' }, background: { default: '#f4f7f6' } },
    typography: { fontSize: 16 },
    components: {
        MuiButton: { styleOverrides: { root: { minHeight: 44 } } },
        MuiIconButton: { styleOverrides: { root: { minWidth: 44, minHeight: 44 } } },
    },
});

const nonce = document.querySelector('meta[name="csp-nonce"]')?.getAttribute('content') ?? undefined;
type PageModule = { default: ResolvedComponent };
const pages = import.meta.glob<PageModule>('./Pages/**/*.tsx');
const withoutNavigation = /^(Auth\/(?!TwoFactorSetup)|Companies\/(Select|NoAccess)$)/;

sendShownCompany(router);

createInertiaApp({
    nonce,
    resolve: async (name) => {
        const load = pages[`./Pages/${name}.tsx`];
        if (!load) throw new Error(`Unknown Inertia page: ${name}`);
        const { default: page } = await load();
        // Layouts persist between visits, so notices and navigation stay mounted.
        page.layout ??= [Notices, withoutNavigation.test(name) ? AuthLayout : AppLayout];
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
