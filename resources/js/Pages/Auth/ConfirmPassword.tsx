import { useForm } from '@inertiajs/react';
import { Button, Stack, TextField, Typography } from '@mui/material';
import Layout from '../../Layout';

export default function ConfirmPassword() {
    const form = useForm({ password: '' });

    return (
        <Layout>
            <Typography variant="h5" sx={{ mb: 2 }}>
                Potvrďte heslo
            </Typography>
            <Stack
                component="form"
                spacing={2}
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post('/user/confirm-password');
                }}
            >
                <TextField
                    type="password"
                    label="Heslo"
                    value={form.data.password}
                    onChange={(event) => form.setData('password', event.target.value)}
                />
                <Button type="submit" variant="contained">
                    Pokračovat
                </Button>
            </Stack>
        </Layout>
    );
}
