import { useForm } from '@inertiajs/react';
import FormField from '../../components/ui/FormField';
import Page from '../../components/ui/Page';
import PageHeader from '../../components/ui/PageHeader';
import AuthForm from '../../features/auth/components/AuthForm';

export default function ConfirmPassword() {
    const form = useForm({ password: '' });

    return (
        <Page>
            <PageHeader title="Potvrďte heslo" />
            <AuthForm
                submit="Pokračovat"
                processing={form.processing}
                onSubmit={() => form.post('/user/confirm-password')}
            >
                <FormField
                    form={form}
                    name="password"
                    label="Heslo"
                    type="password"
                    autoComplete="current-password"
                />
            </AuthForm>
        </Page>
    );
}
