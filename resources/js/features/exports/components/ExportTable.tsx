import { Button } from '@mui/material';
import { DataTable, DataTableRow } from '../../../components/ui/DataTable';
import EmptyState from '../../../components/ui/EmptyState';

export type ExportSummary = {
    id: string;
    format: string;
    documents_count: number;
    created_at: string;
    period_from: string | null;
    period_to: string | null;
};

export const periodLabel = (from: string | null, to: string | null) => {
    if (from && to) return `${from} – ${to}`;
    if (from) return `od ${from}`;

    return to ? `do ${to}` : 'vše';
};

export default function ExportTable({ exports }: { exports: ExportSummary[] }) {
    if (exports.length === 0) {
        return <EmptyState text="Zatím žádný export." />;
    }

    return (
        <DataTable label="Historie exportů" headers={['Vytvořen', 'Program', 'Období', 'Dokladů', 'Akce']}>
            {exports.map((row) => (
                <DataTableRow
                    key={row.id}
                    name={`${row.format} ${row.created_at}`}
                    cells={[
                        { label: 'Vytvořen', value: row.created_at },
                        { label: 'Program', value: row.format },
                        { label: 'Období', value: periodLabel(row.period_from, row.period_to) },
                        { label: 'Dokladů', value: String(row.documents_count) },
                        {
                            label: '',
                            // A file download, so a plain link rather than an in-app visit.
                            value: (
                                <Button component="a" href={`/exports/${row.id}`} download>
                                    Stáhnout
                                </Button>
                            ),
                        },
                    ]}
                />
            ))}
        </DataTable>
    );
}
