import { router } from '@inertiajs/react';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import ExportForm from './components/ExportForm';
import ExportTable from './components/ExportTable';

const filters = { format: 'money_s3', from: '2027-01-01', to: '' };

describe('accounting export', () => {
    it('asks for a new preview when the program changes and exports what is shown', async () => {
        const get = vi.spyOn(router, 'get').mockImplementation(() => undefined);
        const post = vi.spyOn(router, 'post').mockImplementation(() => undefined);
        const user = userEvent.setup();
        render(<ExportForm filters={filters} preview={{ ready: 3, waiting: 1 }} />);

        expect(screen.getByRole('alert').textContent).toContain('K exportu: 3 · čeká na EET: 1');
        await user.click(screen.getByRole('combobox', { name: 'Účetní program' }));
        await user.click(screen.getByRole('option', { name: 'Pohoda' }));
        expect(get.mock.calls[0].slice(0, 2)).toEqual(['/exports', { format: 'pohoda', from: '2027-01-01' }]);

        await user.click(screen.getByRole('button', { name: 'Vytvořit XML' }));
        expect(post.mock.calls[0].slice(0, 2)).toEqual([
            '/exports',
            { format: 'money_s3', from: '2027-01-01' },
        ]);
    });

    it('offers nothing to create when no document is ready', () => {
        render(<ExportForm filters={filters} preview={{ ready: 0, waiting: 2 }} />);

        expect(screen.getByRole('button', { name: 'Vytvořit XML' }).hasAttribute('disabled')).toBe(true);
    });

    it('links each past export for download', () => {
        render(
            <ExportTable
                exports={[
                    {
                        id: 'abc',
                        format: 'Pohoda',
                        documents_count: 2,
                        created_at: '1. 2. 2027 9:00',
                        period_from: '1. 1. 2027',
                        period_to: '31. 1. 2027',
                    },
                ]}
            />,
        );
        const row = within(screen.getByRole('row', { name: 'Pohoda 1. 2. 2027 9:00' }));

        expect(row.getByRole('link', { name: 'Stáhnout' }).getAttribute('href')).toBe('/exports/abc');
        expect(row.getByText('1. 1. 2027 – 31. 1. 2027')).toBeTruthy();
    });
});
