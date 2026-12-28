import { TextField } from '@mui/material';
import FormField from '../../../components/ui/FormField';
import type { ProfileForm } from '../profile';

export default function IdentityFields({ form }: { form: ProfileForm }) {
    return (
        <>
            <FormField form={form} name="name" label="Název" />
            <TextField label="IČO" value={form.data.ico} disabled />
            <FormField
                form={form}
                name="legal_form_code"
                label="Právní forma"
                helperText="100–108 je fyzická osoba"
            />
            <FormField form={form} name="dic" label="DIČ" />
            <FormField form={form} name="eet_eic" label="EIČ" />
        </>
    );
}
