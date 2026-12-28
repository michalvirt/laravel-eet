import type { router as inertiaRouter } from '@inertiajs/react';

/**
 * Sends the company the current page shows with every change. The server refuses
 * the change if another tab has switched companies in the meantime.
 */
export function sendShownCompany(router: typeof inertiaRouter) {
    let shown: string | null = null;
    const remember = (event: { detail: { page: { props: object } } }) => {
        shown = (event.detail.page.props as { company?: { id?: string } | null }).company?.id ?? null;
    };

    router.on('navigate', remember);
    router.on('success', remember);
    router.on('before', (event) => {
        if (shown && event.detail.visit.method !== 'get') {
            event.detail.visit.headers['X-Company-Id'] = shown;
        }
    });
}
