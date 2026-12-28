import { Alert, Button, Stack, TextField, Typography } from '@mui/material';
import { useState } from 'react';
import { HttpError, jsonRequest } from '../../../lib/http';

export default function PasswordConfirmation({ onConfirmed }: { onConfirmed: () => void }) {
    const [password, setPassword] = useState('');
    const [error, setError] = useState('');
    const [processing, setProcessing] = useState(false);

    async function confirm() {
        setProcessing(true);
        setError('');
        try {
            await jsonRequest('/user/confirm-password', {
                method: 'POST',
                body: JSON.stringify({ password }),
            });
            onConfirmed();
        } catch (error) {
            setError(
                error instanceof HttpError && error.response.status === 422
                    ? 'Heslo nesedí.'
                    : 'Heslo se nepodařilo ověřit.',
            );
        } finally {
            setProcessing(false);
        }
    }

    return (
        <Stack
            component="form"
            spacing={2}
            sx={{ mb: 2 }}
            onSubmit={(event) => {
                event.preventDefault();
                void confirm();
            }}
        >
            <Typography>Pro zobrazení QR kódu nejdřív potvrďte heslo.</Typography>
            {error && <Alert severity="error">{error}</Alert>}
            <TextField
                type="password"
                autoComplete="current-password"
                label="Heslo"
                value={password}
                onChange={(event) => setPassword(event.target.value)}
            />
            <Button type="submit" variant="contained" disabled={processing}>
                Pokračovat
            </Button>
        </Stack>
    );
}
