import { Stack, Typography } from '@mui/material';
import type { ReactNode } from 'react';

export default function PageHeader({ title, actions }: { title: string; actions?: ReactNode }) {
    return (
        <Stack
            direction="row"
            spacing={1}
            sx={{ mb: 2, flexWrap: 'wrap', alignItems: 'center', justifyContent: 'space-between' }}
        >
            <Typography variant="h5" component="h1">
                {title}
            </Typography>
            {actions}
        </Stack>
    );
}
