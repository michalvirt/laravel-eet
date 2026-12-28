import { usePage } from '@inertiajs/react';
import { Alert } from '@mui/material';

type Shared = {
    eet_queue?: { sending_enabled: boolean; waiting: number; oldest_sale_at: string | null } | null;
};

export default function SendingOffBanner() {
    const queue = usePage<Shared>().props.eet_queue;
    if (!queue || queue.sending_enabled) {
        return null;
    }
    const hours = queue.oldest_sale_at
        ? Math.max(0, Math.floor((Date.now() - Date.parse(queue.oldest_sale_at)) / 3_600_000))
        : null;

    return (
        <Alert severity="warning" sx={{ mb: 2 }}>
            Odesílání EET je vypnuté. Čekající tržby: {queue.waiting}.
            {hours !== null && ` Nejstarší čeká ${hours} h.`}
        </Alert>
    );
}
