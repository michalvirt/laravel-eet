import { useForm } from '@inertiajs/react';
import FormField from '../../components/ui/FormField';
import LinkButton from '../../components/ui/LinkButton';
import Page from '../../components/ui/Page';
import PageHeader from '../../components/ui/PageHeader';
import AuthForm from '../../features/auth/components/AuthForm';

export default function ForgotPassword() {
    const form = useForm({ email: '' });

    return (
        <Page>
            <PageHeader title="Obnova hesla" />
            <AuthForm
                submit="Poslat odkaz"
                processing={form.processing}
                onSubmit={() => form.post('/forgot-password')}
            >
                <FormField form={form} name="email" label="E-mail" type="email" autoComplete="username" />
            </AuthForm>
            <LinkButton href="/login" sx={{ mt: 2 }}>
                Zpět na přihlášení
            </LinkButton>
        </Page>
    );
}
