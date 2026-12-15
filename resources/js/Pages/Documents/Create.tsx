import { useForm } from '@inertiajs/react';
import { Alert, Button, Stack, Typography } from '@mui/material';
import { useState } from 'react';
import Layout from '../../Layout';
import CustomerFields from '../../features/documents/CustomerFields';
import LineEditor from '../../features/documents/LineEditor';
import PaymentFields from '../../features/documents/PaymentFields';
import { TemplateActions, TemplateSelect } from '../../features/documents/Templates';
import { emptyLine, type Device, type ReceiptDraft, type Template } from '../../features/documents/fields';
import { useDocumentPreview } from '../../features/documents/useDocumentPreview';

type Props = {
    company: { is_vat_payer: boolean; eet_enabled: boolean };
    devices: Device[];
    templates: Template[];
};
const kindLabels = { simplified: 'zjednodušený daňový doklad', standard: 'daňový doklad', non_vat: '' };

export default function Create({ company, devices, templates }: Props) {
    const [idempotencyKey] = useState(() => crypto.randomUUID());
    const form = useForm<ReceiptDraft>({
        idempotency_key: idempotencyKey,
        payment_method: 'cash',
        is_contact_payment: false,
        eet_device_id: devices[0]?.id ?? '',
        customer_name: '',
        customer_address: '',
        customer_email: '',
        lines: [emptyLine()],
    });
    const preview = useDocumentPreview(form.data.lines);
    const kind =
        preview.status === 'ready' && preview.value.document_kind && kindLabels[preview.value.document_kind];
    const [templateId, setTemplateId] = useState('');
    function selectTemplate(id: string) {
        setTemplateId(id);
        const template = templates.find((item) => item.id === id);
        if (!template) return;
        form.setData({
            ...form.data,
            payment_method: template.payment_method,
            is_contact_payment: template.is_contact_payment,
            eet_device_id: template.eet_device_id ?? form.data.eet_device_id,
            customer_name: template.customer_name,
            customer_address: template.customer_address,
            customer_email: template.customer_email,
            lines: template.lines.length ? template.lines : [emptyLine()],
        });
    }

    return (
        <Layout>
            <Typography variant="h5" sx={{ mb: 2 }}>
                Nový doklad
            </Typography>
            <Stack
                component="form"
                spacing={2}
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post('/documents');
                }}
            >
                <TemplateSelect templates={templates} templateId={templateId} onSelect={selectTemplate} />
                <PaymentFields
                    data={form.data}
                    devices={devices}
                    eetEnabled={company.eet_enabled}
                    onChange={form.setData}
                />
                <LineEditor lines={form.data.lines} onChange={(lines) => form.setData('lines', lines)} />
                {preview.status === 'loading' ? (
                    <Typography role="status">Počítám částku…</Typography>
                ) : preview.status === 'error' ? (
                    <Alert severity="error">{preview.message}</Alert>
                ) : (
                    <Typography>
                        K úhradě {preview.status === 'ready' ? preview.value.total_amount : '0.00'} Kč
                        {kind ? ` · ${kind}` : ''}
                    </Typography>
                )}
                <CustomerFields
                    data={form.data}
                    required={preview.status === 'ready' && preview.value.customer_required}
                    onChange={form.setData}
                />
                <TemplateActions data={form.data} templateId={templateId} onSelect={setTemplateId} />
                <Button type="submit" variant="contained" disabled={form.processing}>
                    Vystavit
                </Button>
            </Stack>
        </Layout>
    );
}
