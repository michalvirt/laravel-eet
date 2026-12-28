import { useForm } from '@inertiajs/react';
import FormField from '../../components/ui/FormField';
import Page from '../../components/ui/Page';
import PageHeader from '../../components/ui/PageHeader';
import AuthForm from '../../features/auth/components/AuthForm';

export default function ResetPassword({ token, email }: { token: string; email: string }) {
    const form = useForm({ token, email, password: '', password_confirmation: '' });

    return (
        <Page>
            <PageHeader title="Nové heslo" />
            <AuthForm
                submit="Uložit"
                processing={form.processing}
                onSubmit={() => form.post('/reset-password')}
            >
                <FormField
                    form={form}
                    name="password"
                    label="Heslo"
                    type="password"
                    autoComplete="new-password"
                />
                <FormField
                    form={form}
                    name="password_confirmation"
                    label="Heslo znovu"
                    type="password"
                    autoComplete="new-password"
                />
            </AuthForm>
        </Page>
    );
}
