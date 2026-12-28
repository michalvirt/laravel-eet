import { router } from '@inertiajs/react';
import { Stack } from '@mui/material';
import ConfirmButton from '../../../components/ui/ConfirmButton';
import { DataTableRow } from '../../../components/ui/DataTable';
import StatusChip from '../../../components/ui/StatusChip';

export type CertificateSummary = {
    id: string;
    label: string;
    serial: string;
    expires_at: string | null;
    status: 'active' | 'expired' | 'revoked';
    deletable: boolean;
    fingerprint: string;
};

const statuses = {
    active: { label: 'aktivní', tone: 'success' },
    expired: { label: 'prošlý', tone: 'warning' },
    revoked: { label: 'zneplatněný', tone: 'error' },
} as const;

export default function CertificateRow({ certificate }: { certificate: CertificateSummary }) {
    const status = statuses[certificate.status];
    const path = `/settings/certificates/${certificate.id}`;
    const canRevoke = certificate.status !== 'revoked';

    return (
        <DataTableRow
            name={certificate.label}
            cells={[
                { label: 'Název', value: certificate.label },
                { label: 'Platí do', value: certificate.expires_at },
                { label: 'Sériové číslo', value: certificate.serial, long: true },
                { label: 'Otisk', value: certificate.fingerprint, long: true },
                { label: 'Stav', value: <StatusChip tone={status.tone} label={status.label} /> },
                {
                    label: '',
                    value: (canRevoke || certificate.deletable) && (
                        <Stack direction="row" spacing={1} sx={{ flexWrap: 'wrap' }}>
                            {canRevoke && (
                                <ConfirmButton
                                    color="warning"
                                    title="Zneplatnit certifikát"
                                    message={`Zneplatnit certifikát ${certificate.label}? K podpisu se už nepoužije a nelze to vrátit. Zneplatněte ho také v DIS+.`}
                                    confirmLabel="Zneplatnit"
                                    onConfirm={() =>
                                        router.post(`${path}/revoke`, {}, { preserveScroll: true })
                                    }
                                >
                                    Zneplatnit
                                </ConfirmButton>
                            )}
                            {certificate.deletable && (
                                <ConfirmButton
                                    color="error"
                                    title="Smazat certifikát"
                                    message={`Smazat certifikát ${certificate.label}? Zatím nic nepodepsal.`}
                                    confirmLabel="Smazat"
                                    onConfirm={() => router.delete(path, { preserveScroll: true })}
                                >
                                    Smazat
                                </ConfirmButton>
                            )}
                        </Stack>
                    ),
                },
            ]}
        />
    );
}
