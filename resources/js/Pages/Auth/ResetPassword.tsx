import { useForm } from '@inertiajs/react';
import { Button, Stack, TextField, Typography } from '@mui/material';
import Layout from '../../Layout';

export default function ResetPassword({ token, email }: { token: string; email: string }) {
    const form = useForm({ token, email, password: '', password_confirmation: '' });

    return (
        <Layout>
            <Typography variant="h5" sx={{ mb: 2 }}>
                Nové heslo
            </Typography>
            <Stack
                component="form"
                spacing={2}
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post('/reset-password');
                }}
            >
                <TextField
                    label="Heslo"
                    type="password"
                    value={form.data.password}
                    onChange={(event) => form.setData('password', event.target.value)}
                />
                <TextField
                    label="Heslo znovu"
                    type="password"
                    value={form.data.password_confirmation}
                    onChange={(event) => form.setData('password_confirmation', event.target.value)}
                />
                <Button type="submit" variant="contained">
                    Uložit
                </Button>
            </Stack>
        </Layout>
    );
}
