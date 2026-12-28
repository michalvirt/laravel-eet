import { router } from '@inertiajs/react';
import { Button, MenuItem, Stack, TextField } from '@mui/material';
import { useState } from 'react';
import type { ReceiptDraft, Template } from '../fields';

type Selection = { templateId: string; onSelect: (id: string) => void };
export function TemplateSelect({ templates, templateId, onSelect }: Selection & { templates: Template[] }) {
    return (
        <TextField
            select
            label="Šablona"
            value={templateId}
            onChange={(event) => onSelect(event.target.value)}
        >
            <MenuItem value="">Bez šablony</MenuItem>
            {templates.map((template) => (
                <MenuItem key={template.id} value={template.id}>
                    {template.name}
                </MenuItem>
            ))}
        </TextField>
    );
}

export function TemplateActions({
    data,
    templateId,
    templates,
    onSelect,
}: Selection & { data: ReceiptDraft; templates: Template[] }) {
    const [name, setName] = useState('');
    const [saving, setSaving] = useState(false);
    const selected = templates.find((template) => template.id === templateId);

    function fields(templateName: string) {
        return {
            name: templateName,
            payment_method: data.payment_method,
            is_contact_payment: data.is_contact_payment,
            eet_device_id: data.eet_device_id || null,
            customer_name: data.customer_name,
            customer_address: data.customer_address,
            customer_email: data.customer_email,
            lines: data.lines,
        };
    }

    const options = {
        preserveScroll: true,
        onFinish: () => setSaving(false),
        onSuccess: () => setName(''),
    };

    function save() {
        setSaving(true);
        router.post('/document-templates', fields(name), options);
    }

    function update(template: Template) {
        setSaving(true);
        // An empty name field keeps the template's name.
        router.put(`/document-templates/${template.id}`, fields(name.trim() || template.name), options);
    }
    return (
        <>
            <Stack direction="row" spacing={1}>
                <TextField
                    label="Název šablony"
                    value={name}
                    onChange={(event) => setName(event.target.value)}
                />
                <Button type="button" disabled={saving || !name.trim()} onClick={save}>
                    Uložit šablonu
                </Button>
            </Stack>
            {selected && (
                <Button type="button" variant="outlined" disabled={saving} onClick={() => update(selected)}>
                    Uložit změny šablony
                </Button>
            )}
            {templateId && (
                <Button
                    type="button"
                    color="error"
                    onClick={() =>
                        router.delete(`/document-templates/${templateId}`, {
                            preserveScroll: true,
                            onSuccess: () => onSelect(''),
                        })
                    }
                >
                    Smazat šablonu
                </Button>
            )}
        </>
    );
}
