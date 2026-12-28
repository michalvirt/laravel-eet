import { useForm } from '@inertiajs/react';
import { Alert } from '@mui/material';
import FormField from '../../components/ui/FormField';
import Page from '../../components/ui/Page';
import PageHeader from '../../components/ui/PageHeader';
import AuthForm from '../../features/auth/components/AuthForm';

export default function ChangePassword() {
    const form = useForm({ password: '', password_confirmation: '' });

    return (
        <Page>
            <PageHeader title="Zvolte si vlastní heslo" />
            <Alert severity="info" sx={{ mb: 2 }}>
                Přihlásili jste se dočasným heslem. Před pokračováním ho změňte.
            </Alert>
            <AuthForm
                submit="Uložit heslo"
                processing={form.processing}
                onSubmit={() => form.post('/password/change')}
            >
                <FormField
                    form={form}
                    name="password"
                    label="Nové heslo"
                    type="password"
                    autoComplete="new-password"
                    helperText="Nejméně 12 znaků"
                />
                <FormField
                    form={form}
                    name="password_confirmation"
                    label="Nové heslo znovu"
                    type="password"
                    autoComplete="new-password"
                />
            </AuthForm>
        </Page>
    );
}
