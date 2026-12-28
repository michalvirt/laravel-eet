import Page from '../../components/ui/Page';
import PageHeader from '../../components/ui/PageHeader';
import DeviceSection from '../../features/series/components/DeviceSection';
import SeriesSection from '../../features/series/components/SeriesSection';
import UnitSection from '../../features/series/components/UnitSection';
import type { Certificate, Device, Series, Unit } from '../../features/series/types';

type Props = {
    series: Series[];
    units: Unit[];
    devices: Device[];
    certificates: Certificate[];
    year: string;
};

export default function SeriesPage({ series, units, devices, certificates, year }: Props) {
    return (
        <Page wide>
            <PageHeader title="Číselné řady" />
            <SeriesSection series={series} devices={devices} year={year} />
            <UnitSection units={units} />
            <DeviceSection devices={devices} units={units} certificates={certificates} />
        </Page>
    );
}
