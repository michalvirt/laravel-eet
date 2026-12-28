import { Chip } from '@mui/material';

export type Tone = 'default' | 'success' | 'warning' | 'error' | 'primary';

export default function StatusChip({ label, tone = 'default' }: { label: string; tone?: Tone }) {
    return <Chip component="span" size="small" color={tone} label={label} />;
}
