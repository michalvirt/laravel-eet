import Page from '../../components/ui/Page';
import PageHeader from '../../components/ui/PageHeader';
import Pagination, { type Paginated } from '../../components/ui/Pagination';
import AuditTable, { type AuditEntry } from '../../features/audit/components/AuditTable';

export default function Index({ logs }: { logs: Paginated<AuditEntry> }) {
    return (
        <Page wide>
            <PageHeader title="Protokol událostí" />
            <AuditTable entries={logs.data} />
            <Pagination page={logs} />
        </Page>
    );
}
