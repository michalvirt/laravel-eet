import { MenuItem } from '@mui/material';
import FormField from '../../../components/ui/FormField';
import type { ProfileForm } from '../profile';

export default function ReceiptPrintFields({ form }: { form: ProfileForm }) {
    return (
        <>
            <FormField form={form} name="print_width" label="Šířka účtenky" select>
                <MenuItem value="58mm">58 mm</MenuItem>
                <MenuItem value="80mm">80 mm</MenuItem>
            </FormField>
            <FormField form={form} name="receipt_footer" label="Patička" />
        </>
    );
}
