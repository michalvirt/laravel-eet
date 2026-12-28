import { useForm } from '@inertiajs/react';
import { Button, MenuItem, Stack } from '@mui/material';
import FormField from '../../../components/ui/FormField';
import { seriesKinds, type Device } from '../types';

export default function SeriesForm({ devices, year }: { devices: Device[]; year: string }) {
    const form = useForm({
        kind: 'cash',
        prefix: `PH${year}`,
        next_number: 1,
        eet_device_id: devices[0]?.id ?? '',
    });

    return (
        <Stack
            component="form"
            spacing={2}
            sx={{ mt: 2, maxWidth: 480 }}
            onSubmit={(event) => {
                event.preventDefault();
                form.post('/settings/series');
            }}
        >
            <FormField form={form} name="kind" label="Druh" select>
                {Object.entries(seriesKinds).map(([value, label]) => (
                    <MenuItem key={value} value={value}>
                        {label}
                    </MenuItem>
                ))}
            </FormField>
            <FormField
                form={form}
                name="prefix"
                label="Prefix"
                helperText={`Obsahuje rok ${year}, například PH${year}.`}
                slotProps={{
                    htmlInput: { autoCapitalize: 'characters', style: { textTransform: 'uppercase' } },
                }}
            />
            <FormField
                form={form}
                name="next_number"
                label="Další číslo"
                type="number"
                slotProps={{ htmlInput: { inputMode: 'numeric', min: 1 } }}
            />
            <FormField
                form={form}
                name="eet_device_id"
                label="Zařízení"
                select
                slotProps={{ select: { displayEmpty: true }, inputLabel: { shrink: true } }}
            >
                <MenuItem value="">Bez zařízení</MenuItem>
                {devices.map((device) => (
                    <MenuItem key={device.id} value={device.id}>
                        {device.name} ({device.id_pokl})
                    </MenuItem>
                ))}
            </FormField>
            <Button type="submit" variant="contained" disabled={form.processing}>
                Přidat řadu
            </Button>
        </Stack>
    );
}
