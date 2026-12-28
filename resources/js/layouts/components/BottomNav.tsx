import { Link } from '@inertiajs/react';
import { BottomNavigation, BottomNavigationAction, Paper } from '@mui/material';
import type { ElementType } from 'react';
import { AddIcon, ListIcon, MoreIcon } from '../../components/ui/icons';

type Props = { url: string; menuOpen: boolean; onMenu: () => void };

export default function BottomNav({ url, menuOpen, onMenu }: Props) {
    const path = url.split('?')[0];
    const current = path === '/documents' ? 'today' : path === '/documents/create' ? 'create' : null;
    const link = (href: string) => ({ component: Link as ElementType, href });

    return (
        <Paper
            component="nav"
            aria-label="Hlavní"
            elevation={8}
            square
            sx={{
                position: 'fixed',
                bottom: 0,
                left: 0,
                right: 0,
                pb: 'env(safe-area-inset-bottom)',
                zIndex: 'appBar',
            }}
        >
            <BottomNavigation showLabels value={current} sx={{ height: 64 }}>
                <BottomNavigationAction
                    value="today"
                    label="Dnes"
                    icon={<ListIcon />}
                    {...link('/documents')}
                />
                <BottomNavigationAction
                    value="create"
                    label="Vystavit"
                    icon={<AddIcon />}
                    {...link('/documents/create')}
                />
                <BottomNavigationAction
                    value="menu"
                    label="Menu"
                    icon={<MoreIcon />}
                    aria-haspopup="dialog"
                    aria-expanded={menuOpen}
                    onClick={onMenu}
                />
            </BottomNavigation>
        </Paper>
    );
}
