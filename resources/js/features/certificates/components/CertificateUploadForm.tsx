import { useForm } from '@inertiajs/react';
import { Button, Stack, Typography } from '@mui/material';
import FormField from '../../../components/ui/FormField';

export default function CertificateUploadForm() {
    const form = useForm<{ label: string; password: string; certificate: File | null }>({
        label: '',
        password: '',
        certificate: null,
    });

    return (
        <Stack
            component="form"
            spacing={2}
            sx={{ mt: 3, maxWidth: 480 }}
            onSubmit={(event) => {
                event.preventDefault();
                form.post('/settings/certificates', { forceFormData: true });
            }}
        >
            <Typography variant="h6" component="h2">
                Nahrát certifikát
            </Typography>
            <FormField form={form} name="label" label="Název" />
            <FormField form={form} name="password" label="Heslo .p12" type="password" autoComplete="off" />
            <Button component="label" variant="outlined">
                {form.data.certificate?.name ?? 'Vybrat soubor .p12'}
                <input
                    type="file"
                    accept=".p12,.pfx"
                    aria-label="Soubor certifikátu"
                    style={{ position: 'absolute', width: 1, height: 1, opacity: 0 }}
                    onChange={(event) => form.setData('certificate', event.target.files?.[0] ?? null)}
                />
            </Button>
            <Button type="submit" variant="contained" disabled={form.processing || !form.data.certificate}>
                Nahrát
            </Button>
        </Stack>
    );
}
