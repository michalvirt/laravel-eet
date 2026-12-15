import { useForm } from '@inertiajs/react';
import { Button, Checkbox, FormControlLabel, Stack, TextField, Typography } from '@mui/material';
import { useState } from 'react';
import Layout from '../../Layout';

export default function Create({ icoCheck = true }: { icoCheck?: boolean }) {
    const form = useForm({
        name: '', ico: '', legal_form_code: '', dic: '', eet_eic: '', is_vat_payer: false,
        street: '', city: '', zip: '', iban: '', scope_acknowledged: false, ares_source: 'manual',
    });
    const [notice, setNotice] = useState('');

    async function loadAres() {
        const token = decodeURIComponent(document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
        const response = await fetch('/companies/ares-lookup', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token },
            body: JSON.stringify({ ico: form.data.ico }),
        });
        const body = await response.json();
        const warnings = Array.isArray(body.warnings) ? body.warnings.join(' ') : '';
        if (body.company) {
            form.setData({
                ...form.data,
                ...body.company,
                dic: body.company.dic ?? '',
                eet_eic: body.company.eet_eic ?? '',
                ares_source: 'ares',
                scope_acknowledged: form.data.scope_acknowledged,
            });
            setNotice(warnings || 'Údaje z ARES, zkontrolujte je.');
        } else {
            setNotice(body.outcome === 'unavailable' ? 'ARES není dostupný, vyplňte údaje ručně.' : 'Subjekt se nepodařilo předvyplnit.');
        }
    }

    return (
        <Layout>
            <Typography variant="h5" sx={{ mb: 2 }}>Nová firma</Typography>
            <Stack component="form" spacing={2} onSubmit={(event) => { event.preventDefault(); form.post('/companies'); }}>
                <Stack direction="row" spacing={1}>
                    <TextField label="IČO" value={form.data.ico} onChange={(event) => form.setData('ico', event.target.value)} error={Boolean(form.errors.ico)} helperText={form.errors.ico ?? (icoCheck ? undefined : 'Kontrola IČO je vypnutá, lze zadat CZ00000019.')} />
                    <Button type="button" onClick={loadAres}>Načíst z ARES</Button>
                </Stack>
                {notice && <Typography>{notice}</Typography>}
                <TextField label="Název" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={Boolean(form.errors.name)} helperText={form.errors.name} />
                <TextField label="DIČ" value={form.data.dic} onChange={(event) => form.setData('dic', event.target.value)} helperText="U fyzické osoby může obsahovat rodné číslo" />
                <TextField label="Ulice" value={form.data.street} onChange={(event) => form.setData('street', event.target.value)} />
                <TextField label="Město" value={form.data.city} onChange={(event) => form.setData('city', event.target.value)} />
                <TextField label="PSČ" value={form.data.zip} onChange={(event) => form.setData('zip', event.target.value)} />
                <TextField label="IBAN" value={form.data.iban} onChange={(event) => form.setData('iban', event.target.value)} />
                <FormControlLabel control={<Checkbox checked={form.data.is_vat_payer} onChange={(event) => form.setData('is_vat_payer', event.target.checked)} />} label="Plátce DPH" />
                <FormControlLabel control={<Checkbox checked={form.data.scope_acknowledged} onChange={(event) => form.setData('scope_acknowledged', event.target.checked)} />} label="Firma prodává jen běžná zdanitelná plnění v rozsahu verze 1." />
                <Button type="submit" variant="contained" disabled={form.processing}>Založit firmu</Button>
            </Stack>
        </Layout>
    );
}
