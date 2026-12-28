import { router } from '@inertiajs/react';
import { Button, Stack } from '@mui/material';
import ConfirmButton from '../../../components/ui/ConfirmButton';
import { DataTableRow } from '../../../components/ui/DataTable';
import StatusChip from '../../../components/ui/StatusChip';
import { useNotices } from '../../../Notices';
import { roleLabel } from '../roles';
import RoleSelect from './RoleSelect';

export type Member = {
    id: string;
    name: string;
    email: string;
    role: string;
    status: 'active' | 'pending' | 'expired';
    is_self: boolean;
};

const statuses = {
    active: { label: 'Aktivní', color: 'success' },
    pending: { label: 'Čeká na první přihlášení', color: 'warning' },
    expired: { label: 'Pozvánka vypršela', color: 'error' },
} as const;

export default function UserRow({ member }: { member: Member }) {
    const notices = useNotices();
    const status = statuses[member.status];

    async function changeRole(role: string) {
        const accepted = await notices.confirm({
            title: 'Změnit roli',
            message: member.is_self
                ? `Změnit svou roli na „${roleLabel(role)}“? Můžete tím přijít o správu firmy.`
                : `Změnit roli uživatele ${member.name} na „${roleLabel(role)}“?`,
            confirmLabel: 'Změnit',
        });
        if (accepted) {
            router.put(`/settings/users/${member.id}`, { role }, { preserveScroll: true });
        }
    }

    return (
        <DataTableRow
            name={member.name}
            cells={[
                { label: 'Jméno', value: member.name },
                { label: 'E-mail', value: member.email, long: true },
                {
                    label: 'Role',
                    value: (
                        <RoleSelect
                            label={`Role: ${member.name}`}
                            value={member.role}
                            onChange={changeRole}
                            size="small"
                        />
                    ),
                },
                { label: 'Stav', value: <StatusChip tone={status.color} label={status.label} /> },
                {
                    label: '',
                    value: (
                        <Stack direction="row" spacing={1} sx={{ flexWrap: 'wrap' }}>
                            {member.status !== 'active' && (
                                <Button
                                    onClick={() =>
                                        router.post(
                                            `/settings/users/${member.id}/resend`,
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    Poslat znovu
                                </Button>
                            )}
                            <ConfirmButton
                                color="error"
                                title="Odebrat uživatele"
                                message={`Odebrat ${member.name} z firmy? Vystavené doklady zůstanou.`}
                                confirmLabel="Odebrat"
                                onConfirm={() =>
                                    router.delete(`/settings/users/${member.id}`, { preserveScroll: true })
                                }
                            >
                                Odebrat
                            </ConfirmButton>
                        </Stack>
                    ),
                },
            ]}
        />
    );
}
