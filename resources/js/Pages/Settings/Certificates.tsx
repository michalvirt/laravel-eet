import Page from '../../components/ui/Page';
import PageHeader from '../../components/ui/PageHeader';
import type { CertificateSummary } from '../../features/certificates/components/CertificateRow';
import CertificateTable from '../../features/certificates/components/CertificateTable';
import CertificateUploadForm from '../../features/certificates/components/CertificateUploadForm';

export default function Certificates({ certificates }: { certificates: CertificateSummary[] }) {
    return (
        <Page wide>
            <PageHeader title="Certifikáty" />
            <CertificateTable certificates={certificates} />
            <CertificateUploadForm />
        </Page>
    );
}
