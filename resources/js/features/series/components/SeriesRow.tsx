import { router } from '@inertiajs/react';
import { Button } from '@mui/material';
import ConfirmButton from '../../../components/ui/ConfirmButton';
import { DataTableRow } from '../../../components/ui/DataTable';
import StatusChip from '../../../components/ui/StatusChip';
import { seriesKinds, type Series } from '../types';

export default function SeriesRow({ series }: { series: Series }) {
    const toggle = () => router.post(`/settings/series/${series.id}/active`, {}, { preserveScroll: true });

    return (
        <DataTableRow
            name={series.prefix}
            cells={[
                { label: 'Prefix', value: <strong>{series.prefix}</strong> },
                { label: 'Druh', value: seriesKinds[series.kind] ?? 'jiná řada' },
                { label: 'Další číslo', value: String(series.next_number) },
                {
                    label: 'Stav',
                    value: (
                        <StatusChip
                            tone={series.is_active ? 'success' : 'default'}
                            label={series.is_active ? 'aktivní' : 'vypnutá'}
                        />
                    ),
                },
                {
                    label: '',
                    value: series.is_active ? (
                        <ConfirmButton
                            title="Číselná řada"
                            message={`Vypnout řadu ${series.prefix}?`}
                            confirmLabel="Vypnout"
                            onConfirm={toggle}
                        >
                            Vypnout
                        </ConfirmButton>
                    ) : (
                        <Button onClick={toggle}>Zapnout</Button>
                    ),
                },
            ]}
        />
    );
}
