import { router } from '@inertiajs/react';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import Notices from '../../Notices';
import QueueTable from './components/QueueTable';
import SendingOffBanner from './components/SendingOffBanner';
import SendingSwitch from './components/SendingSwitch';

const page = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    usePage: () => page,
}));

const sale = {
    id: 'sale',
    document_id: 'document',
    document_number: 'PH260001',
    amount: '100.00',
    status: 'failed',
    attempts: 4,
    last_error: 'Server neodpověděl včas.',
    sale_at: '1. 1. 2027 10:00',
    age_hours: 50,
    late: true,
};

describe('EET queue', () => {
    it('shows each queued sale with attempts, error and the late mark', () => {
        render(
            <Notices>
                <QueueTable sales={[sale]} />
            </Notices>,
        );

        const record = screen.getByRole('row', { name: 'PH260001' });
        for (const text of ['PH260001', '100,00', '(50 h)', 'po lhůtě', '4', 'Server neodpověděl včas.']) {
            expect(record.textContent).toContain(text);
        }
        expect(screen.getByRole('button', { name: 'Odeslat' })).toBeTruthy();
    });

    it('warns about the legal consequence before switching sending off', async () => {
        const post = vi.spyOn(router, 'post').mockImplementation(() => undefined);
        const user = userEvent.setup();
        render(
            <Notices>
                <SendingSwitch enabled />
            </Notices>,
        );

        await user.click(screen.getByRole('switch', { name: 'Automatické odesílání' }));
        expect(screen.getByRole('dialog').textContent).toContain('pokuta až 500 000 Kč');
        expect(post).not.toHaveBeenCalled();
        await user.click(screen.getByRole('button', { name: 'Vypnout' }));

        expect(post).toHaveBeenCalledWith('/eet/sending', { enabled: false });
    });

    it('shows the banner only while sending is off', () => {
        page.props = { eet_queue: { sending_enabled: true, waiting: 2, oldest_sale_at: null } };
        const { rerender } = render(<SendingOffBanner />);
        expect(screen.queryByRole('alert')).toBeNull();

        const twoHoursAgo = new Date(Date.now() - 2 * 3_600_000).toISOString();
        page.props = { eet_queue: { sending_enabled: false, waiting: 2, oldest_sale_at: twoHoursAgo } };
        rerender(<SendingOffBanner />);

        expect(screen.getByRole('alert').textContent).toContain('Čekající tržby: 2. Nejstarší čeká 2 h.');
    });
});
