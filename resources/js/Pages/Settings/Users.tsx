import PageHeader from '../../components/ui/PageHeader';
import InviteUserForm from '../../features/users/components/InviteUserForm';
import type { Member } from '../../features/users/components/UserRow';
import UserTable from '../../features/users/components/UserTable';
import Page from '../../components/ui/Page';

export default function Users({ members }: { members: Member[] }) {
    return (
        <Page wide>
            <PageHeader title="Uživatelé" />
            <InviteUserForm />
            <UserTable members={members} />
        </Page>
    );
}
