import { Checkbox, FormControlLabel } from '@mui/material';

type Props = { label: string; checked: boolean; onChange: (checked: boolean) => void };

export default function CheckboxField({ label, checked, onChange }: Props) {
    return (
        <FormControlLabel
            control={<Checkbox checked={checked} onChange={(event) => onChange(event.target.checked)} />}
            label={label}
        />
    );
}
