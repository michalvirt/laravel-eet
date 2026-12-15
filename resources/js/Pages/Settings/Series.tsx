import { router, useForm } from '@inertiajs/react';
import { Button, MenuItem, Stack, TextField, Typography } from '@mui/material';
import Layout from '../../Layout';
import { useNotices } from '../../Notices';

type Series = {
    id: string;
    kind: string;
    prefix: string;
    next_number: number;
    is_active: boolean;
    eet_device_id: string | null;
};
type Unit = { id: string; id_jednotky: string; name: string };
type Device = { id: string; name: string; id_pokl: string; eet_unit_id: string };
type Certificate = { id: string; label: string };

const kinds: Record<string, string> = { cash: 'Hotovost', transfer: 'Převod', manual_backup: 'Ruční řada' };

export default function SeriesPage({
    series,
    units,
    devices,
    certificates,
    year,
}: {
    series: Series[];
    units: Unit[];
    devices: Device[];
    certificates: Certificate[];
    year: string;
}) {
    const seriesForm = useForm({
        kind: 'cash',
        prefix: `PH${year}`,
        next_number: 1,
        eet_device_id: devices[0]?.id ?? '',
    });
    const unitForm = useForm({ id_jednotky: '', name: '' });
    const deviceForm = useForm({
        eet_unit_id: units[0]?.id ?? '',
        id_pokl: '',
        name: '',
        eet_certificate_id: certificates[0]?.id ?? '',
    });
    const notices = useNotices();

    return (
        <Layout>
            <Typography variant="h5">Číselné řady</Typography>
            <Typography sx={{ mb: 2 }}>
                Prefix obsahuje rok {year}, například PH{year}.
            </Typography>
            {series.map((row) => (
                <Stack key={row.id} direction="row" spacing={1} sx={{ mb: 1, alignItems: 'center' }}>
                    <Typography sx={{ flexGrow: 1 }}>
                        {row.prefix} · {kinds[row.kind] ?? 'jiná řada'} · další {row.next_number} ·{' '}
                        {row.is_active ? 'aktivní' : 'vypnutá'}
                    </Typography>
                    <Button
                        onClick={async () => {
                            const turningOff = row.is_active;
                            if (
                                turningOff &&
                                !(await notices.confirm({
                                    title: 'Číselná řada',
                                    message: `Vypnout řadu ${row.prefix}?`,
                                    confirmLabel: 'Vypnout',
                                }))
                            ) {
                                return;
                            }
                            router.post(`/settings/series/${row.id}/active`);
                        }}
                    >
                        {row.is_active ? 'Vypnout' : 'Zapnout'}
                    </Button>
                </Stack>
            ))}
            <Stack
                component="form"
                spacing={2}
                sx={{ mt: 2 }}
                onSubmit={(event) => {
                    event.preventDefault();
                    seriesForm.post('/settings/series');
                }}
            >
                <TextField
                    select
                    label="Druh"
                    value={seriesForm.data.kind}
                    onChange={(event) => seriesForm.setData('kind', event.target.value)}
                >
                    {Object.entries(kinds).map(([value, label]) => (
                        <MenuItem key={value} value={value}>
                            {label}
                        </MenuItem>
                    ))}
                </TextField>
                <TextField
                    label="Prefix"
                    value={seriesForm.data.prefix}
                    onChange={(event) => seriesForm.setData('prefix', event.target.value.toUpperCase())}
                    error={Boolean(seriesForm.errors.prefix)}
                    helperText={seriesForm.errors.prefix}
                />
                <TextField
                    label="Další číslo"
                    type="number"
                    value={seriesForm.data.next_number}
                    onChange={(event) => seriesForm.setData('next_number', Number(event.target.value))}
                />
                <TextField
                    select
                    label="Zařízení"
                    value={seriesForm.data.eet_device_id}
                    onChange={(event) => seriesForm.setData('eet_device_id', event.target.value)}
                >
                    <MenuItem value="">Bez zařízení</MenuItem>
                    {devices.map((device) => (
                        <MenuItem key={device.id} value={device.id}>
                            {device.name} ({device.id_pokl})
                        </MenuItem>
                    ))}
                </TextField>
                <Button type="submit" variant="contained" disabled={seriesForm.processing}>
                    Přidat řadu
                </Button>
            </Stack>

            <Typography variant="h6" sx={{ mt: 4 }}>
                Evidenční jednotka
            </Typography>
            {units.map((unit) => (
                <Typography key={unit.id}>
                    {unit.name} · {unit.id_jednotky}
                </Typography>
            ))}
            <Stack
                component="form"
                spacing={2}
                sx={{ mt: 1 }}
                onSubmit={(event) => {
                    event.preventDefault();
                    unitForm.post('/settings/units');
                }}
            >
                <TextField
                    label="ID jednotky"
                    value={unitForm.data.id_jednotky}
                    onChange={(event) => unitForm.setData('id_jednotky', event.target.value)}
                    error={Boolean(unitForm.errors.id_jednotky)}
                    helperText={unitForm.errors.id_jednotky}
                />
                <TextField
                    label="Název provozovny"
                    value={unitForm.data.name}
                    onChange={(event) => unitForm.setData('name', event.target.value)}
                />
                <Button type="submit" variant="outlined">
                    Přidat jednotku
                </Button>
            </Stack>

            <Typography variant="h6" sx={{ mt: 4 }}>
                Pokladní zařízení
            </Typography>
            {devices.map((device) => (
                <Typography key={device.id}>
                    {device.name} · {device.id_pokl}
                </Typography>
            ))}
            <Stack
                component="form"
                spacing={2}
                sx={{ mt: 1 }}
                onSubmit={(event) => {
                    event.preventDefault();
                    deviceForm.post('/settings/devices');
                }}
            >
                <TextField
                    select
                    label="Jednotka"
                    value={deviceForm.data.eet_unit_id}
                    onChange={(event) => deviceForm.setData('eet_unit_id', event.target.value)}
                >
                    {units.map((unit) => (
                        <MenuItem key={unit.id} value={unit.id}>
                            {unit.name}
                        </MenuItem>
                    ))}
                </TextField>
                <TextField
                    label="ID pokladny"
                    value={deviceForm.data.id_pokl}
                    onChange={(event) => deviceForm.setData('id_pokl', event.target.value)}
                    error={Boolean(deviceForm.errors.id_pokl)}
                    helperText={deviceForm.errors.id_pokl}
                />
                <TextField
                    label="Název"
                    value={deviceForm.data.name}
                    onChange={(event) => deviceForm.setData('name', event.target.value)}
                />
                <TextField
                    select
                    label="Certifikát"
                    value={deviceForm.data.eet_certificate_id}
                    onChange={(event) => deviceForm.setData('eet_certificate_id', event.target.value)}
                >
                    <MenuItem value="">Bez certifikátu</MenuItem>
                    {certificates.map((certificate) => (
                        <MenuItem key={certificate.id} value={certificate.id}>
                            {certificate.label}
                        </MenuItem>
                    ))}
                </TextField>
                <Button type="submit" variant="outlined" disabled={units.length === 0}>
                    Přidat zařízení
                </Button>
            </Stack>
        </Layout>
    );
}
