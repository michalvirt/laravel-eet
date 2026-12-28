import { router } from '@inertiajs/react';
import { Button, Stack } from '@mui/material';
import ConfirmButton from '../../../components/ui/ConfirmButton';
import { DataTableRow } from '../../../components/ui/DataTable';
import StatusChip from '../../../components/ui/StatusChip';
import { roleLabel } from '../../users/roles';

export type CompanySummary = {
    id: string;
    name: string;
    ico: string;
    role: string;
    archived: boolean;
    document_count: number;
    current: boolean;
};

export default function CompanyRow({ company }: { company: CompanySummary }) {
    const canSwitch = !company.current && !company.archived;
    const canManage = company.role === 'admin' && !company.archived;

    return (
        <DataTableRow
            name={company.name}
            cells={[
                { label: 'Firma', value: <strong>{company.name}</strong> },
                { label: 'IČO', value: company.ico },
                { label: 'Role', value: roleLabel(company.role) },
                { label: 'Doklady', value: String(company.document_count) },
                {
                    label: 'Stav',
                    value: company.archived ? (
                        <StatusChip label="Archivováno" />
                    ) : company.current ? (
                        <StatusChip tone="primary" label="Vybraná" />
                    ) : (
                        <StatusChip tone="success" label="Aktivní" />
                    ),
                },
                {
                    label: '',
                    value: (canSwitch || canManage) && (
                        <Stack direction="row" spacing={1} sx={{ flexWrap: 'wrap' }}>
                            {canSwitch && (
                                <Button
                                    variant="contained"
                                    onClick={() => router.post(`/companies/${company.id}/switch`)}
                                >
                                    Přepnout
                                </Button>
                            )}
                            {canManage && company.document_count === 0 && (
                                <ConfirmButton
                                    color="error"
                                    title="Smazat firmu"
                                    message={`Smazat firmu ${company.name}? Nemá doklady, zmizí i certifikáty a číselné řady.`}
                                    confirmLabel="Smazat"
                                    onConfirm={() => router.delete(`/companies/${company.id}`)}
                                >
                                    Smazat
                                </ConfirmButton>
                            )}
                            {canManage && company.document_count > 0 && (
                                <ConfirmButton
                                    title="Archivovat firmu"
                                    message={`Firma ${company.name} má doklady, takže ji nelze smazat. Po archivaci se na ni nedá přepnout a nepůjdou v ní dělat úpravy. Doklady zůstanou uložené.`}
                                    confirmLabel="Archivovat"
                                    onConfirm={() => router.post(`/companies/${company.id}/archive`)}
                                >
                                    Archivovat
                                </ConfirmButton>
                            )}
                        </Stack>
                    ),
                },
            ]}
        />
    );
}
