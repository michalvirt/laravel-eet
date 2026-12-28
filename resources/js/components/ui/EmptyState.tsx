import { Typography } from '@mui/material';

export default function EmptyState({ text }: { text: string }) {
    return (
        <Typography color="text.secondary" sx={{ py: 3, textAlign: 'center' }}>
            {text}
        </Typography>
    );
}
