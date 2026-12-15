import { useEffect, useState } from 'react';
import { HttpError, jsonRequest } from '../../lib/http';
import type { Line } from './fields';

type Preview = {
    total_amount: string;
    document_kind: 'non_vat' | 'simplified' | 'standard' | null;
    customer_required: boolean;
};
type Result = { status: 'ready'; value: Preview } | { status: 'error'; message: string };

export function useDocumentPreview(lines: Line[]): Result | { status: 'incomplete' | 'loading' } {
    const complete = lines.filter(
        (line) =>
            line.name.trim() !== '' &&
            [line.quantity, line.unit_price].every(
                (value) => value.trim() !== '' && Number.isFinite(Number(value)),
            ),
    );
    // Inertia clones form data on edits to unrelated fields. Debounce only actual preview changes.
    const body = complete.length ? JSON.stringify({ lines: complete }) : null;
    const [result, setResult] = useState<{ body: string; preview: Result } | null>(null);

    useEffect(() => {
        if (!body) return;
        const controller = new AbortController();
        const { signal } = controller;
        const timer = window.setTimeout(async () => {
            let preview: Result;
            try {
                const response = await jsonRequest('/documents/preview', { method: 'POST', body, signal });
                const value: Preview = await response.json();
                if (typeof value?.total_amount !== 'string') throw new Error();
                preview = { status: 'ready', value };
            } catch (error) {
                let message = 'Náhled dokladu se nepodařilo načíst.';
                if (error instanceof HttpError && error.response.status === 422) {
                    const validation = await error.response.json().catch(() => null);
                    if (typeof validation?.message === 'string') message = validation.message;
                }
                preview = { status: 'error', message };
            }
            if (!signal.aborted) setResult({ body, preview });
        }, 200);
        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [body]);

    if (!body) return { status: 'incomplete' };
    return result?.body === body ? result.preview : { status: 'loading' };
}
