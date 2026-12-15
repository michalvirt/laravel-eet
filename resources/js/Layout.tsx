import { usePage } from '@inertiajs/react';
import { AppBar, Box, Button, Container, Stack, Toolbar, Typography } from '@mui/material';
import type { PropsWithChildren } from 'react';

type Shared = {
    auth: { user: { name: string } | null };
    company: { name: string; eet_enabled: boolean; certificate_expires_at: string | null } | null;
    role: string | null;
};

export default function Layout({ children }: PropsWithChildren) {
    const { auth, company, role } = usePage<Shared>().props;

    return (
        <Box sx={{ pb: 'calc(72px + env(safe-area-inset-bottom))' }}>
            <AppBar position="sticky" elevation={0}>
                <Toolbar>
                    {auth.user ? (
                        <Button
                            color="inherit"
                            component="a"
                            href="/companies"
                            sx={{ flexGrow: 1, justifyContent: 'flex-start', textTransform: 'none' }}
                        >
                            <Typography variant="h6">{company?.name ?? 'Firmy'}</Typography>
                        </Button>
                    ) : (
                        <Typography sx={{ flexGrow: 1 }} variant="h6">
                            Pokladna
                        </Typography>
                    )}
                    {auth.user && <Typography variant="body2">{auth.user.name}</Typography>}
                </Toolbar>
            </AppBar>
            <Container sx={{ py: 2 }} maxWidth="sm">
                {children}
                {role === 'owner' && company && (
                    <Stack direction="row" spacing={1} sx={{ mt: 3 }}>
                        <Button component="a" href="/companies" size="small">
                            Firmy
                        </Button>
                        <Button component="a" href="/settings/company" size="small">
                            Firma
                        </Button>
                        <Button component="a" href="/settings/series" size="small">
                            Řady
                        </Button>
                        <Button component="a" href="/settings/certificates" size="small">
                            Certifikáty
                        </Button>
                    </Stack>
                )}
            </Container>
            {auth.user && (
                <Box
                    sx={{
                        position: 'fixed',
                        bottom: 0,
                        left: 0,
                        right: 0,
                        display: 'flex',
                        gap: 1,
                        p: 1,
                        pb: 'calc(8px + env(safe-area-inset-bottom))',
                        bgcolor: 'background.paper',
                        borderTop: '1px solid #ddd',
                    }}
                >
                    <Button component="a" href="/documents" fullWidth>
                        Dnes
                    </Button>
                    <Button component="a" href="/documents/create" variant="contained" fullWidth>
                        Vystavit
                    </Button>
                    {role === 'owner' && (
                        <Button component="a" href="/exports" fullWidth>
                            Export
                        </Button>
                    )}
                </Box>
            )}
        </Box>
    );
}
