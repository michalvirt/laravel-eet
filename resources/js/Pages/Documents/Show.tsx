import { Stack, Typography } from '@mui/material';
import Layout from '../../Layout';
import PaymentQr from '../../features/documents/PaymentQr';
import PdfActions from '../../features/documents/PdfActions';
import { CancelReceipt, SendReceipt } from '../../features/documents/ReceiptActions';
import { eetStatusLabel } from '../../features/documents/labels';

type Props = {
    document: {
        id: string;
        document_number: string;
        amount_due: string;
        payment_method: string;
        eet: {
            status: string | null;
            pok_code: string | null;
            certificate: { serial: string | null; fingerprint: string | null } | null;
        };
        lines: { name: string; total_with_vat: string }[];
    };
    can_storno: boolean;
};

export default function Show({ document, can_storno }: Props) {
    const { id, document_number: number, eet } = document;
    return (
        <Layout>
            <Typography variant="h5">{number}</Typography>
            <Typography variant="h4" sx={{ my: 1 }}>
                {document.amount_due} Kč
            </Typography>
            <Typography>
                EET: {eetStatusLabel(eet.status)} {eet.pok_code ? `· ${eet.pok_code}` : ''}
            </Typography>
            {eet.certificate && (
                <Typography variant="body2">
                    Certifikát {eet.certificate.serial} · {eet.certificate.fingerprint}
                </Typography>
            )}
            {document.lines.map((line, index) => (
                <Typography key={index}>
                    {line.name} · {line.total_with_vat} Kč
                </Typography>
            ))}
            <Stack key={id} spacing={1} sx={{ mt: 2 }}>
                {eet.status !== 'sent' && eet.status !== 'not_applicable' && (
                    <SendReceipt id={id} number={number} />
                )}
                {document.payment_method === 'bank_transfer' && eet.status === 'awaiting_trigger' && (
                    <PaymentQr id={id} />
                )}
                <PdfActions id={id} number={number} />
                {can_storno && <CancelReceipt id={id} number={number} method={document.payment_method} />}
            </Stack>
        </Layout>
    );
}
