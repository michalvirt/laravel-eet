import { DataTableRow } from '../../../components/ui/DataTable';
import LinkButton from '../../../components/ui/LinkButton';
import { sourceLabel } from '../labels';
import ResultChip from './ResultChip';

export type TransactionSummary = {
    id: string;
    requested_at: string;
    document_number: string | null;
    verification: boolean;
    attempt_number: number;
    result: string;
    error_code: string | null;
    source: string;
    user: string | null;
};

export default function TransactionRow({ transaction }: { transaction: TransactionSummary }) {
    return (
        <DataTableRow
            name={`${transaction.requested_at} ${transaction.document_number ?? 'ověřovací volání'}`}
            cells={[
                { label: 'Odesláno', value: transaction.requested_at },
                {
                    label: 'Doklad',
                    value: transaction.verification ? 'ověřovací volání' : transaction.document_number,
                },
                { label: 'Pokus', value: String(transaction.attempt_number) },
                { label: 'Výsledek', value: <ResultChip result={transaction.result} /> },
                { label: 'Chybový kód', value: transaction.error_code },
                {
                    label: 'Spustil',
                    value: [sourceLabel(transaction.source), transaction.user].filter(Boolean).join(' · '),
                },
                {
                    label: '',
                    value: <LinkButton href={`/eet/transactions/${transaction.id}`}>Detail</LinkButton>,
                },
            ]}
        />
    );
}
