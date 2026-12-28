import { useForm } from '@inertiajs/react';
import { Alert, Button, Stack } from '@mui/material';
import type { CompanyProfile, ProfileDraft } from '../profile';
import CompanyAddressFields from './CompanyAddressFields';
import IdentityFields from './IdentityFields';
import ReceiptPrintFields from './ReceiptPrintFields';
import TaxFields from './TaxFields';

export default function CompanyProfileForm({ profile }: { profile: CompanyProfile }) {
    const form = useForm<ProfileDraft>({
        ...profile,
        legal_form_code: profile.legal_form_code ?? '',
        dic: profile.dic ?? '',
        iban: profile.iban ?? '',
        receipt_footer: profile.receipt_footer ?? '',
        eet_eic: profile.eet_eic ?? '',
        eet_exempt_reason: profile.eet_exempt_reason ?? '',
        password: '',
    });

    return (
        <Stack
            component="form"
            spacing={2}
            onSubmit={(event) => {
                event.preventDefault();
                form.put('/settings/company');
            }}
        >
            {profile.is_natural_person && (
                <Alert severity="info">
                    Provozovatel je fyzická osoba. EIČ je tvaru CZ a rodné číslo, ne IČO.
                </Alert>
            )}
            <IdentityFields form={form} />
            <CompanyAddressFields form={form} />
            <ReceiptPrintFields form={form} />
            <TaxFields form={form} />
            <Button type="submit" variant="contained" disabled={form.processing}>
                Uložit
            </Button>
        </Stack>
    );
}
