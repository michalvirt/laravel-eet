import { useForm } from '@inertiajs/react';
import { Alert, Button, Stack, TextField, Typography } from '@mui/material';
import Layout from '../../Layout';

export default function Login() {
    const form = useForm({ email: '', password: '', remember: false });

    return (
        <Layout>
            <Typography variant="h5" sx={{ mb: 2 }}>
                Přihlášení
            </Typography>
            <Stack
                component="form"
                spacing={2}
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post('/login');
                }}
            >
                {form.errors.email && <Alert severity="error">{form.errors.email}</Alert>}
                <TextField
                    label="E-mail"
                    type="email"
                    value={form.data.email}
                    onChange={(event) => form.setData('email', event.target.value)}
                    autoComplete="username"
                />
                <TextField
                    label="Heslo"
                    type="password"
                    value={form.data.password}
                    onChange={(event) => form.setData('password', event.target.value)}
                    autoComplete="current-password"
                />
                <Button type="submit" variant="contained" disabled={form.processing}>
                    Přihlásit
                </Button>
                <Button href="/register">Založit účet</Button>
            </Stack>
        </Layout>
    );
}
