import { router } from '@inertiajs/react';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { sendShownCompany } from '../../lib/companyHeader';
import Notices from '../../Notices';
import CompanySwitcher from './components/CompanySwitcher';

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    usePage: () => ({ url: '/documents/create', props: { errors: {}, flash: {} } }),
}));

const companies = [
    { id: 'a', name: 'Kavárna' },
    { id: 'b', name: 'Květinářství' },
    { id: 'c', name: 'Zavřená', archived: true },
];

function show(unsavedDraft: boolean, list = companies) {
    render(
        <Notices>
            <CompanySwitcher current="Kavárna" currentId="a" companies={list} unsavedDraft={unsavedDraft} />
        </Notices>,
    );
}

describe('company switcher', () => {
    it('keeps a draft unless the switch is confirmed, then stays on the issue screen', async () => {
        const post = vi.spyOn(router, 'post').mockImplementation(() => undefined);
        const user = userEvent.setup();
        show(true);

        await user.click(screen.getByRole('button', { name: 'Kavárna' }));
        expect(screen.queryByRole('menuitem', { name: 'Zavřená' })).toBeNull();
        await user.click(screen.getByRole('menuitem', { name: 'Květinářství' }));
        const dialog = screen.getByRole('dialog', { name: 'Přepnout firmu' });
        await user.click(within(dialog).getByRole('button', { name: 'Zrušit' }));
        expect(post).not.toHaveBeenCalled();

        await user.click(await screen.findByRole('button', { name: 'Kavárna' }));
        await user.click(screen.getByRole('menuitem', { name: 'Květinářství' }));
        await user.click(await screen.findByRole('button', { name: 'Přepnout' }));

        expect(post).toHaveBeenCalledWith(
            '/companies/b/switch',
            { then: 'create' },
            { preserveState: false },
        );
    });

    it('is only a heading when there is nothing to switch to', () => {
        show(false, [companies[0], companies[2]]);

        expect(screen.getByRole('heading', { name: 'Kavárna' })).toBeTruthy();
        expect(screen.queryByRole('button')).toBeNull();
    });
});

describe('shown company header', () => {
    it('travels with changes and not with reads', () => {
        const listeners: Record<string, (event: unknown) => void> = {};
        const fake = {
            on: (name: string, listener: (event: unknown) => void) => {
                listeners[name] = listener;
            },
        };
        sendShownCompany(fake as unknown as typeof router);
        listeners.navigate({ detail: { page: { props: { company: { id: 'a' } } } } });

        const headers = (method: string) => {
            const visit = { method, headers: {} as Record<string, string> };
            listeners.before({ detail: { visit } });
            return visit.headers;
        };

        expect(headers('post')).toEqual({ 'X-Company-Id': 'a' });
        expect(headers('get')).toEqual({});
    });
});
