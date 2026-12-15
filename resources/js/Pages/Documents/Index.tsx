import { router } from '@inertiajs/react';
import { Button, List, ListItem, ListItemButton, ListItemText, Typography } from '@mui/material';
import { useState } from 'react';
import Layout from '../../Layout';
import { useNotices } from '../../Notices';

type Row = {
    id: string;
    document_number: string;
    amount_due: string;
    payment_method: string;
    eet_status: string | null;
    issued_at: string;
};

export default function Index({ documents, unconfirmed, eet }: {
    documents: { data: Row[] };
    unconfirmed: number;
    eet: { endpoint: string; pending: number };
}) {
    const notices = useNotices();
    const [sending, setSending] = useState(false);
    const [sendingId, setSendingId] = useState<string | null>(null);

    async function sendOne(document: Row) {
        const accepted = await notices.confirm({
            title: 'Odeslat zprávu',
            message: `Odeslat ${document.document_number} na ${eet.endpoint}?`,
            confirmLabel: 'Odeslat',
        });
        if (!accepted) {
            return;
        }
        setSendingId(document.id);
        router.post(`/documents/${document.id}/send`, {}, { onFinish: () => setSendingId(null) });
    }

    return (
        <Layout>
            <Typography variant="h5">Dnešní doklady</Typography>
            {/* <Typography variant="body2" sx={{ my: 1 }}>Adresa odeslání je v souboru .env jako EET_ENDPOINT: {eet.endpoint}</Typography> */}
            {/* <Button variant="contained" disabled={sending} sx={{ mb: 1 }} onClick={async () => {
                const accepted = await notices.confirm({
                    title: 'Odeslat doklady',
                    message: `Odeslat neodeslané doklady (${eet.pending}) na ${eet.endpoint}?`,
                    confirmLabel: 'Odeslat',
                });
                if (!accepted) {
                    return;
                }
                setSending(true);
                router.post('/documents/send-pending', {}, { onFinish: () => setSending(false) });
            }}>Odeslat neodeslané ({eet.pending})</Button> */}
            {unconfirmed > 0 && <Typography>Nepotvrzené QR platby starší než den: {unconfirmed}</Typography>}
            <List>
                {documents.data.map((document) => (
                    <ListItem
                        key={document.id}
                        disablePadding
                        secondaryAction={document.eet_status === 'sent' || document.eet_status === 'not_applicable' ? undefined : (
                            <Button disabled={sendingId === document.id} onClick={() => sendOne(document)}>Odeslat</Button>
                        )}
                    >
                        <ListItemButton onClick={() => router.visit(`/documents/${document.id}`)}>
                            <ListItemText
                                primary={`${document.document_number} · ${document.amount_due} Kč`}
                                secondary={`${document.issued_at} · ${document.payment_method} · EET ${document.eet_status ?? '—'}`}
                            />
                        </ListItemButton>
                    </ListItem>
                ))}
            </List>
        </Layout>
    );
}
