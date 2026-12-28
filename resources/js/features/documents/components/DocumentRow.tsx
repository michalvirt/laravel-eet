import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmButton from '../../../components/ui/ConfirmButton';
import { DataTableRow } from '../../../components/ui/DataTable';
import Money from '../../../components/ui/Money';
import StatusChip from '../../../components/ui/StatusChip';
import { canBeSent, eetStatusTone } from '../eetStatus';
import { eetStatusLabel, paymentLabel } from '../labels';

export type DocumentSummary = {
    id: string;
    document_number: string;
    amount_due: string;
    payment_method: string;
    eet_status: string | null;
    issued_at: string;
};

type Props = { document: DocumentSummary; canSend: boolean; endpoint: string };

export default function DocumentRow({ document, canSend, endpoint }: Props) {
    const [sending, setSending] = useState(false);

    return (
        <DataTableRow
            name={document.document_number}
            cells={[
                {
                    label: 'Doklad',
                    value: (
                        <Link
                            href={`/documents/${document.id}`}
                            style={{ display: 'inline-block', padding: '8px 0', fontWeight: 600 }}
                        >
                            {document.document_number}
                        </Link>
                    ),
                },
                { label: 'Čas', value: document.issued_at },
                { label: 'Částka', value: <Money amount={document.amount_due} /> },
                { label: 'Platba', value: paymentLabel(document.payment_method) },
                {
                    label: 'EET',
                    value: (
                        <StatusChip
                            tone={eetStatusTone(document.eet_status)}
                            label={eetStatusLabel(document.eet_status)}
                        />
                    ),
                },
                {
                    label: '',
                    value: canSend && canBeSent(document.eet_status) && (
                        <ConfirmButton
                            variant="outlined"
                            disabled={sending}
                            title="Odeslat zprávu"
                            message={`Odeslat ${document.document_number} na ${endpoint}?`}
                            confirmLabel="Odeslat"
                            onConfirm={() => {
                                setSending(true);
                                router.post(
                                    `/documents/${document.id}/send`,
                                    {},
                                    { onFinish: () => setSending(false) },
                                );
                            }}
                        >
                            Odeslat
                        </ConfirmButton>
                    ),
                },
            ]}
        />
    );
}
