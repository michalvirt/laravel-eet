import { Alert } from '@mui/material';
import LinkButton from '../../components/ui/LinkButton';
import Page from '../../components/ui/Page';
import PageHeader from '../../components/ui/PageHeader';
import Pagination, { type Paginated } from '../../components/ui/Pagination';
import type { DocumentSummary } from '../../features/documents/components/DocumentRow';
import DocumentSearch, {
    isSearching,
    type DocumentFilters,
} from '../../features/documents/components/DocumentSearch';
import DocumentTable from '../../features/documents/components/DocumentTable';

type Props = {
    documents: Paginated<DocumentSummary>;
    filters: DocumentFilters;
    unconfirmed: number;
    eet: { endpoint: string; pending: number };
    can_send_eet: boolean;
};

export default function Index({ documents, filters, unconfirmed, eet, can_send_eet: canSend }: Props) {
    const searching = isSearching(filters);
    const title = searching ? 'Nalezené doklady' : 'Dnešní doklady';

    return (
        <Page wide>
            <PageHeader title={title} />
            {unconfirmed > 0 && !filters.unconfirmed && (
                <Alert
                    severity="warning"
                    sx={{ mb: 2 }}
                    action={
                        <LinkButton color="inherit" href="/documents?unconfirmed=1">
                            Zobrazit
                        </LinkButton>
                    }
                >
                    Nepotvrzené QR platby starší než den: {unconfirmed}
                </Alert>
            )}
            {/* Keyed so that the form follows the filters of the page it is on. */}
            <DocumentSearch key={JSON.stringify(filters)} filters={filters} />
            <DocumentTable
                label={title}
                empty={searching ? 'Nic nenalezeno.' : 'Dnes zatím žádný doklad.'}
                documents={documents.data}
                canSend={canSend}
                endpoint={eet.endpoint}
            />
            <Pagination page={documents} />
        </Page>
    );
}
