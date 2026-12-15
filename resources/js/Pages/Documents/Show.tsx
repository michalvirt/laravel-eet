import { router, useForm } from '@inertiajs/react';
import { Button, Stack, Typography } from '@mui/material';
import { useState } from 'react';
import Layout from '../../Layout';
import { useNotices } from '../../Notices';

type Props = {
    document: {
        id: string;
        document_number: string;
        amount_due: string;
        payment_method: string;
        payment_status: string;
        is_contact_payment: boolean;
        eet: { status: string | null; pok_code: string | null; sale_at: string | null; certificate: { serial: string | null; fingerprint: string | null } | null };
        lines: { name: string; quantity: string; total_with_vat: string }[];
    };
    can_storno: boolean;
};

export default function Show({ document, can_storno }: Props) {
    const [qr, setQr] = useState<string | null>(null);
    const [readyPdf, setReadyPdf] = useState<File | null>(null);
    const storno = useForm({ refund_method: document.payment_method === 'cash' ? 'cash' : 'bank' });
    const notices = useNotices();

    async function showQr() {
        const token = decodeURIComponent(documentCookie('XSRF-TOKEN'));
        const response = await fetch(`/documents/${document.id}/present-qr`, { method: 'POST', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token } });
        if (!response.ok) {
            notices.reportError('QR se nepodařilo zobrazit.');
            return;
        }
        const body = await response.json();
        setQr(body.image);
    }

    async function preparePdf() {
        const response = await fetch(`/documents/${document.id}/pdf?present=1`);
        const blob = await response.blob();
        setReadyPdf(new File([blob], `${document.document_number}.pdf`, { type: 'application/pdf' }));
    }

    async function sharePdf() {
        if (!readyPdf) {
            return;
        }
        if (navigator.canShare?.({ files: [readyPdf] })) {
            await navigator.share({ files: [readyPdf], title: document.document_number });
            return;
        }
        window.open(`/documents/${document.id}/pdf?present=1`, '_blank');
    }

    return (
        <Layout>
            <Typography variant="h5">{document.document_number}</Typography>
            <Typography variant="h4" sx={{ my: 1 }}>{document.amount_due} Kč</Typography>
            <Typography>EET: {document.eet.status ?? '—'} {document.eet.pok_code ? `· ${document.eet.pok_code}` : ''}</Typography>
            {document.eet.certificate && <Typography variant="body2">Certifikát {document.eet.certificate.serial} · {document.eet.certificate.fingerprint}</Typography>}
            {document.lines.map((line) => <Typography key={line.name}>{line.name} · {line.total_with_vat} Kč</Typography>)}
            <Stack spacing={1} sx={{ mt: 2 }}>
                {document.eet.status !== 'sent' && document.eet.status !== 'not_applicable' && (
                    <Button variant="contained" onClick={async () => {
                        if (await notices.confirm({ title: 'Odeslat zprávu', message: `Odeslat ${document.document_number}?`, confirmLabel: 'Odeslat' })) {
                            router.post(`/documents/${document.id}/send`);
                        }
                    }}>Odeslat</Button>
                )}
                {document.payment_method === 'bank_transfer' && document.eet.status === 'awaiting_trigger' && (
                    <>
                        <Button variant="outlined" onClick={showQr}>Zobrazit QR zákazníkovi</Button>
                        {qr && <div dangerouslySetInnerHTML={{ __html: qr }} />}
                        <Button variant="contained" onClick={async () => {
                            if (await notices.confirm({ title: 'Platba přijata', message: 'Odeslat tržbu do EET? Čas tržby se vezme z hodin serveru.', confirmLabel: 'Odeslat' })) {
                                router.post(`/documents/${document.id}/confirm-payment`);
                            }
                        }}>Platba přijata</Button>
                    </>
                )}
                <Button onClick={preparePdf} disabled={Boolean(readyPdf)}>Připravit PDF pro tisk</Button>
                <Button variant="contained" disabled={!readyPdf} onClick={sharePdf}>Sdílet / tisk</Button>
                {can_storno && (
                    <Button color="warning" onClick={async () => {
                        if (await notices.confirm({ title: 'Storno dokladu', message: `Opravdu stornovat doklad ${document.document_number}?`, confirmLabel: 'Stornovat' })) {
                            storno.post(`/documents/${document.id}/storno`);
                        }
                    }}>Storno</Button>
                )}
            </Stack>
        </Layout>
    );
}

function documentCookie(name: string): string {
    return document.cookie.split('; ').find((row) => row.startsWith(`${name}=`))?.split('=')[1] ?? '';
}
