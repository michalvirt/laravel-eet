import { router } from '@inertiajs/react';
import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import Notices from '../../Notices';
import Create from '../../Pages/Documents/Create';
import Show from '../../Pages/Documents/Show';

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    usePage: () => ({ props: { auth: { user: null }, company: null, role: null } }),
}));

const issuer = { id: 'company-a', is_vat_payer: true, eet_enabled: false };
const receipt = {
    id: 'example',
    document_number: 'PH1',
    amount_due: '120.00',
    payment_method: 'bank_transfer',
    payment_status: 'awaiting',
    is_contact_payment: true,
    eet: { status: 'awaiting_trigger', pok_code: null, sale_at: null, certificate: null },
    lines: [],
};
const total = (amount: string) =>
    Response.json({
        total_amount: amount,
        document_kind: 'simplified',
        customer_required: false,
    });

function showReceipt() {
    render(
        <Notices>
            <Show document={receipt} can_storno={false} />
        </Notices>,
    );
}

describe('receipt creation', () => {
    it('never restores an obsolete total after the cashier edits or clears a line', async () => {
        let finishOld!: (response: Response) => void;
        const fetch = vi
            .fn()
            .mockImplementationOnce(
                () =>
                    new Promise<Response>((resolve) => {
                        finishOld = resolve;
                    }),
            )
            .mockResolvedValueOnce(total('98.00'));
        vi.stubGlobal('fetch', fetch);
        render(<Create issuer={issuer} devices={[]} templates={[]} />);
        fireEvent.change(screen.getByLabelText('Položka'), { target: { value: 'Čaj' } });
        expect(fetch).not.toHaveBeenCalled();
        const price = screen.getByLabelText('Kč');
        fireEvent.change(price, { target: { value: '25' } });
        await waitFor(() => expect(fetch).toHaveBeenCalledTimes(1));
        fireEvent.change(price, { target: { value: '98' } });
        await screen.findByText(/K úhradě 98,00\sKč/);
        await act(async () => finishOld(total('25.00')));
        expect(screen.getByText(/K úhradě 98,00\sKč/)).toBeTruthy();
        fireEvent.change(price, { target: { value: '' } });
        expect(screen.getByText(/K úhradě 0,00\sKč/)).toBeTruthy();
        expect(screen.queryByRole('alert')).toBeNull();
    });

    it('shows the server’s validation error instead of presenting it as a total', async () => {
        vi.stubGlobal(
            'fetch',
            vi
                .fn()
                .mockResolvedValue(
                    Response.json({ message: 'Částka dokladu musí být alespoň 1 Kč.' }, { status: 422 }),
                ),
        );
        render(<Create issuer={issuer} devices={[]} templates={[]} />);
        fireEvent.change(screen.getByLabelText('Položka'), { target: { value: 'Čaj' } });
        fireEvent.change(screen.getByLabelText('Kč'), { target: { value: '0' } });
        expect((await screen.findByRole('alert')).textContent).toContain(
            'Částka dokladu musí být alespoň 1 Kč.',
        );
    });

    it('retains the issue key across retries and template changes without sending it to the template route', async () => {
        const user = userEvent.setup();
        const post = vi.spyOn(router, 'post').mockImplementation(() => {});
        vi.stubGlobal(
            'fetch',
            vi.fn().mockImplementation(() => Promise.resolve(total('50.00'))),
        );
        const line = { name: 'Káva', unit: 'ks', quantity: '2', unit_price: '25', vat_rate: '12' };
        const template = {
            id: 'morning',
            name: 'Ranní prodej',
            lines: [line],
            payment_method: 'bank_transfer',
            eet_device_id: null,
            is_contact_payment: true,
            customer_name: '',
            customer_address: '',
            customer_email: '',
        };
        render(<Create issuer={issuer} devices={[]} templates={[template]} />);
        await user.click(screen.getByRole('button', { name: 'Vystavit' }));
        const key = (post.mock.calls[0][1] as { idempotency_key: string }).idempotency_key;
        expect(key).toMatch(/^[a-f0-9-]{36}$/);
        await user.click(screen.getByRole('combobox', { name: 'Šablona' }));
        await user.click(screen.getByRole('option', { name: 'Ranní prodej' }));
        await user.type(screen.getByLabelText('Název šablony'), 'Odpoledne');
        await user.click(screen.getByRole('button', { name: 'Uložit šablonu' }));
        expect(post.mock.calls[1][0]).toBe('/document-templates');
        expect(post.mock.calls[1][1]).not.toHaveProperty('idempotency_key');
        await user.click(screen.getByRole('button', { name: 'Vystavit' }));
        expect(post.mock.calls[2].slice(0, 2)).toEqual([
            '/documents',
            expect.objectContaining({
                idempotency_key: key,
                payment_method: 'bank_transfer',
                is_contact_payment: true,
                lines: [line],
            }),
        ]);
    });
});

describe('receipt actions', () => {
    it('only enables sharing after a PDF is ready, with a browser fallback when file sharing is unavailable', async () => {
        const user = userEvent.setup();
        let finish!: (response: Response) => void;
        vi.stubGlobal(
            'fetch',
            vi.fn(
                () =>
                    new Promise<Response>((resolve) => {
                        finish = resolve;
                    }),
            ),
        );
        const open = vi.spyOn(window, 'open').mockReturnValue(null);
        showReceipt();
        const prepare = screen.getByRole('button', { name: 'Připravit PDF pro tisk' });
        const share = screen.getByRole('button', { name: 'Sdílet / tisk' });
        await user.click(prepare);
        expect(prepare.hasAttribute('disabled')).toBe(true);
        expect(share.hasAttribute('disabled')).toBe(true);
        await act(async () =>
            finish(new Response('%PDF-1.7', { headers: { 'Content-Type': 'application/pdf' } })),
        );
        await user.click(share);
        expect(open).toHaveBeenCalledWith('/documents/example/pdf?present=1', '_blank', 'noopener');
    });

    it.each([
        [500, 'application/pdf', '%PDF-1.7'],
        [200, 'text/html', '<html>'],
        [200, 'application/pdf', '<html>'],
    ])(
        'does not make a failed or non-PDF response available for printing (%s, %s)',
        async (status, type, body) => {
            const user = userEvent.setup();
            vi.stubGlobal(
                'fetch',
                vi.fn().mockResolvedValue(
                    new Response(body, {
                        status,
                        headers: { 'Content-Type': type },
                    }),
                ),
            );
            showReceipt();
            await user.click(screen.getByRole('button', { name: 'Připravit PDF pro tisk' }));
            expect((await screen.findByRole('alert')).textContent).toContain('PDF');
            await user.click(screen.getByRole('button', { name: 'Zavřít' }));
            await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
            expect(screen.getByRole('button', { name: 'Sdílet / tisk' }).hasAttribute('disabled')).toBe(true);
            expect(
                screen.getByRole('button', { name: 'Připravit PDF pro tisk' }).hasAttribute('disabled'),
            ).toBe(false);
        },
    );

    it('presents the QR separately and sends payment confirmation only after acceptance', async () => {
        const user = userEvent.setup();
        const fetch = vi.fn().mockResolvedValue(Response.json({ image: '<svg></svg>' }));
        vi.stubGlobal('fetch', fetch);
        const post = vi.spyOn(router, 'post').mockImplementation(() => {});
        showReceipt();
        await user.click(screen.getByRole('button', { name: 'Zobrazit QR zákazníkovi' }));
        expect(fetch).toHaveBeenCalledWith(
            '/documents/example/present-qr',
            expect.objectContaining({ method: 'POST' }),
        );
        expect(post).not.toHaveBeenCalled();
        expect(screen.queryByRole('button', { name: 'Storno' })).toBeNull();
        await user.click(screen.getByRole('button', { name: 'Zákazník platbu odeslal' }));
        await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Zrušit' }));
        await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
        expect(post).not.toHaveBeenCalled();
        await user.click(screen.getByRole('button', { name: 'Zákazník platbu odeslal' }));
        await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Odeslat' }));
        expect(post.mock.calls.map(([url]) => url)).toEqual(['/documents/example/confirm-payment']);
    });
});
