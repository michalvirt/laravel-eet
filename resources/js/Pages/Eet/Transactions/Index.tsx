import PageHeader from '../../../components/ui/PageHeader';
import Pagination, { type Paginated } from '../../../components/ui/Pagination';
import TransactionFilters, { type Filters } from '../../../features/eet/components/TransactionFilters';
import type { TransactionSummary } from '../../../features/eet/components/TransactionRow';
import TransactionTable from '../../../features/eet/components/TransactionTable';
import Page from '../../../components/ui/Page';

type Props = { filters: Filters; transactions: Paginated<TransactionSummary> };

export default function Index({ filters, transactions }: Props) {
    return (
        <Page wide>
            <PageHeader title="Audit EET" />
            <TransactionFilters filters={filters} />
            <TransactionTable transactions={transactions.data} />
            <Pagination page={transactions} />
        </Page>
    );
}
