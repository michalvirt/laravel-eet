import { useForm } from '@inertiajs/react';
import { Alert, Button, Stack } from '@mui/material';
import CheckboxField from '../../../components/ui/CheckboxField';
import FormField from '../../../components/ui/FormField';
import { useAresLookup } from '../useAresLookup';
import CompanyAddressFields from './CompanyAddressFields';

export default function CreateCompanyForm({ icoCheck }: { icoCheck: boolean }) {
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
    const ares = useAresLookup((company) =>
        form.setData((current) => ({
            ...current,
            ...company,
            dic: company.dic ?? '',
            eet_eic: company.eet_eic ?? '',
            ares_source: 'ares',
            scope_acknowledged: current.scope_acknowledged,
        })),
    );

    return (
        <Stack
            component="form"
            spacing={2}
            onSubmit={(event) => {
                event.preventDefault();
                form.post('/companies');
            }}
        >
            <Stack direction={{ xs: 'column', sm: 'row' }} spacing={1}>
                <FormField
                    form={form}
                    name="ico"
                    label="IČO"
                    slotProps={{ htmlInput: { inputMode: icoCheck ? 'numeric' : 'text' } }}
                    helperText={icoCheck ? undefined : 'Kontrola IČO je vypnutá, lze zadat CZ00000019.'}
                />
                <Button
                    type="button"
                    variant="outlined"
                    disabled={ares.loading}
                    onClick={() => ares.lookup(form.data.ico)}
                    sx={{ flexShrink: 0 }}
                >
                    {ares.loading ? 'Načítám…' : 'Načíst z ARES'}
                </Button>
            </Stack>
            {ares.notice && <Alert severity="info">{ares.notice}</Alert>}
            <FormField form={form} name="name" label="Název" />
            <FormField
                form={form}
                name="dic"
                label="DIČ"
                helperText="U fyzické osoby může obsahovat rodné číslo"
            />
            <CompanyAddressFields form={form} />
            <CheckboxField
                label="Plátce DPH"
                checked={form.data.is_vat_payer}
                onChange={(checked) => form.setData('is_vat_payer', checked)}
            />
            <CheckboxField
                label="Firma prodává jen běžná zdanitelná plnění v rozsahu verze 1."
                checked={form.data.scope_acknowledged}
                onChange={(checked) => form.setData('scope_acknowledged', checked)}
            />
            <Button type="submit" variant="contained" disabled={form.processing}>
                Založit firmu
            </Button>
        </Stack>
    );
}
