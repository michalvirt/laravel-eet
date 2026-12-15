import { TextField } from '@mui/material';

const labels = { street: 'Ulice', city: 'Město', zip: 'PSČ', iban: 'IBAN' } as const;
type Field = keyof typeof labels;
type Props = { data: Record<Field, string>; onChange: (field: Field, value: string) => void };
export default function CompanyAddressFields({ data, onChange }: Props) {
    return (
        <>
            {(Object.keys(labels) as Field[]).map((field) => (
                <TextField
                    key={field}
                    label={labels[field]}
                    value={data[field]}
                    onChange={(event) => onChange(field, event.target.value)}
                />
            ))}
        </>
    );
}
