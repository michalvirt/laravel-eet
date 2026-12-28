import { DataTable } from '../../../components/ui/DataTable';
import EmptyState from '../../../components/ui/EmptyState';
import TransactionRow, { type TransactionSummary } from './TransactionRow';

const headers = ['Odesláno', 'Doklad', 'Pokus', 'Výsledek', 'Chybový kód', 'Spustil', 'Akce'];

export default function TransactionTable({ transactions }: { transactions: TransactionSummary[] }) {
    if (transactions.length === 0) {
        return <EmptyState text="Žádná komunikace neodpovídá výběru." />;
    }

    return (
        <DataTable label="Komunikace s EET" headers={headers}>
            {transactions.map((transaction) => (
                <TransactionRow key={transaction.id} transaction={transaction} />
            ))}
        </DataTable>
    );
}
