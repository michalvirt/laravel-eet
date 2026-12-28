import { Button } from '@mui/material';
import { useState } from 'react';
import { useNotices } from '../../../Notices';

export default function PdfActions({ id, number }: { id: string; number: string }) {
    const [file, setFile] = useState<File | null>(null);
    const [loading, setLoading] = useState(false);
    const notices = useNotices();
    const url = `/documents/${id}/pdf?present=1`;
    async function prepare() {
        setLoading(true);
        try {
            const response = await fetch(url, {
                mode: 'same-origin',
                headers: { Accept: 'application/pdf' },
            });
            if (
                !response.ok ||
                response.headers.get('Content-Type')?.split(';')[0].trim().toLowerCase() !== 'application/pdf'
            )
                throw new Error();
            const content = await response.arrayBuffer();
            if (new TextDecoder().decode(content.slice(0, 5)) !== '%PDF-') throw new Error();
            setFile(new File([content], `${number}.pdf`, { type: 'application/pdf' }));
        } catch {
            notices.reportError('PDF se nepodařilo připravit. Zkuste to znovu.');
        } finally {
            setLoading(false);
        }
    }
    async function share() {
        if (!file) return;
        try {
            if (navigator.share && navigator.canShare?.({ files: [file] })) {
                await navigator.share({ files: [file], title: number });
            } else {
                window.open(url, '_blank', 'noopener');
            }
        } catch (error) {
            if (!(error instanceof DOMException && error.name === 'AbortError')) {
                notices.reportError('PDF se nepodařilo sdílet.');
            }
        }
    }
    return (
        <>
            <Button onClick={prepare} disabled={loading || Boolean(file)}>
                Připravit PDF pro tisk
            </Button>
            <Button variant="contained" disabled={!file} onClick={share}>
                Sdílet / tisk
            </Button>
        </>
    );
}
