import { router } from '@inertiajs/react';
import { Alert, Button, Stack, TextField, Typography } from '@mui/material';
import { useEffect, useState } from 'react';
import Layout from '../../Layout';

type Props = { confirmed: boolean; enabled: boolean };

export default function TwoFactorSetup({ confirmed, enabled }: Props) {
    const [svg, setSvg] = useState<string | null>(null);
    const [codes, setCodes] = useState<string[]>([]);
    const [code, setCode] = useState('');
    const [password, setPassword] = useState('');
    const [needsPassword, setNeedsPassword] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        if (!confirmed) {
            void showQr(enabled);
        }
    }, [confirmed, enabled]);

    return (
        <Layout>
            <Typography variant="h5" sx={{ mb: 2 }}>Dvoufázové ověření</Typography>
            {confirmed && <Alert severity="success">Dvoufázové ověření je zapnuté.</Alert>}
            {error && <Alert severity="error" sx={{ mb: 2 }}>{error}</Alert>}
            {needsPassword && (
                <Stack spacing={2} sx={{ mb: 2 }}>
                    <Typography>Pro zobrazení QR kódu nejdřív potvrďte heslo.</Typography>
                    <TextField type="password" label="Heslo" value={password} onChange={(event) => setPassword(event.target.value)} />
                    <Button variant="contained" onClick={() => confirmPassword()}>Pokračovat</Button>
                </Stack>
            )}
            {svg && (
                <Stack spacing={2}>
                    <Typography>Naskenujte kód v ověřovací aplikaci a zadejte šestimístný kód.</Typography>
                    <div dangerouslySetInnerHTML={{ __html: svg }} />
                    <TextField label="Potvrzovací kód" inputMode="numeric" value={code} onChange={(event) => setCode(event.target.value)} />
                    <Button variant="contained" onClick={() => router.post('/user/confirmed-two-factor-authentication', { code })}>Potvrdit kód</Button>
                    {codes.length > 0 && (
                        <>
                            <Typography>Záložní kódy</Typography>
                            {codes.map((recovery) => <Typography key={recovery}>{recovery}</Typography>)}
                        </>
                    )}
                </Stack>
            )}
        </Layout>
    );

    async function confirmPassword() {
        const response = await fetch('/user/confirm-password', {
            method: 'POST',
            headers: jsonHeaders(),
            body: JSON.stringify({ password }),
        });
        if (!response.ok) {
            setError('Heslo nesedí.');
            return;
        }
        setNeedsPassword(false);
        setError('');
        await showQr(false);
    }

    async function showQr(alreadyEnabled: boolean) {
        if (!alreadyEnabled) {
            const enabledResponse = await fetch('/user/two-factor-authentication', { method: 'POST', headers: jsonHeaders(), body: '{}' });
            if (enabledResponse.status === 423) {
                setNeedsPassword(true);
                return;
            }
            if (!enabledResponse.ok) {
                setError('Dvoufázové ověření se nepodařilo zapnout.');
                return;
            }
        }

        const qr = await fetch('/user/two-factor-qr-code', { headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrf() } });
        if (qr.status === 423) {
            setNeedsPassword(true);
            return;
        }
        const body = await qr.json() as { svg?: string };
        if (!body.svg) {
            setError('QR kód se nepodařilo načíst.');
            return;
        }
        setSvg(body.svg);

        const recovery = await fetch('/user/two-factor-recovery-codes', { headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrf() } });
        if (recovery.ok) {
            const list = await recovery.json();
            setCodes(Array.isArray(list) ? list : []);
        }
    }
}

function csrf(): string {
    return decodeURIComponent(document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
}

function jsonHeaders(): HeadersInit {
    return {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-XSRF-TOKEN': csrf(),
    };
}
