import { DataTable } from '../../../components/ui/DataTable';
import UserRow, { type Member } from './UserRow';

const headers = ['Jméno', 'E-mail', 'Role', 'Stav', 'Akce'];

export default function UserTable({ members }: { members: Member[] }) {
    return (
        <DataTable label="Uživatelé firmy" headers={headers}>
            {members.map((member) => (
                <UserRow key={member.id} member={member} />
            ))}
        </DataTable>
    );
}
