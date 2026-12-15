import { useForm } from '@inertiajs/react';
import { Button, Checkbox, FormControlLabel, MenuItem, Stack, TextField, Typography } from '@mui/material';
import Layout from '../../Layout';
import CompanyAddressFields from '../../components/CompanyAddressFields';

type CompanyForm = {
    name: string;
    ico: string;
    legal_form_code: string | null;
    is_natural_person: boolean;
    dic: string | null;
    is_vat_payer: boolean;
    street: string;
    city: string;
    zip: string;
    iban: string | null;
    print_width: string;
    receipt_footer: string | null;
    eet_enabled: boolean;
    eet_eic: string | null;
    eet_exempt_reason: string | null;
};

export default function Company({ company }: { company: CompanyForm }) {
    const form = useForm({
        ...company,
        legal_form_code: company.legal_form_code ?? '',
        dic: company.dic ?? '',
        iban: company.iban ?? '',
        receipt_footer: company.receipt_footer ?? '',
        eet_eic: company.eet_eic ?? '',
        eet_exempt_reason: company.eet_exempt_reason ?? '',
        password: '',
    });

    return (
        <Layout>
            <Typography variant="h5" sx={{ mb: 2 }}>
                Nastavení firmy
            </Typography>
            {company.is_natural_person && (
                <Typography sx={{ mb: 2 }}>
                    Provozovatel je fyzická osoba. EIČ je tvaru CZ a rodné číslo, ne IČO.
                </Typography>
            )}
            <Stack
                component="form"
                spacing={2}
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put('/settings/company');
                }}
            >
                <TextField
                    label="Název"
                    value={form.data.name}
                    onChange={(event) => form.setData('name', event.target.value)}
                />
                <TextField label="IČO" value={company.ico} disabled />
                <TextField
                    label="Právní forma"
                    value={form.data.legal_form_code}
                    onChange={(event) => form.setData('legal_form_code', event.target.value)}
                    helperText="100–108 je fyzická osoba"
                />
                <TextField
                    label="DIČ"
                    value={form.data.dic}
                    onChange={(event) => form.setData('dic', event.target.value)}
                />
                <TextField
                    label="EIČ"
                    value={form.data.eet_eic}
                    onChange={(event) => form.setData('eet_eic', event.target.value)}
                    error={Boolean(form.errors.eet_eic)}
                    helperText={form.errors.eet_eic}
                />
                <CompanyAddressFields data={form.data} onChange={form.setData} />
                <TextField
                    select
                    label="Šířka účtenky"
                    value={form.data.print_width}
                    onChange={(event) => form.setData('print_width', event.target.value)}
                >
                    <MenuItem value="58mm">58 mm</MenuItem>
                    <MenuItem value="80mm">80 mm</MenuItem>
                </TextField>
                <TextField
                    label="Patička"
                    value={form.data.receipt_footer}
                    onChange={(event) => form.setData('receipt_footer', event.target.value)}
                />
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
                            checked={form.data.eet_enabled}
                            onChange={(event) => form.setData('eet_enabled', event.target.checked)}
                        />
                    }
                    label="Evidence tržeb zapnutá"
                />
                <TextField
                    label="Heslo pro změnu IBAN nebo EIČ"
                    type="password"
                    value={form.data.password}
                    onChange={(event) => form.setData('password', event.target.value)}
                    error={Boolean(form.errors.password)}
                    helperText={form.errors.password}
                />
                <Button type="submit" variant="contained" disabled={form.processing}>
                    Uložit
                </Button>
            </Stack>
        </Layout>
    );
}
