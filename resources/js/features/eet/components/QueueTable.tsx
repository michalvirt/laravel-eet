import { DataTable } from '../../../components/ui/DataTable';
import EmptyState from '../../../components/ui/EmptyState';
import QueueRow, { type QueuedSale } from './QueueRow';

const headers = ['Doklad', 'Částka', 'Čas tržby', 'Stav', 'Pokusy', 'Poslední chyba', 'Akce'];

export default function QueueTable({ sales }: { sales: QueuedSale[] }) {
    if (sales.length === 0) {
        return <EmptyState text="Fronta je prázdná." />;
    }

    return (
        <DataTable label="Neodeslané tržby" headers={headers}>
            {sales.map((sale) => (
                <QueueRow key={sale.id} sale={sale} />
            ))}
        </DataTable>
    );
}
