import { useState } from 'react';
import { HttpError, jsonRequest } from '../../lib/http';

export type AresCompany = Record<string, unknown> & { dic?: string | null; eet_eic?: string | null };

/** Prefill from the public register; manual entry always stays possible. */
export function useAresLookup(onFound: (company: AresCompany) => void) {
    const [notice, setNotice] = useState('');
    const [loading, setLoading] = useState(false);

    async function lookup(ico: string) {
        setLoading(true);
        setNotice('');
        try {
            const response = await jsonRequest('/companies/ares-lookup', {
                method: 'POST',
                body: JSON.stringify({ ico }),
            });
            const body = await response.json();
            if (body.company) {
                onFound(body.company);
                setNotice(body.warnings?.join(' ') || 'Údaje z ARES, zkontrolujte je.');
            } else {
                setNotice(
                    body.outcome === 'unavailable'
                        ? 'ARES není dostupný, vyplňte údaje ručně.'
                        : 'Subjekt se nepodařilo předvyplnit.',
                );
            }
        } catch (error) {
            setNotice(
                error instanceof HttpError && error.response.status === 422
                    ? 'Zkontrolujte zadané IČO.'
                    : 'ARES není dostupný, vyplňte údaje ručně.',
            );
        } finally {
            setLoading(false);
        }
    }

    return { notice, loading, lookup };
}
