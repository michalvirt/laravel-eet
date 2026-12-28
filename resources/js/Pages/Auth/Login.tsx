import { useForm, usePage } from '@inertiajs/react';
import { Stack } from '@mui/material';
import FormField from '../../components/ui/FormField';
import LinkButton from '../../components/ui/LinkButton';
import Page from '../../components/ui/Page';
import PageHeader from '../../components/ui/PageHeader';
import AuthForm from '../../features/auth/components/AuthForm';

export default function Login() {
    const form = useForm({ email: '', password: '', remember: false });
    const features = usePage<{ features?: { registration: boolean } }>().props.features;

    return (
        <Page>
            <PageHeader title="Přihlášení" />
            <AuthForm submit="Přihlásit" processing={form.processing} onSubmit={() => form.post('/login')}>
                <FormField form={form} name="email" label="E-mail" type="email" autoComplete="username" />
                <FormField
                    form={form}
                    name="password"
                    label="Heslo"
                    type="password"
                    autoComplete="current-password"
                />
            </AuthForm>
            <Stack spacing={1} sx={{ mt: 2 }}>
                <LinkButton href="/forgot-password">Zapomenuté heslo</LinkButton>
                {features?.registration && <LinkButton href="/register">Založit účet</LinkButton>}
            </Stack>
        </Page>
    );
}
