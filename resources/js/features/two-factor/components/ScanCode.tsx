import { useForm } from '@inertiajs/react';
import { Button, Stack, TextField, Typography } from '@mui/material';

export default function ScanCode({ svg }: { svg: string }) {
    const form = useForm({ code: '' });
    return (
        <Stack
            component="form"
            spacing={2}
            onSubmit={(event) => {
                event.preventDefault();
                form.post('/user/confirmed-two-factor-authentication');
            }}
        >
            <Typography>Naskenujte kód v ověřovací aplikaci a zadejte šestimístný kód.</Typography>
            <div
                role="img"
                aria-label="QR kód pro ověřovací aplikaci"
                dangerouslySetInnerHTML={{ __html: svg }}
            />
            <TextField
                label="Potvrzovací kód"
                autoComplete="one-time-code"
                slotProps={{ htmlInput: { inputMode: 'numeric' } }}
                value={form.data.code}
                onChange={(event) => form.setData('code', event.target.value)}
            />
            <Button type="submit" variant="contained" disabled={form.processing}>
                Potvrdit kód
            </Button>
        </Stack>
    );
}
