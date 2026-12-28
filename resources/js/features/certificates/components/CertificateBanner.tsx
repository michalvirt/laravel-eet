import { usePage } from '@inertiajs/react';
import { Alert } from '@mui/material';
import LinkButton from '../../../components/ui/LinkButton';

type Shared = { certificate_warning?: { days: number | null } | null; role?: string | null };

/** Everyone learns that EET cannot be signed; only an administrator is warned ahead. */
export default function CertificateBanner() {
    const { certificate_warning: warning, role } = usePage<Shared>().props;
    const admin = role === 'admin';
    if (!warning || (warning.days !== null && !admin)) {
        return null;
    }

    return (
        <Alert
            severity={warning.days === null ? 'error' : 'warning'}
            sx={{ mb: 2 }}
            action={
                admin && (
                    <LinkButton color="inherit" href="/settings/certificates">
                        Certifikáty
                    </LinkButton>
                )
            }
        >
            {warning.days === null
                ? 'Firma nemá platný certifikát EET. Tržby nelze odeslat.'
                : `Certifikát EET vyprší za ${warning.days} dní.`}
        </Alert>
    );
}
