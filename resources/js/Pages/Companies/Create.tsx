import Page from '../../components/ui/Page';
import PageHeader from '../../components/ui/PageHeader';
import CreateCompanyForm from '../../features/companies/components/CreateCompanyForm';

export default function Create({ icoCheck = true }: { icoCheck?: boolean }) {
    return (
        <Page>
            <PageHeader title="Nová firma" />
            <CreateCompanyForm icoCheck={icoCheck} />
        </Page>
    );
}
