import CheckboxField from '../../../components/ui/CheckboxField';
import FormField from '../../../components/ui/FormField';
import type { ProfileForm } from '../profile';

export default function TaxFields({ form }: { form: ProfileForm }) {
    return (
        <>
            <CheckboxField
                label="Plátce DPH"
                checked={form.data.is_vat_payer}
                onChange={(checked) => form.setData('is_vat_payer', checked)}
            />
            <CheckboxField
                label="Evidence tržeb zapnutá"
                checked={form.data.eet_enabled}
                onChange={(checked) => form.setData('eet_enabled', checked)}
            />
            <FormField
                form={form}
                name="password"
                label="Heslo pro změnu IBAN nebo EIČ"
                type="password"
                autoComplete="current-password"
            />
        </>
    );
}
