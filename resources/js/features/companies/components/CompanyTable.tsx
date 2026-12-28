import { DataTable } from '../../../components/ui/DataTable';
import EmptyState from '../../../components/ui/EmptyState';
import CompanyRow, { type CompanySummary } from './CompanyRow';

const headers = ['Firma', 'IČO', 'Role', 'Doklady', 'Stav', 'Akce'];

export default function CompanyTable({ companies }: { companies: CompanySummary[] }) {
    if (companies.length === 0) {
        return <EmptyState text="Zatím nemáte žádnou firmu." />;
    }

    return (
        <DataTable label="Firmy" headers={headers}>
            {companies.map((company) => (
                <CompanyRow key={company.id} company={company} />
            ))}
        </DataTable>
    );
}
