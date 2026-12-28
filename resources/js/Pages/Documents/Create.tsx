import { useForm } from '@inertiajs/react';
import { Alert, Button, Stack, Typography } from '@mui/material';
import { useState } from 'react';
import { formatMoney } from '../../components/ui/Money';
import Page from '../../components/ui/Page';
import PageHeader from '../../components/ui/PageHeader';
import { useUnsavedDraft } from '../../layouts/DraftContext';
import { useNotices } from '../../Notices';
import CustomerFields from '../../features/documents/components/CustomerFields';
import LateEntryFields from '../../features/documents/components/LateEntryFields';
import LineEditor from '../../features/documents/components/LineEditor';
import PaymentFields from '../../features/documents/components/PaymentFields';
import { TemplateActions, TemplateSelect } from '../../features/documents/components/Templates';
import { emptyLine, type Device, type ReceiptDraft, type Template } from '../../features/documents/fields';
import { useDocumentPreview } from '../../features/documents/useDocumentPreview';

type Props = {
    issuer: { id: string; is_vat_payer: boolean; eet_enabled: boolean };
    devices: Device[];
    templates: Template[];
    can_enter_late?: boolean;
};
const kindLabels = { simplified: 'zjednodušený daňový doklad', standard: 'daňový doklad', non_vat: '' };

export default function Create(props: Props) {
    // A new company means a new, empty form with its own idempotency key.
    return <ReceiptForm key={props.issuer.id} {...props} />;
}

function ReceiptForm({ issuer, devices, templates, can_enter_late: canEnterLate }: Props) {
    const notices = useNotices();
    const [idempotencyKey] = useState(() => crypto.randomUUID());
    const form = useForm<ReceiptDraft>({
        idempotency_key: idempotencyKey,
        company_id: issuer.id,
        sold_at: null,
        payment_method: 'cash',
        is_contact_payment: false,
        eet_device_id: devices[0]?.id ?? '',
        customer_name: '',
        customer_address: '',
        customer_email: '',
        lines: [emptyLine()],
    });
    useUnsavedDraft(form.isDirty);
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

    async function issue() {
        const soldAt = form.data.sold_at;
        if (soldAt !== null) {
            const accepted = await notices.confirm({
                title: 'Dodatečný zápis',
                message: `Zapsat prodej uskutečněný ${soldAt ? new Date(soldAt).toLocaleString('cs-CZ') : '(chybí čas)'}? Tento čas se odešle do EET.`,
                confirmLabel: 'Zapsat',
            });
            if (!accepted) {
                return;
            }
        }
        form.post('/documents');
    }

    return (
        <Page>
            <PageHeader title="Nový doklad" />
            <Stack
                component="form"
                spacing={2}
                onSubmit={(event) => {
                    event.preventDefault();
                    void issue();
                }}
            >
                <TemplateSelect templates={templates} templateId={templateId} onSelect={selectTemplate} />
                <PaymentFields
                    data={form.data}
                    devices={devices}
                    eetEnabled={issuer.eet_enabled}
                    onChange={form.setData}
                />
                <LineEditor lines={form.data.lines} onChange={(lines) => form.setData('lines', lines)} />
                {preview.status === 'loading' ? (
                    <Typography role="status">Počítám částku…</Typography>
                ) : preview.status === 'error' ? (
                    <Alert severity="error">{preview.message}</Alert>
                ) : (
                    <Typography variant="h6" component="p">
                        K úhradě {formatMoney(preview.status === 'ready' ? preview.value.total_amount : 0)}
                        {kind ? ` · ${kind}` : ''}
                    </Typography>
                )}
                <CustomerFields
                    data={form.data}
                    required={preview.status === 'ready' && preview.value.customer_required}
                    onChange={form.setData}
                />
                {canEnterLate && (
                    <LateEntryFields
                        value={form.data.sold_at}
                        onChange={(soldAt) => form.setData('sold_at', soldAt)}
                    />
                )}
                <Button type="submit" variant="contained" disabled={form.processing}>
                    Vystavit
                </Button>
                <TemplateActions
                    data={form.data}
                    templateId={templateId}
                    templates={templates}
                    onSelect={setTemplateId}
                />
            </Stack>
        </Page>
    );
}
