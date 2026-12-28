import { render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import Index from '../../Pages/Companies/Index';

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    usePage: () => ({
        props: {
            auth: { user: { name: 'Anna' } },
            company: null,
            role: 'admin',
            errors: {},
            flash: {},
        },
    }),
}));

describe('company list', () => {
    it('offers a switch only for a company that is not archived', () => {
        render(
            <Index
                companies={[
                    {
                        id: 'archived',
                        name: 'Archivovaná kavárna',
                        ico: '27082440',
                        role: 'admin',
                        archived: true,
                        document_count: 2,
                        current: false,
                    },
                    {
                        id: 'open',
                        name: 'Živá provozovna',
                        ico: '00177041',
                        role: 'admin',
                        archived: false,
                        document_count: 0,
                        current: false,
                    },
                ]}
            />,
        );

        const archived = within(screen.getByRole('row', { name: 'Archivovaná kavárna' }));
        expect(archived.queryByRole('button')).toBeNull();
        expect(archived.getByText('Archivováno')).toBeTruthy();
        expect(archived.getByText('Administrátor')).toBeTruthy();

        const open = within(screen.getByRole('row', { name: 'Živá provozovna' }));
        expect(open.getByRole('button', { name: 'Přepnout' })).toBeTruthy();
        expect(open.getByRole('button', { name: 'Smazat' })).toBeTruthy();
    });
});
