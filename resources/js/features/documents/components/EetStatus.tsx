import { Stack, Typography } from '@mui/material';
import StatusChip from '../../../components/ui/StatusChip';
import { eetStatusTone } from '../eetStatus';
import { eetStatusLabel } from '../labels';

type Props = { status: string | null; pok?: string | null; late?: boolean };

export default function EetStatus({ status, pok, late }: Props) {
    return (
        <Stack direction="row" spacing={1} sx={{ alignItems: 'center', flexWrap: 'wrap' }} component="span">
            <StatusChip tone={eetStatusTone(status)} label={`EET: ${eetStatusLabel(status)}`} />
            {late && <StatusChip tone="error" label="po lhůtě" />}
            {pok && (
                <Typography component="span" variant="body2" sx={{ overflowWrap: 'anywhere' }}>
                    {pok}
                </Typography>
            )}
        </Stack>
    );
}
