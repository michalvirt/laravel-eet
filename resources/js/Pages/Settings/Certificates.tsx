import { useForm } from '@inertiajs/react';
import { Button, Stack, TextField, Typography } from '@mui/material';
import Layout from '../../Layout';

type Certificate = {
    id: string;
    label: string;
    serial: string;
    expires_at: string | null;
    status: string;
    fingerprint: string;
};

export default function Certificates({ certificates }: { certificates: Certificate[] }) {
    const form = useForm<{ label: string; password: string; certificate: File | null }>({
        label: '',
        password: '',
        certificate: null,
    });

    return (
        <Layout>
            <Typography variant="h5">Certifikáty</Typography>
            {certificates.map((certificate) => (
                <Typography key={certificate.id}>
                    {certificate.label} · {certificate.serial} · {certificate.fingerprint} ·{' '}
                    {certificate.expires_at} · {certificate.status === 'active' ? 'aktivní' : 'neaktivní'}
                </Typography>
            ))}
            <Stack
                component="form"
                spacing={2}
                sx={{ mt: 2 }}
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post('/settings/certificates', { forceFormData: true });
                }}
            >
                <TextField
                    label="Název"
                    value={form.data.label}
                    onChange={(event) => form.setData('label', event.target.value)}
                />
                <TextField
                    label="Heslo .p12"
                    type="password"
                    value={form.data.password}
                    onChange={(event) => form.setData('password', event.target.value)}
                />
                <input
                    type="file"
                    accept=".p12,.pfx"
                    onChange={(event) => form.setData('certificate', event.target.files?.[0] ?? null)}
                />
                <Button type="submit" variant="contained">
                    Nahrát
                </Button>
            </Stack>
        </Layout>
    );
}
