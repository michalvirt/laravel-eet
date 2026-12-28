import { DataTable } from '../../../components/ui/DataTable';
import EmptyState from '../../../components/ui/EmptyState';
import DocumentRow, { type DocumentSummary } from './DocumentRow';

const headers = ['Doklad', 'Čas', 'Částka', 'Platba', 'EET', 'Akce'];

type Props = {
    label: string;
    empty: string;
    documents: DocumentSummary[];
    canSend: boolean;
    endpoint: string;
};

export default function DocumentTable({ label, empty, documents, canSend, endpoint }: Props) {
    if (documents.length === 0) {
        return <EmptyState text={empty} />;
    }

    return (
        <DataTable label={label} headers={headers}>
            {documents.map((document) => (
                <DocumentRow key={document.id} document={document} canSend={canSend} endpoint={endpoint} />
            ))}
        </DataTable>
    );
}
