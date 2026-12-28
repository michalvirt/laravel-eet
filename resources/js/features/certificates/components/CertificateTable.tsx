import { DataTable } from '../../../components/ui/DataTable';
import EmptyState from '../../../components/ui/EmptyState';
import CertificateRow, { type CertificateSummary } from './CertificateRow';

const headers = ['Název', 'Platí do', 'Sériové číslo', 'Otisk', 'Stav', 'Akce'];

export default function CertificateTable({ certificates }: { certificates: CertificateSummary[] }) {
    if (certificates.length === 0) {
        return <EmptyState text="Zatím žádný certifikát." />;
    }

    return (
        <DataTable label="Certifikáty" headers={headers}>
            {certificates.map((certificate) => (
                <CertificateRow key={certificate.id} certificate={certificate} />
            ))}
        </DataTable>
    );
}
