import { Link, router } from '@inertiajs/react';
import { Box, Divider, Drawer, List, ListItemButton, ListItemText, Typography } from '@mui/material';
import type { ElementType } from 'react';
import type { NavigationLink } from './navigation';

type Props = { open: boolean; onClose: () => void; userName: string; links: NavigationLink[] };

export default function NavDrawer({ open, onClose, userName, links }: Props) {
    return (
        <Drawer
            anchor="bottom"
            open={open}
            onClose={onClose}
            slotProps={{ paper: { sx: { maxHeight: '85dvh', mx: 'auto', maxWidth: 600 } } }}
        >
            <Box component="nav" aria-label="Účet" sx={{ pb: 'env(safe-area-inset-bottom)' }}>
                <Typography variant="body2" color="text.secondary" sx={{ px: 2, pt: 2, pb: 1 }}>
                    Přihlášený uživatel: {userName}
                </Typography>
                <Divider />
                <List>
                    {links.map((link) => (
                        <ListItemButton
                            key={link.href}
                            {...{ component: Link as ElementType, href: link.href }}
                            onClick={onClose}
                            sx={{ minHeight: 48 }}
                        >
                            <ListItemText primary={link.label} />
                        </ListItemButton>
                    ))}
                    <ListItemButton
                        onClick={() => {
                            onClose();
                            router.post('/logout');
                        }}
                        sx={{ minHeight: 48 }}
                    >
                        <ListItemText primary="Odhlásit" />
                    </ListItemButton>
                </List>
            </Box>
        </Drawer>
    );
}
