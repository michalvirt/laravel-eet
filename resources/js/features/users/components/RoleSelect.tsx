import { MenuItem, TextField } from '@mui/material';
import { roleLabels } from '../roles';

type Props = { label: string; value: string; onChange: (role: string) => void; size?: 'small' | 'medium' };

export default function RoleSelect({ label, value, onChange, size }: Props) {
    return (
        <TextField
            select
            label={label}
            value={value}
            size={size}
            onChange={(event) => onChange(event.target.value)}
            sx={{ minWidth: size === 'small' ? 150 : 180 }}
        >
            {Object.entries(roleLabels).map(([role, name]) => (
                <MenuItem key={role} value={role}>
                    {name}
                </MenuItem>
            ))}
        </TextField>
    );
}
