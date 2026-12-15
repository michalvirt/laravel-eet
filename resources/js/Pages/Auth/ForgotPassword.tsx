import { useForm } from '@inertiajs/react';
import { Button, Stack, TextField, Typography } from '@mui/material';
import Layout from '../../Layout';

export default function ForgotPassword() {
    const form = useForm({ email: '' });

    return (
        <Layout>
            <Typography variant="h5" sx={{ mb: 2 }}>
                Obnova hesla
            </Typography>
            <Stack
                component="form"
                spacing={2}
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post('/forgot-password');
                }}
            >
                <TextField
                    label="E-mail"
                    type="email"
                    value={form.data.email}
                    onChange={(event) => form.setData('email', event.target.value)}
                />
                <Button type="submit" variant="contained">
                    Poslat odkaz
                </Button>
            </Stack>
        </Layout>
    );
}
