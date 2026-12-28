import { Alert, TextField } from '@mui/material';
import CheckboxField from '../../../components/ui/CheckboxField';

type Props = { value: string | null; onChange: (value: string | null) => void };

/** `null` means a sale happening now; a string is the earlier time being entered. */
export default function LateEntryFields({ value, onChange }: Props) {
    return (
        <>
            <CheckboxField
                label="Dodatečný zápis prodeje (výpadek)"
                checked={value !== null}
                onChange={(late) => onChange(late ? '' : null)}
            />
            {value !== null && (
                <>
                    <Alert severity="warning">
                        Jen pro prodej, který jste do EET ještě neodeslali jinak. Odešle se hned se zadaným
                        časem.
                    </Alert>
                    <TextField
                        type="datetime-local"
                        label="Skutečný čas prodeje"
                        required
                        value={value}
                        onChange={(event) => onChange(event.target.value)}
                        slotProps={{ inputLabel: { shrink: true } }}
                    />
                </>
            )}
        </>
    );
}
