import { DataTable, DataTableRow } from '../../../components/ui/DataTable';
import EmptyState from '../../../components/ui/EmptyState';

export type AuditEntry = {
    id: string;
    event: string;
    created_at: string;
    process: string | null;
    message: string | null;
};

export default function AuditTable({ entries }: { entries: AuditEntry[] }) {
    if (entries.length === 0) {
        return <EmptyState text="Zatím žádná událost." />;
    }

    return (
        <DataTable label="Události" headers={['Čas', 'Událost', 'Postup', 'Zpráva']}>
            {entries.map((entry) => (
                <DataTableRow
                    key={entry.id}
                    name={entry.event}
                    cells={[
                        { label: 'Čas', value: entry.created_at },
                        { label: 'Událost', value: entry.event },
                        { label: 'Postup', value: entry.process, long: true },
                        { label: 'Zpráva', value: entry.message, long: true },
                    ]}
                />
            ))}
        </DataTable>
    );
}
