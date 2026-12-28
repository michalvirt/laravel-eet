import { Container } from '@mui/material';
import type { PropsWithChildren } from 'react';

/** Content width of one screen: narrow for forms, wide for tables. */
export default function Page({ wide = false, children }: PropsWithChildren<{ wide?: boolean }>) {
    return (
        <Container maxWidth={wide ? 'lg' : 'sm'} sx={{ py: 2 }}>
            {children}
        </Container>
    );
}
