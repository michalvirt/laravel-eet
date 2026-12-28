import { useForm } from '@inertiajs/react';
import { Button, MenuItem, Stack, Typography } from '@mui/material';
import { DataTable, DataTableRow } from '../../../components/ui/DataTable';
import FormField from '../../../components/ui/FormField';
import type { Certificate, Device, Unit } from '../types';

type Props = { devices: Device[]; units: Unit[]; certificates: Certificate[] };

export default function DeviceSection({ devices, units, certificates }: Props) {
    const form = useForm({
        eet_unit_id: units[0]?.id ?? '',
        id_pokl: '',
        name: '',
        eet_certificate_id: certificates[0]?.id ?? '',
    });

    return (
        <section>
            <Typography variant="h6" component="h2" sx={{ mt: 4, mb: 1 }}>
                Pokladní zařízení
            </Typography>
            {devices.length > 0 && (
                <DataTable label="Pokladní zařízení" headers={['Název', 'ID pokladny']}>
                    {devices.map((device) => (
                        <DataTableRow
                            key={device.id}
                            name={device.name}
                            cells={[
                                { label: 'Název', value: device.name },
                                { label: 'ID pokladny', value: device.id_pokl },
                            ]}
                        />
                    ))}
                </DataTable>
            )}
            <Stack
                component="form"
                spacing={2}
                sx={{ mt: 2, maxWidth: 480 }}
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post('/settings/devices', { preserveScroll: true });
                }}
            >
                <FormField form={form} name="eet_unit_id" label="Jednotka" select>
                    {units.map((unit) => (
                        <MenuItem key={unit.id} value={unit.id}>
                            {unit.name}
                        </MenuItem>
                    ))}
                </FormField>
                <FormField form={form} name="id_pokl" label="ID pokladny" />
                <FormField form={form} name="name" label="Název" />
                <FormField
                    form={form}
                    name="eet_certificate_id"
                    label="Certifikát"
                    select
                    slotProps={{ select: { displayEmpty: true }, inputLabel: { shrink: true } }}
                >
                    <MenuItem value="">Bez certifikátu</MenuItem>
                    {certificates.map((certificate) => (
                        <MenuItem key={certificate.id} value={certificate.id}>
                            {certificate.label}
                        </MenuItem>
                    ))}
                </FormField>
                <Button type="submit" variant="outlined" disabled={units.length === 0 || form.processing}>
                    Přidat zařízení
                </Button>
            </Stack>
        </section>
    );
}
