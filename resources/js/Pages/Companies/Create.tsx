import { useForm } from '@inertiajs/react';
import { Button, Checkbox, FormControlLabel, Stack, TextField, Typography } from '@mui/material';
import { useState } from 'react';
import Layout from '../../Layout';
import CompanyAddressFields from '../../components/CompanyAddressFields';
import { HttpError, jsonRequest } from '../../lib/http';

export default function Create({ icoCheck = true }: { icoCheck?: boolean }) {
    const form = useForm({
        name: '',
        ico: '',
        legal_form_code: '',
        dic: '',
        eet_eic: '',
        is_vat_payer: false,
        street: '',
        city: '',
        zip: '',
        iban: '',
        scope_acknowledged: false,
        ares_source: 'manual',
    });
    const [notice, setNotice] = useState('');
    const [loading, setLoading] = useState(false);

    async function loadAres() {
        setLoading(true);
        setNotice('');
        try {
            const response = await jsonRequest('/companies/ares-lookup', {
                method: 'POST',
                body: JSON.stringify({ ico: form.data.ico }),
            });
            const body = await response.json();
            if (body.company) {
                form.setData((current) => ({
                    ...current,
                    ...body.company,
                    dic: body.company.dic ?? '',
                    eet_eic: body.company.eet_eic ?? '',
                    ares_source: 'ares',
                    scope_acknowledged: current.scope_acknowledged,
                }));
                setNotice(body.warnings?.join(' ') || 'Údaje z ARES, zkontrolujte je.');
            } else {
                setNotice(
                    body.outcome === 'unavailable'
                        ? 'ARES není dostupný, vyplňte údaje ručně.'
                        : 'Subjekt se nepodařilo předvyplnit.',
                );
            }
        } catch (error) {
            setNotice(
                error instanceof HttpError && error.response.status === 422
                    ? 'Zkontrolujte zadané IČO.'
                    : 'ARES není dostupný, vyplňte údaje ručně.',
            );
        } finally {
            setLoading(false);
        }
    }

    return (
        <Layout>
            <Typography variant="h5" sx={{ mb: 2 }}>
                Nová firma
            </Typography>
            <Stack
                component="form"
                spacing={2}
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post('/companies');
                }}
            >
                <Stack direction="row" spacing={1}>
                    <TextField
                        label="IČO"
                        value={form.data.ico}
                        onChange={(event) => form.setData('ico', event.target.value)}
                        error={Boolean(form.errors.ico)}
                        helperText={
                            form.errors.ico ??
                            (icoCheck ? undefined : 'Kontrola IČO je vypnutá, lze zadat CZ00000019.')
                        }
                    />
                    <Button type="button" disabled={loading} onClick={loadAres}>
                        Načíst z ARES
                    </Button>
                </Stack>
                {notice && <Typography>{notice}</Typography>}
                <TextField
                    label="Název"
                    value={form.data.name}
                    onChange={(event) => form.setData('name', event.target.value)}
                    error={Boolean(form.errors.name)}
                    helperText={form.errors.name}
                />
                <TextField
                    label="DIČ"
                    value={form.data.dic}
                    onChange={(event) => form.setData('dic', event.target.value)}
                    helperText="U fyzické osoby může obsahovat rodné číslo"
                />
                <CompanyAddressFields data={form.data} onChange={form.setData} />
                <FormControlLabel
                    control={
                        <Checkbox
                            checked={form.data.is_vat_payer}
                            onChange={(event) => form.setData('is_vat_payer', event.target.checked)}
                        />
                    }
                    label="Plátce DPH"
                />
                <FormControlLabel
                    control={
                        <Checkbox
                            checked={form.data.scope_acknowledged}
                            onChange={(event) => form.setData('scope_acknowledged', event.target.checked)}
                        />
                    }
                    label="Firma prodává jen běžná zdanitelná plnění v rozsahu verze 1."
                />
                <Button type="submit" variant="contained" disabled={form.processing}>
                    Založit firmu
                </Button>
            </Stack>
        </Layout>
    );
}
