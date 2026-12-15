import { useForm } from '@inertiajs/react';
import { Button, Stack, TextField, Typography } from '@mui/material';
import Layout from '../../Layout';

export default function TwoFactorChallenge() {
    const form = useForm({ code: '', recovery_code: '' });

    return (
        <Layout>
            <Typography variant="h5" sx={{ mb: 2 }}>
                Ověřovací kód
            </Typography>
            <Stack
                component="form"
                spacing={2}
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post('/two-factor-challenge');
                }}
            >
                <TextField
                    label="Kód z aplikace"
                    inputMode="numeric"
                    value={form.data.code}
                    onChange={(event) => form.setData('code', event.target.value)}
                />
                <Button type="submit" variant="contained">
                    Ověřit
                </Button>
            </Stack>
        </Layout>
    );
}
