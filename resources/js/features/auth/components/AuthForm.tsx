import { Button, Stack } from '@mui/material';
import type { FormEvent, ReactNode } from 'react';

type Props = { submit: string; processing: boolean; onSubmit: () => void; children: ReactNode };

/** The shape every account form shares: fields, one submit button. */
export default function AuthForm({ submit, processing, onSubmit, children }: Props) {
    return (
        <Stack
            component="form"
            spacing={2}
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                onSubmit();
            }}
        >
            {children}
            <Button type="submit" variant="contained" size="large" disabled={processing}>
                {submit}
            </Button>
        </Stack>
    );
}
