import { DataTable } from '../../../components/ui/DataTable';
import EmptyState from '../../../components/ui/EmptyState';
import type { Device, Series } from '../types';
import SeriesForm from './SeriesForm';
import SeriesRow from './SeriesRow';

type Props = { series: Series[]; devices: Device[]; year: string };

export default function SeriesSection({ series, devices, year }: Props) {
    return (
        <section>
            {series.length === 0 ? (
                <EmptyState text="Zatím žádná řada." />
            ) : (
                <DataTable label="Číselné řady" headers={['Prefix', 'Druh', 'Další číslo', 'Stav', 'Akce']}>
                    {series.map((row) => (
                        <SeriesRow key={row.id} series={row} />
                    ))}
                </DataTable>
            )}
            <SeriesForm devices={devices} year={year} />
        </section>
    );
}
