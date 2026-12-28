import type { InertiaFormProps } from '@inertiajs/react';

export type CompanyProfile = {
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

/** The same record as the form holds it: empty strings instead of nulls. */
export type ProfileDraft = {
    [K in keyof CompanyProfile]: Exclude<CompanyProfile[K], null>;
} & { password: string };

export type ProfileForm = InertiaFormProps<ProfileDraft>;
