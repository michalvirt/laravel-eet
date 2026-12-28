import { router, useForm } from '@inertiajs/react';
import { Box, Button, MenuItem, TextField } from '@mui/material';
import { resultLabels } from '../labels';

export type Filters = { from: string; to: string; result: string; document: string };

export default function TransactionFilters({ filters }: { filters: Filters }) {
    const form = useForm<Filters>(filters);
    const dateField = (name: 'from' | 'to', label: string) => (
        <TextField
            type="date"
            label={label}
            value={form.data[name]}
            onChange={(event) => form.setData(name, event.target.value)}
            slotProps={{ inputLabel: { shrink: true } }}
            fullWidth
        />
    );

    return (
        <Box
            component="form"
            sx={{
                display: 'grid',
                gap: 1,
                mb: 2,
                gridTemplateColumns: { xs: '1fr', sm: '1fr 1fr', lg: 'repeat(4, 1fr) auto' },
            }}
            onSubmit={(event) => {
                event.preventDefault();
                const used = Object.fromEntries(
                    Object.entries(form.data).filter(([, value]) => value !== ''),
                );
                router.get('/eet/transactions', used, { preserveState: true });
            }}
        >
            {dateField('from', 'Od')}
            {dateField('to', 'Do')}
            <TextField
                select
                label="Výsledek"
                value={form.data.result}
                onChange={(event) => form.setData('result', event.target.value)}
                fullWidth
            >
                <MenuItem value="">Vše</MenuItem>
                {Object.entries(resultLabels).map(([value, label]) => (
                    <MenuItem key={value} value={value}>
                        {label}
                    </MenuItem>
                ))}
            </TextField>
            <TextField
                label="Číslo dokladu"
                value={form.data.document}
                onChange={(event) => form.setData('document', event.target.value)}
                fullWidth
            />
            <Button type="submit" variant="contained">
                Filtrovat
            </Button>
        </Box>
    );
}
