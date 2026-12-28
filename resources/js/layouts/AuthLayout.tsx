import { router, usePage } from '@inertiajs/react';
import { AppBar, Box, Button, Toolbar, Typography } from '@mui/material';
import type { PropsWithChildren } from 'react';

/** Screens without navigation: sign-in, password and company selection. */
export default function AuthLayout({ children }: PropsWithChildren) {
    const user = usePage<{ auth: { user: { name: string } | null } }>().props.auth.user;

    return (
        <Box sx={{ minHeight: '100dvh', pb: 'env(safe-area-inset-bottom)' }}>
            <AppBar position="sticky" elevation={0} sx={{ pt: 'env(safe-area-inset-top)' }}>
                <Toolbar variant="dense" sx={{ minHeight: 56, justifyContent: 'space-between' }}>
                    <Typography variant="h6" component="p">
                        Pokladna
                    </Typography>
                    {user && (
                        <Button color="inherit" onClick={() => router.post('/logout')}>
                            Odhlásit
                        </Button>
                    )}
                </Toolbar>
            </AppBar>
            <Box component="main">{children}</Box>
        </Box>
    );
}
