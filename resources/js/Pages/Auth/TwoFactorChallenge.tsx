import { useForm } from '@inertiajs/react';
import { Button } from '@mui/material';
import { useState } from 'react';
import FormField from '../../components/ui/FormField';
import Page from '../../components/ui/Page';
import PageHeader from '../../components/ui/PageHeader';
import AuthForm from '../../features/auth/components/AuthForm';

export default function TwoFactorChallenge() {
    const form = useForm({ code: '', recovery_code: '' });
    const [recovery, setRecovery] = useState(false);

    function switchMode() {
        setRecovery(!recovery);
        form.reset();
        form.clearErrors();
    }

    return (
        <Page>
            <PageHeader title="Ověřovací kód" />
            <AuthForm
                submit="Ověřit"
                processing={form.processing}
                onSubmit={() => form.post('/two-factor-challenge')}
            >
                {recovery ? (
                    <FormField
                        key="recovery"
                        form={form}
                        name="recovery_code"
                        label="Záložní kód"
                        autoComplete="off"
                    />
                ) : (
                    <FormField
                        key="code"
                        form={form}
                        name="code"
                        label="Kód z aplikace"
                        autoComplete="one-time-code"
                        slotProps={{ htmlInput: { inputMode: 'numeric' } }}
                    />
                )}
            </AuthForm>
            <Button type="button" onClick={switchMode} sx={{ mt: 2 }}>
                {recovery ? 'Použít kód z aplikace' : 'Použít záložní kód'}
            </Button>
        </Page>
    );
}
