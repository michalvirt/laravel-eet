import { useForm } from '@inertiajs/react';
import { Button, Stack, Typography } from '@mui/material';
import FormField from '../../../components/ui/FormField';

/** Queues the receipt by e-mail. A document keeps the first address it was given. */
export default function EmailReceipt({ id, email }: { id: string; email: string | null }) {
    const form = useForm({ customer_email: email ?? '' });

    return (
        <Stack
            component="form"
            noValidate
            spacing={1}
            onSubmit={(event) => {
                event.preventDefault();
                form.post(`/documents/${id}/email`, { preserveScroll: true });
            }}
        >
            {email ? (
                <Typography sx={{ overflowWrap: 'anywhere' }}>E-mail odběratele: {email}</Typography>
            ) : (
                <FormField
                    form={form}
                    name="customer_email"
                    label="E-mail pro zaslání dokladu"
                    type="email"
                    autoComplete="off"
                />
            )}
            <Button type="submit" variant="outlined" disabled={form.processing || !form.data.customer_email}>
                Poslat e-mailem
            </Button>
        </Stack>
    );
}
