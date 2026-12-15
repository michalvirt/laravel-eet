import { HttpError, jsonRequest } from '../../lib/http';

export type Enrollment =
    | { step: 'loading' }
    | { step: 'password'; enabled: boolean }
    | { step: 'error'; message: string }
    | { step: 'scan'; svg: string; codes: string[]; warning?: string };

export async function loadEnrollment(enabled: boolean, signal: AbortSignal): Promise<Enrollment> {
    let svg = '';
    try {
        if (!enabled) {
            await jsonRequest('/user/two-factor-authentication', { method: 'POST', body: '{}', signal });
            enabled = true;
        }
        const qr = await jsonRequest('/user/two-factor-qr-code', { signal });
        const body = await qr.json();
        if (typeof body?.svg !== 'string' || !body.svg) throw new Error();
        svg = body.svg;
        const recovery = await jsonRequest('/user/two-factor-recovery-codes', { signal });
        const codes: unknown = await recovery.json();
        if (!Array.isArray(codes) || !codes.every((code) => typeof code === 'string')) throw new Error();
        return { step: 'scan', svg, codes };
    } catch (error) {
        if (error instanceof HttpError && error.response.status === 423) return { step: 'password', enabled };
        if (svg) return { step: 'scan', svg, codes: [], warning: 'Záložní kódy se nepodařilo načíst.' };
        return {
            step: 'error',
            message: enabled ? 'QR kód se nepodařilo načíst.' : 'Dvoufázové ověření se nepodařilo zapnout.',
        };
    }
}
