import { useForm } from '@inertiajs/react';
import { Button, Stack, Typography } from '@mui/material';
import { DataTable, DataTableRow } from '../../../components/ui/DataTable';
import FormField from '../../../components/ui/FormField';
import type { Unit } from '../types';

export default function UnitSection({ units }: { units: Unit[] }) {
    const form = useForm({ id_jednotky: '', name: '' });

    return (
        <section>
            <Typography variant="h6" component="h2" sx={{ mt: 4, mb: 1 }}>
                Evidenční jednotka
            </Typography>
            {units.length > 0 && (
                <DataTable label="Evidenční jednotky" headers={['Název', 'Číslo']}>
                    {units.map((unit) => (
                        <DataTableRow
                            key={unit.id}
                            name={unit.name}
                            cells={[
                                { label: 'Název', value: unit.name },
                                { label: 'Číslo', value: unit.id_jednotky },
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
                    form.post('/settings/units', { preserveScroll: true });
                }}
            >
                <FormField
                    form={form}
                    name="id_jednotky"
                    label="ID jednotky"
                    helperText="Číslo z portálu MOJE daně"
                    slotProps={{ htmlInput: { inputMode: 'numeric' } }}
                />
                <FormField form={form} name="name" label="Název provozovny" />
                <Button type="submit" variant="outlined" disabled={form.processing}>
                    Přidat jednotku
                </Button>
            </Stack>
        </section>
    );
}
