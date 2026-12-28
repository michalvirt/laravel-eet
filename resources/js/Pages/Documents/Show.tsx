import { Stack, Typography } from '@mui/material';
import Money from '../../components/ui/Money';
import Page from '../../components/ui/Page';
import PageHeader from '../../components/ui/PageHeader';
import EetStatus from '../../features/documents/components/EetStatus';
import EmailReceipt from '../../features/documents/components/EmailReceipt';
import PaymentQr from '../../features/documents/components/PaymentQr';
import PdfActions from '../../features/documents/components/PdfActions';
import { CancelReceipt, SendReceipt } from '../../features/documents/components/ReceiptActions';
import ReceiptLines from '../../features/documents/components/ReceiptLines';
import { canBeSent } from '../../features/documents/eetStatus';
import { paymentLabel } from '../../features/documents/labels';

type Props = {
    document: {
        id: string;
        document_number: string;
        amount_due: string;
        payment_method: string;
        customer_email?: string | null;
        sold_at?: string | null;
        eet: {
            status: string | null;
            pok_code: string | null;
            late?: boolean;
            certificate: { serial: string | null; fingerprint: string | null } | null;
        };
        lines: { name: string; total_with_vat: string }[];
    };
    can_storno: boolean;
    can_send_eet?: boolean;
};

export default function Show({ document, can_storno, can_send_eet = false }: Props) {
    const { id, document_number: number, eet } = document;

    return (
        <Page>
            <PageHeader title={number} />
            <Typography variant="h4" component="p" sx={{ mb: 1 }}>
                <Money amount={document.amount_due} />
            </Typography>
            <Typography sx={{ mb: 1 }}>{paymentLabel(document.payment_method)}</Typography>
            {document.sold_at && (
                <Typography sx={{ mb: 1 }}>Zapsáno dodatečně, prodej {document.sold_at}</Typography>
            )}
            <EetStatus status={eet.status} pok={eet.pok_code} late={eet.late} />
            {eet.certificate?.serial && (
                <Typography variant="body2" sx={{ mt: 1, overflowWrap: 'anywhere' }}>
                    Certifikát {eet.certificate.serial} · {eet.certificate.fingerprint}
                </Typography>
            )}
            <ReceiptLines lines={document.lines} />
            {/* Keyed so that prepared files and QR codes never carry over to another document. */}
            <Stack key={id} spacing={1.5} sx={{ mt: 2 }}>
                {can_send_eet && canBeSent(eet.status) && <SendReceipt id={id} number={number} />}
                {document.payment_method === 'bank_transfer' && eet.status === 'awaiting_trigger' && (
                    <PaymentQr id={id} />
                )}
                <PdfActions id={id} number={number} />
                <EmailReceipt id={id} email={document.customer_email ?? null} />
                {can_storno && <CancelReceipt id={id} number={number} method={document.payment_method} />}
            </Stack>
        </Page>
    );
}
