import { fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { expect, it, vi } from 'vitest';
import TwoFactorSetup from '../../Pages/Auth/TwoFactorSetup';

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    usePage: () => ({ props: { auth: { user: null }, company: null, role: null } }),
}));

it('resumes a locked QR request after password confirmation without enabling 2FA twice', async () => {
    const user = userEvent.setup();
    const fetch = vi
        .fn()
        .mockResolvedValueOnce(new Response(null, { status: 204 }))
        .mockResolvedValueOnce(new Response(null, { status: 423 }))
        .mockResolvedValueOnce(new Response(null, { status: 422 }))
        .mockResolvedValueOnce(new Response(null, { status: 204 }))
        .mockResolvedValueOnce(Response.json({ svg: '<svg></svg>' }))
        .mockResolvedValueOnce(Response.json(['ukázkový-kód']));
    vi.stubGlobal('fetch', fetch);
    document.cookie = 'XSRF-TOKEN=sample%2Btest%3D; path=/';
    try {
        const { rerender } = render(<TwoFactorSetup confirmed={false} enabled={false} />);
        fireEvent.change(await screen.findByLabelText('Heslo'), { target: { value: 'ukázka' } });
        await user.click(screen.getByRole('button', { name: 'Pokračovat' }));
        expect((await screen.findByRole('alert')).textContent).toBe('Heslo nesedí.');
        expect(screen.queryByRole('img')).toBeNull();
        await user.click(screen.getByRole('button', { name: 'Pokračovat' }));
        await screen.findByRole('img', { name: 'QR kód pro ověřovací aplikaci' });
        expect(screen.getByLabelText('Potvrzovací kód')).toBeTruthy();
        expect(screen.getByText('ukázkový-kód')).toBeTruthy();
        expect(fetch.mock.calls.map(([url]) => url)).toEqual([
            '/user/two-factor-authentication',
            '/user/two-factor-qr-code',
            '/user/confirm-password',
            '/user/confirm-password',
            '/user/two-factor-qr-code',
            '/user/two-factor-recovery-codes',
        ]);
        expect(fetch.mock.calls[2][1]).toMatchObject({
            method: 'POST',
            mode: 'same-origin',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': 'sample+test=' },
            body: JSON.stringify({ password: 'ukázka' }),
        });
        rerender(<TwoFactorSetup confirmed enabled />);
        expect(screen.getByText('Dvoufázové ověření je zapnuté.')).toBeTruthy();
        expect(screen.queryByLabelText('Potvrzovací kód')).toBeNull();
        expect(screen.getByText('ukázkový-kód')).toBeTruthy();
    } finally {
        document.cookie = 'XSRF-TOKEN=; Max-Age=0; path=/';
    }
});
