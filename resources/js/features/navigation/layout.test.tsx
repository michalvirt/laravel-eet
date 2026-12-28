import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import AppLayout from '../../layouts/AppLayout';

const page = vi.hoisted(() => ({
    url: '/documents',
    props: {} as Record<string, unknown>,
}));

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    usePage: () => page,
}));

async function openMenu(role: string) {
    page.props = {
        auth: { user: { name: 'Anna' } },
        company: { id: 'a', name: 'Kavárna' },
        companies: [{ id: 'a', name: 'Kavárna' }],
        role,
        features: { two_factor: false },
    };
    const user = userEvent.setup();
    render(
        <AppLayout>
            <p>Obsah</p>
        </AppLayout>,
    );
    await user.click(screen.getByRole('button', { name: 'Menu' }));

    return within(screen.getByRole('navigation', { name: 'Účet' }));
}

const administration = [
    'Fronta EET',
    'Audit EET',
    'Export pro účetní',
    'Uživatelé',
    'Nastavení firmy',
    'Nastavení účetních řad',
    'Certifikáty',
    'Protokol událostí',
];

describe('navigation', () => {
    it('keeps the two daily screens in reach and marks the current one', () => {
        page.props = {
            auth: { user: { name: 'Anna' } },
            company: { id: 'a', name: 'Kavárna' },
            role: 'user',
        };
        render(
            <AppLayout>
                <p>Obsah</p>
            </AppLayout>,
        );
        const bar = within(screen.getByRole('navigation', { name: 'Hlavní' }));

        expect(bar.getByRole('link', { name: 'Dnes' }).className).toContain('Mui-selected');
        expect(bar.getByRole('link', { name: 'Vystavit' }).getAttribute('href')).toBe('/documents/create');
        expect(screen.getByRole('heading', { name: 'Kavárna' })).toBeTruthy();
    });

    it('offers administration to an administrator', async () => {
        const menu = await openMenu('admin');

        for (const name of [...administration, 'Firmy']) {
            expect(menu.getByRole('link', { name })).toBeTruthy();
        }
        expect(menu.getByRole('button', { name: 'Odhlásit' })).toBeTruthy();
    });

    it('offers a user only the company list and sign-out', async () => {
        const menu = await openMenu('user');

        expect(menu.getByRole('link', { name: 'Firmy' })).toBeTruthy();
        for (const name of administration) {
            expect(menu.queryByRole('link', { name })).toBeNull();
        }
    });
});
