import { router } from '@inertiajs/react';
import { Button, Stack, TextField } from '@mui/material';
import { useState } from 'react';
import CheckboxField from '../../../components/ui/CheckboxField';

export type DocumentFilters = { from: string; to: string; number: string; unconfirmed: boolean };

export const isSearching = (filters: DocumentFilters) =>
    Boolean(filters.from || filters.to || filters.number || filters.unconfirmed);

/** Finds documents older than today. Collapsed until it is needed. */
export default function DocumentSearch({ filters }: { filters: DocumentFilters }) {
    const [open, setOpen] = useState(isSearching(filters));
    const [draft, setDraft] = useState(filters);
    const dateField = (field: 'from' | 'to', label: string) => (
        <TextField
            type="date"
            label={label}
            value={draft[field]}
            onChange={(event) => setDraft({ ...draft, [field]: event.target.value })}
            slotProps={{ inputLabel: { shrink: true } }}
            fullWidth
        />
    );

    if (!open) {
        return (
            <Button onClick={() => setOpen(true)} sx={{ mb: 1 }}>
                Hledat starší doklady
            </Button>
        );
    }

    return (
        <Stack
            component="form"
            spacing={1.5}
            sx={{ mb: 2, maxWidth: 480 }}
            onSubmit={(event) => {
                event.preventDefault();
                const used = Object.entries(draft).filter(([, value]) => value !== '' && value !== false);
                router.get(
                    '/documents',
                    Object.fromEntries(used.map(([key, value]) => [key, value === true ? 1 : value])),
                );
            }}
        >
            <Stack direction="row" spacing={1}>
                {dateField('from', 'Od')}
                {dateField('to', 'Do')}
            </Stack>
            <TextField
                label="Číslo dokladu nebo jeho začátek"
                value={draft.number}
                onChange={(event) => setDraft({ ...draft, number: event.target.value.toUpperCase() })}
            />
            <CheckboxField
                label="Jen nepotvrzené QR platby"
                checked={draft.unconfirmed}
                onChange={(unconfirmed) => setDraft({ ...draft, unconfirmed })}
            />
            <Stack direction="row" spacing={1}>
                <Button type="submit" variant="contained">
                    Hledat
                </Button>
                {isSearching(filters) && (
                    <Button onClick={() => router.get('/documents')}>Zpět na dnešek</Button>
                )}
            </Stack>
        </Stack>
    );
}
