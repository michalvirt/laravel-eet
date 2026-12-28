import FormField from '../../../components/ui/FormField';

type Address = { street: string; city: string; zip: string; iban: string };
type Props = {
    form: {
        data: Address;
        errors: Partial<Record<string, string>>;
        setData: (name: any, value: any) => void;
    };
};

export default function CompanyAddressFields({ form }: Props) {
    return (
        <>
            <FormField form={form} name="street" label="Ulice" autoComplete="street-address" />
            <FormField form={form} name="city" label="Město" autoComplete="address-level2" />
            <FormField
                form={form}
                name="zip"
                label="PSČ"
                autoComplete="postal-code"
                slotProps={{ htmlInput: { inputMode: 'numeric' } }}
            />
            <FormField
                form={form}
                name="iban"
                label="IBAN"
                slotProps={{ htmlInput: { autoCapitalize: 'characters' } }}
            />
        </>
    );
}
