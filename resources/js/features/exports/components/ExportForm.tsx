import { router } from '@inertiajs/react';
import { Alert, Button, MenuItem, Stack, TextField } from '@mui/material';
import { useState } from 'react';

export type ExportFilters = { format: string; from: string; to: string };
export type ExportPreview = { ready: number; waiting: number };

const formats = [
    { value: 'money_s3', label: 'Money S3' },
    { value: 'pohoda', label: 'Pohoda' },
];

type Props = { filters: ExportFilters; preview: ExportPreview };

/** Choosing a program or period asks the server how many documents it covers. */
export default function ExportForm({ filters, preview }: Props) {
    const [processing, setProcessing] = useState(false);

    const used = (next: ExportFilters) =>
        Object.fromEntries(Object.entries(next).filter(([, value]) => value !== ''));
    const change = (field: keyof ExportFilters, value: string) =>
        router.get('/exports', used({ ...filters, [field]: value }), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    const dateField = (field: 'from' | 'to', label: string) => (
        <TextField
            type="date"
            label={label}
            value={filters[field]}
            onChange={(event) => change(field, event.target.value)}
            slotProps={{ inputLabel: { shrink: true } }}
            fullWidth
        />
    );

    return (
        <Stack
            component="form"
            spacing={2}
            sx={{ mb: 3, maxWidth: 480 }}
            onSubmit={(event) => {
                event.preventDefault();
                setProcessing(true);
                router.post('/exports', used(filters), { onFinish: () => setProcessing(false) });
            }}
        >
            <TextField
                select
                label="Účetní program"
                value={filters.format}
                onChange={(event) => change('format', event.target.value)}
            >
                {formats.map((format) => (
                    <MenuItem key={format.value} value={format.value}>
                        {format.label}
                    </MenuItem>
                ))}
            </TextField>
            <Stack direction="row" spacing={1}>
                {dateField('from', 'Od (datum plnění)')}
                {dateField('to', 'Do (datum plnění)')}
            </Stack>
            <Alert severity={preview.ready > 0 ? 'info' : 'warning'}>
                K exportu: {preview.ready} {preview.waiting > 0 && `· čeká na EET: ${preview.waiting}`}
            </Alert>
            <Button type="submit" variant="contained" disabled={processing || preview.ready === 0}>
                Vytvořit XML
            </Button>
        </Stack>
    );
}
