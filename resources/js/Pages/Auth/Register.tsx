import { useForm } from '@inertiajs/react';
import FormField from '../../components/ui/FormField';
import Page from '../../components/ui/Page';
import PageHeader from '../../components/ui/PageHeader';
import AuthForm from '../../features/auth/components/AuthForm';

export default function Register() {
    const form = useForm({ name: '', email: '', password: '', password_confirmation: '' });

    return (
        <Page>
            <PageHeader title="Nový účet" />
            <AuthForm
                submit="Vytvořit účet"
                processing={form.processing}
                onSubmit={() => form.post('/register')}
            >
                <FormField form={form} name="name" label="Jméno" autoComplete="name" />
                <FormField form={form} name="email" label="E-mail" type="email" autoComplete="username" />
                <FormField
                    form={form}
                    name="password"
                    label="Heslo"
                    type="password"
                    autoComplete="new-password"
                    helperText="Nejméně 12 znaků"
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
