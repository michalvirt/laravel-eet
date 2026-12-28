import { router, usePage } from '@inertiajs/react';
import { Button, Menu, MenuItem, Typography } from '@mui/material';
import { useState } from 'react';
import { useNotices } from '../../../Notices';

export type SwitchableCompany = { id: string; name: string; archived?: boolean };

type Props = { current: string; currentId?: string; companies: SwitchableCompany[]; unsavedDraft?: boolean };

/** The active company in the header; a menu when there is more than one. */
export default function CompanySwitcher({ current, currentId, companies, unsavedDraft }: Props) {
    const notices = useNotices();
    const { url } = usePage();
    const [anchor, setAnchor] = useState<HTMLElement | null>(null);
    const available = companies.filter((company) => !company.archived);

    if (!available.some((company) => company.id !== currentId)) {
        return (
            <Typography variant="h6" component="h2" sx={{ px: 2, pt: 1 }}>
                {current}
            </Typography>
        );
    }

    async function switchTo(company: SwitchableCompany) {
        setAnchor(null);
        if (company.id === currentId) {
            return;
        }
        if (unsavedDraft) {
            const accepted = await notices.confirm({
                title: 'Přepnout firmu',
                message: `Rozepsaný doklad se zahodí. Přepnout na ${company.name}?`,
                confirmLabel: 'Přepnout',
            });
            if (!accepted) {
                return;
            }
        }
        router.post(
            `/companies/${company.id}/switch`,
            { then: url.startsWith('/documents/create') ? 'create' : 'list' },
            // Nothing typed for the previous company may survive the switch.
            { preserveState: false },
        );
    }

    return (
        <>
            <Typography variant="h6" component="h2" sx={{ px: 1, pt: 0.5 }}>
                <Button
                    color="inherit"
                    title="Přepnout firmu"
                    aria-haspopup="menu"
                    aria-expanded={anchor !== null}
                    onClick={(event) => setAnchor(event.currentTarget)}
                    sx={{ font: 'inherit', textTransform: 'none', textAlign: 'left' }}
                >
                    {current}
                    <span aria-hidden="true">&nbsp;▾</span>
                </Button>
            </Typography>
            <Menu anchorEl={anchor} open={anchor !== null} onClose={() => setAnchor(null)}>
                {available.map((company) => (
                    <MenuItem
                        key={company.id}
                        selected={company.id === currentId}
                        onClick={() => switchTo(company)}
                    >
                        {company.name}
                    </MenuItem>
                ))}
            </Menu>
        </>
    );
}
