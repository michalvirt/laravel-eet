import { Link, router } from '@inertiajs/react';
import { Stack } from '@mui/material';
import ConfirmButton from '../../../components/ui/ConfirmButton';
import { DataTableRow } from '../../../components/ui/DataTable';
import Money from '../../../components/ui/Money';
import StatusChip from '../../../components/ui/StatusChip';
import { eetStatusTone } from '../../documents/eetStatus';
import { eetStatusLabel } from '../../documents/labels';

export type QueuedSale = {
    id: string;
    document_id: string;
    document_number: string | null;
    amount: string;
    status: string;
    attempts: number;
    last_error: string | null;
    sale_at: string | null;
    age_hours: number | null;
    late: boolean;
};

export default function QueueRow({ sale }: { sale: QueuedSale }) {
    return (
        <DataTableRow
            name={sale.document_number ?? sale.id}
            cells={[
                {
                    label: 'Doklad',
                    value: <Link href={`/documents/${sale.document_id}`}>{sale.document_number}</Link>,
                },
                { label: 'Částka', value: <Money amount={sale.amount} /> },
                {
                    label: 'Čas tržby',
                    value: (
                        <Stack direction="row" spacing={1} component="span" sx={{ display: 'inline-flex' }}>
                            <span>
                                {sale.sale_at}
                                {sale.age_hours !== null && ` (${sale.age_hours} h)`}
                            </span>
                            {sale.late && <StatusChip tone="error" label="po lhůtě" />}
                        </Stack>
                    ),
                },
                {
                    label: 'Stav',
                    value: (
                        <StatusChip tone={eetStatusTone(sale.status)} label={eetStatusLabel(sale.status)} />
                    ),
                },
                { label: 'Pokusy', value: String(sale.attempts) },
                { label: 'Poslední chyba', value: sale.last_error, long: true },
                {
                    label: '',
                    value: (
                        <ConfirmButton
                            variant="outlined"
                            title="Odeslat zprávu"
                            message={`Odeslat ${sale.document_number}?`}
                            confirmLabel="Odeslat"
                            onConfirm={() => router.post(`/documents/${sale.document_id}/send`)}
                        >
                            Odeslat
                        </ConfirmButton>
                    ),
                },
            ]}
        />
    );
}
