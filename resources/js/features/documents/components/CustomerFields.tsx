import { TextField } from '@mui/material';
import type { Customer } from '../fields';

type Props = { data: Customer; required: boolean; onChange: (field: keyof Customer, value: string) => void };
export default function CustomerFields({ data, required, onChange }: Props) {
    return (
        <>
            {(required || data.customer_name) && (
                <>
                    <TextField
                        label="Odběratel"
                        value={data.customer_name}
                        onChange={(event) => onChange('customer_name', event.target.value)}
                    />
                    <TextField
                        label="Adresa"
                        value={data.customer_address}
                        onChange={(event) => onChange('customer_address', event.target.value)}
                    />
                </>
            )}
            <TextField
                label="E-mail odběratele"
                type="email"
                value={data.customer_email}
                onChange={(event) => onChange('customer_email', event.target.value)}
            />
        </>
    );
}
