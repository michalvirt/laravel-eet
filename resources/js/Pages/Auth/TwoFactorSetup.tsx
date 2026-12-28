import { Alert, Stack, Typography } from '@mui/material';
import { useEffect, useState } from 'react';
import Page from '../../components/ui/Page';
import PasswordConfirmation from '../../features/two-factor/components/PasswordConfirmation';
import ScanCode from '../../features/two-factor/components/ScanCode';
import { loadEnrollment, type Enrollment } from '../../features/two-factor/enrollment';

type Props = { confirmed: boolean; enabled: boolean };
export default function TwoFactorSetup({ confirmed, enabled }: Props) {
    const [enrollment, setEnrollment] = useState<Enrollment>({ step: 'loading' });
    const [retry, setRetry] = useState<{ enabled: boolean } | null>(null);

    useEffect(() => {
        if (confirmed) return;
        const controller = new AbortController();
        void loadEnrollment(retry?.enabled ?? enabled, controller.signal).then((next) => {
            if (!controller.signal.aborted) setEnrollment(next);
        });
        return () => controller.abort();
    }, [confirmed, enabled, retry]);

    return (
        <Page>
            <Typography variant="h5" sx={{ mb: 2 }}>
                Dvoufázové ověření
            </Typography>
            <Stack spacing={2}>
                {confirmed && <Alert severity="success">Dvoufázové ověření je zapnuté.</Alert>}
                {!confirmed && enrollment.step === 'loading' && (
                    <Typography role="status">Načítám nastavení…</Typography>
                )}
                {!confirmed && enrollment.step === 'error' && (
                    <Alert severity="error">{enrollment.message}</Alert>
                )}
                {!confirmed && enrollment.step === 'password' && (
                    <PasswordConfirmation
                        onConfirmed={() => {
                            setEnrollment({ step: 'loading' });
                            setRetry({ enabled: enrollment.enabled });
                        }}
                    />
                )}
                {enrollment.step === 'scan' && (
                    <>
                        {!confirmed && <ScanCode svg={enrollment.svg} />}
                        {enrollment.warning && <Alert severity="warning">{enrollment.warning}</Alert>}
                        {enrollment.codes.length > 0 && (
                            <>
                                <Typography>Záložní kódy</Typography>
                                {enrollment.codes.map((code) => (
                                    <Typography key={code}>{code}</Typography>
                                ))}
                            </>
                        )}
                    </>
                )}
            </Stack>
        </Page>
    );
}
