import { router } from '@inertiajs/react';
import { Button } from '@mui/material';
import { useState } from 'react';
import { useNotices } from '../../../Notices';
import { jsonRequest } from '../../../lib/http';

export default function PaymentQr({ id }: { id: string }) {
    const notices = useNotices();
    const [image, setImage] = useState('');
    const [loading, setLoading] = useState(false);

    async function present() {
        setLoading(true);
        try {
            const response = await jsonRequest(`/documents/${id}/present-qr`, { method: 'POST' });
            const body = await response.json();
            if (typeof body?.image !== 'string' || !body.image) throw new Error();
            setImage(body.image);
        } catch {
            notices.reportError('QR se nepodařilo zobrazit.');
        } finally {
            setLoading(false);
        }
    }

    async function confirmPayment() {
        if (
            await notices.confirm({
                title: 'Zákazník platbu odeslal',
                message:
                    'Odeslat tržbu do EET s aktuálním časem serveru? Nečekejte na připsání peněz. Pokud nedorazí, doklad stornujte.',
                confirmLabel: 'Odeslat',
            })
        ) {
            router.post(`/documents/${id}/confirm-payment`);
        }
    }
    return (
        <>
            <Button variant="outlined" disabled={loading} onClick={present}>
                Zobrazit QR zákazníkovi
            </Button>
            {image && (
                <div role="img" aria-label="Platební QR kód" dangerouslySetInnerHTML={{ __html: image }} />
            )}
            <Button variant="contained" onClick={confirmPayment}>
                Zákazník platbu odeslal
            </Button>
        </>
    );
}
