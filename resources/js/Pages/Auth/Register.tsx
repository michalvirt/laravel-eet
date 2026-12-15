import { useForm } from '@inertiajs/react';
import { Button, Stack, TextField, Typography } from '@mui/material';
import Layout from '../../Layout';

export default function Register() {
    const form = useForm({ name: '', email: '', password: '', password_confirmation: '' });

    return (
        <Layout>
            <Typography variant="h5" sx={{ mb: 2 }}>
                Nový účet
            </Typography>
            <Stack
                component="form"
                spacing={2}
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post('/register');
                }}
            >
                <TextField
                    label="Jméno"
                    value={form.data.name}
                    onChange={(event) => form.setData('name', event.target.value)}
                    error={Boolean(form.errors.name)}
                    helperText={form.errors.name}
                />
                <TextField
                    label="E-mail"
                    type="email"
                    value={form.data.email}
                    onChange={(event) => form.setData('email', event.target.value)}
                    error={Boolean(form.errors.email)}
                    helperText={form.errors.email}
                />
                <TextField
                    label="Heslo"
                    type="password"
                    value={form.data.password}
                    onChange={(event) => form.setData('password', event.target.value)}
                    error={Boolean(form.errors.password)}
                    helperText={form.errors.password ?? 'Nejméně 12 znaků'}
                />
                <TextField
                    label="Heslo znovu"
                    type="password"
                    value={form.data.password_confirmation}
                    onChange={(event) => form.setData('password_confirmation', event.target.value)}
                />
                <Button type="submit" variant="contained" disabled={form.processing}>
                    Vytvořit účet
                </Button>
            </Stack>
        </Layout>
    );
}
