import { usePage } from '@inertiajs/react';
import { AppBar, Box, Container, Toolbar, Typography } from '@mui/material';
import { useState, type PropsWithChildren } from 'react';
import CompanySwitcher, { type SwitchableCompany } from '../features/companies/components/CompanySwitcher';
import CertificateBanner from '../features/certificates/components/CertificateBanner';
import SendingOffBanner from '../features/eet/components/SendingOffBanner';
import BottomNav from './components/BottomNav';
import NavDrawer from './components/NavDrawer';
import { menuLinks } from './components/navigation';
import { DraftContext } from './DraftContext';

type Shared = {
    auth: { user: { name: string } | null };
    features?: { two_factor: boolean };
    company: { id?: string; name: string } | null;
    companies?: SwitchableCompany[];
    role: string | null;
};

/** Signed-in screens: company in the header, navigation within thumb reach. */
export default function AppLayout({ children }: PropsWithChildren) {
    const { url, props } = usePage<Shared>();
    const { auth, company, companies, role, features } = props;
    const [menuOpen, setMenuOpen] = useState(false);
    const [unsavedDraft, setUnsavedDraft] = useState(false);

    return (
        <Box sx={{ minHeight: '100dvh', pb: 'calc(64px + env(safe-area-inset-bottom))' }}>
            <AppBar
                position="sticky"
                elevation={0}
                sx={{
                    pt: 'env(safe-area-inset-top)',
                    pl: 'env(safe-area-inset-left)',
                    pr: 'env(safe-area-inset-right)',
                }}
            >
                <Toolbar variant="dense" sx={{ minHeight: 56, px: 0.5 }}>
                    {company ? (
                        <CompanySwitcher
                            current={company.name}
                            currentId={company.id}
                            companies={companies ?? []}
                            unsavedDraft={unsavedDraft}
                        />
                    ) : (
                        <Typography variant="h6" component="p" sx={{ px: 1.5 }}>
                            Pokladna
                        </Typography>
                    )}
                </Toolbar>
            </AppBar>
            <Box component="main">
                <DraftContext.Provider value={setUnsavedDraft}>
                    <Container maxWidth="sm" sx={{ '&:has(*)': { pt: 2 } }}>
                        <SendingOffBanner />
                        <CertificateBanner />
                    </Container>
                    {children}
                </DraftContext.Provider>
            </Box>
            {auth.user && (
                <>
                    <BottomNav url={url} menuOpen={menuOpen} onMenu={() => setMenuOpen(true)} />
                    <NavDrawer
                        open={menuOpen}
                        onClose={() => setMenuOpen(false)}
                        userName={auth.user.name}
                        links={menuLinks(role, features?.two_factor ?? false)}
                    />
                </>
            )}
        </Box>
    );
}
