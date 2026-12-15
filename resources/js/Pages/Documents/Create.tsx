import { router, useForm } from '@inertiajs/react';
import { Button, FormControlLabel, MenuItem, Stack, Switch, TextField, Typography } from '@mui/material';
import { useEffect, useMemo, useState } from 'react';
import Layout from '../../Layout';

type Line = { name: string; quantity: string; unit: string; unit_price: string; vat_rate: string };
type Preview = { total_amount?: string; total_vat?: string; document_kind?: string; customer_required?: boolean; message?: string };
type Template = {
    id: string;
    name: string;
    payment_method: string;
    is_contact_payment: boolean;
    eet_device_id: string | null;
    customer_name: string;
    customer_address: string;
    customer_email: string;
    lines: Line[];
};

const emptyLine = (): Line => ({ name: '', quantity: '1', unit: 'ks', unit_price: '', vat_rate: '21' });

export default function Create({ company, devices, templates }: {
    company: { is_vat_payer: boolean; eet_enabled: boolean };
    devices: { id: string; name: string }[];
    templates: Template[];
}) {
    const idempotencyKey = useMemo(() => crypto.randomUUID(), []);
    const form = useForm({
        idempotency_key: idempotencyKey,
        payment_method: 'cash',
        is_contact_payment: false,
        eet_device_id: devices[0]?.id ?? '',
        customer_name: '',
        customer_address: '',
        customer_email: '',
        lines: [emptyLine()] as Line[],
    });
    const [preview, setPreview] = useState<Preview>({});
    const [templateId, setTemplateId] = useState('');
    const [templateName, setTemplateName] = useState('');
    const [savingTemplate, setSavingTemplate] = useState(false);

    useEffect(() => {
        const ready = form.data.lines.filter((line) => line.name.trim() !== '' && line.quantity.trim() !== '' && line.unit_price.trim() !== '' && Number.isFinite(Number(line.quantity)) && Number.isFinite(Number(line.unit_price)));
        if (ready.length === 0) {
            setPreview({});
            return;
        }

        const handle = window.setTimeout(async () => {
            const token = decodeURIComponent(document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
            const response = await fetch('/documents/preview', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token },
                body: JSON.stringify({ lines: ready }),
            });
            setPreview(await response.json());
        }, 200);

        return () => window.clearTimeout(handle);
    }, [form.data.lines]);

    return (
        <Layout>
            <Typography variant="h5" sx={{ mb: 2 }}>Nový doklad</Typography>
            <Stack component="form" spacing={2} onSubmit={(event) => { event.preventDefault(); form.post('/documents'); }}>
                <TextField select label="Šablona" value={templateId} onChange={(event) => {
                    const id = event.target.value;
                    setTemplateId(id);
                    const template = templates.find((item) => item.id === id);
                    if (!template) {
                        return;
                    }
                    form.setData({
                        ...form.data,
                        payment_method: template.payment_method,
                        is_contact_payment: template.is_contact_payment,
                        eet_device_id: template.eet_device_id ?? form.data.eet_device_id,
                        customer_name: template.customer_name,
                        customer_address: template.customer_address,
                        customer_email: template.customer_email,
                        lines: template.lines.length > 0 ? template.lines : [emptyLine()],
                    });
                }}>
                    <MenuItem value="">Bez šablony</MenuItem>
                    {templates.map((template) => <MenuItem key={template.id} value={template.id}>{template.name}</MenuItem>)}
                </TextField>
                <TextField select label="Platba" value={form.data.payment_method} onChange={(event) => form.setData('payment_method', event.target.value)}>
                    <MenuItem value="cash">Hotově</MenuItem>
                    <MenuItem value="bank_transfer">Platba QR kódem</MenuItem>
                </TextField>
                {form.data.payment_method === 'bank_transfer' && (
                    <FormControlLabel control={<Switch checked={form.data.is_contact_payment} onChange={(event) => form.setData('is_contact_payment', event.target.checked)} />} label="Kontaktní platba na místě" />
                )}
                {company.eet_enabled && (
                    <TextField select label="Zařízení" value={form.data.eet_device_id} onChange={(event) => form.setData('eet_device_id', event.target.value)}>
                        {devices.map((device) => <MenuItem key={device.id} value={device.id}>{device.name}</MenuItem>)}
                    </TextField>
                )}
                {form.data.lines.map((line, index) => (
                    <Stack key={index} direction="row" spacing={1}>
                        <TextField label="Položka" value={line.name} onChange={(event) => update(index, 'name', event.target.value)} />
                        <TextField label="Mn." inputMode="decimal" value={line.quantity} onChange={(event) => update(index, 'quantity', event.target.value)} sx={{ width: 90 }} />
                        <TextField label="Kč" inputMode="numeric" value={line.unit_price} onChange={(event) => update(index, 'unit_price', event.target.value)} sx={{ width: 110 }} />
                    </Stack>
                ))}
                <Button type="button" onClick={() => form.setData('lines', [...form.data.lines, emptyLine()])}>Přidat položku</Button>
                <Typography>K úhradě {preview.total_amount ?? '0.00'} Kč{preview.document_kind && preview.document_kind !== 'non_vat' ? ` · ${preview.document_kind}` : ''}</Typography>
                {preview.message && <Typography color="error">{preview.message}</Typography>}
                {(preview.customer_required || form.data.customer_name) && (
                    <>
                        <TextField label="Odběratel" value={form.data.customer_name} onChange={(event) => form.setData('customer_name', event.target.value)} />
                        <TextField label="Adresa" value={form.data.customer_address} onChange={(event) => form.setData('customer_address', event.target.value)} />
                    </>
                )}
                <TextField label="E-mail odběratele" type="email" value={form.data.customer_email} onChange={(event) => form.setData('customer_email', event.target.value)} />
                <Stack direction="row" spacing={1}>
                    <TextField label="Název šablony" value={templateName} onChange={(event) => setTemplateName(event.target.value)} />
                    <Button type="button" disabled={savingTemplate || templateName.trim() === ''} onClick={() => {
                        setSavingTemplate(true);
                        router.post('/document-templates', {
                            name: templateName,
                            payment_method: form.data.payment_method,
                            is_contact_payment: form.data.is_contact_payment,
                            eet_device_id: form.data.eet_device_id || null,
                            customer_name: form.data.customer_name,
                            customer_address: form.data.customer_address,
                            customer_email: form.data.customer_email,
                            lines: form.data.lines,
                        }, { preserveScroll: true, onFinish: () => setSavingTemplate(false), onSuccess: () => setTemplateName('') });
                    }}>Uložit šablonu</Button>
                </Stack>
                {templateId && (
                    <Button type="button" color="error" onClick={() => router.delete(`/document-templates/${templateId}`, { preserveScroll: true, onSuccess: () => setTemplateId('') })}>Smazat šablonu</Button>
                )}
                <Button type="submit" variant="contained" disabled={form.processing}>Vystavit</Button>
            </Stack>
        </Layout>
    );

    function update(index: number, key: keyof Line, value: string) {
        const lines = form.data.lines.map((line, lineIndex) => lineIndex === index ? { ...line, [key]: value } : line);
        form.setData('lines', lines);
    }
}
