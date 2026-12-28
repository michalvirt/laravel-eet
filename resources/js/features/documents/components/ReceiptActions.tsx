import { router, useForm } from '@inertiajs/react';
import { Button } from '@mui/material';
import { useNotices } from '../../../Notices';

type ReceiptActionProps = { id: string; number: string };
export function SendReceipt({ id, number }: ReceiptActionProps) {
    const notices = useNotices();
    return (
        <Button
            variant="contained"
            onClick={async () => {
                if (
                    await notices.confirm({
                        title: 'Odeslat zprávu',
                        message: `Odeslat ${number}?`,
                        confirmLabel: 'Odeslat',
                    })
                ) {
                    router.post(`/documents/${id}/send`);
                }
            }}
        >
            Odeslat
        </Button>
    );
}

export function CancelReceipt({ id, number, method }: ReceiptActionProps & { method: string }) {
    const notices = useNotices();
    const form = useForm({ refund_method: method === 'cash' ? 'cash' : 'bank' });
    return (
        <Button
            color="warning"
            disabled={form.processing}
            onClick={async () => {
                if (
                    await notices.confirm({
                        title: 'Storno dokladu',
                        message: `Opravdu stornovat doklad ${number}?`,
                        confirmLabel: 'Stornovat',
                    })
                ) {
                    form.post(`/documents/${id}/storno`);
                }
            }}
        >
            Storno
        </Button>
    );
}
