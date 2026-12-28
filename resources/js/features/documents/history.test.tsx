import { router } from '@inertiajs/react';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import CertificateBanner from '../certificates/components/CertificateBanner';
import CertificateTable from '../certificates/components/CertificateTable';
import Notices from '../../Notices';
import DocumentSearch from './components/DocumentSearch';

const page = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    usePage: () => page,
}));

const nothing = { from: '', to: '', number: '', unconfirmed: false };

describe('document search', () => {
    it('stays collapsed and sends only the filled filters', async () => {
        const get = vi.spyOn(router, 'get').mockImplementation(() => undefined);
        const user = userEvent.setup();
        render(<DocumentSearch filters={nothing} />);
        expect(screen.queryByRole('textbox')).toBeNull();

        await user.click(screen.getByRole('button', { name: 'Hledat starší doklady' }));
        await user.type(screen.getByRole('textbox', { name: /Číslo dokladu/ }), 'ph27');
        await user.click(screen.getByRole('checkbox', { name: 'Jen nepotvrzené QR platby' }));
        await user.click(screen.getByRole('button', { name: 'Hledat' }));

        expect(get).toHaveBeenCalledWith('/documents', { number: 'PH27', unconfirmed: 1 });
    });

    it('opens by itself while a search is shown and offers the way back', () => {
        render(<DocumentSearch filters={{ ...nothing, from: '2027-01-01' }} />);

        expect(screen.getByRole('button', { name: 'Zpět na dnešek' })).toBeTruthy();
    });
});

describe('certificates', () => {
    const certificate = {
        id: 'c1',
        label: 'Pokladna',
        serial: '1',
        expires_at: '2027-12-31',
        status: 'active' as const,
        deletable: false,
        fingerprint: 'abc',
    };

    it('blocks a certificate only after confirmation and offers deletion when nothing was signed', async () => {
        const post = vi.spyOn(router, 'post').mockImplementation(() => undefined);
        const user = userEvent.setup();
        render(
            <Notices>
                <CertificateTable certificates={[certificate]} />
            </Notices>,
        );
        const row = within(screen.getByRole('row', { name: 'Pokladna' }));
        expect(row.queryByRole('button', { name: 'Smazat' })).toBeNull();

        await user.click(row.getByRole('button', { name: 'Zneplatnit' }));
        expect(post).not.toHaveBeenCalled();
        await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Zneplatnit' }));

        expect(post.mock.calls[0][0]).toBe('/settings/certificates/c1/revoke');
    });

    it('warns a user only when signing is impossible', () => {
        page.props = { role: 'user', certificate_warning: { days: 10 } };
        const { rerender } = render(<CertificateBanner />);
        expect(screen.queryByRole('alert')).toBeNull();

        page.props = { role: 'user', certificate_warning: { days: null } };
        rerender(<CertificateBanner />);
        expect(screen.getByRole('alert').textContent).toContain('nemá platný certifikát');
        expect(screen.queryByRole('link')).toBeNull();

        page.props = { role: 'admin', certificate_warning: { days: 10 } };
        rerender(<CertificateBanner />);
        expect(screen.getByRole('alert').textContent).toContain('vyprší za 10 dní');
        expect(screen.getByRole('link', { name: 'Certifikáty' })).toBeTruthy();
    });
});
