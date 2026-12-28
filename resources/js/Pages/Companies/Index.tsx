import LinkButton from '../../components/ui/LinkButton';
import Page from '../../components/ui/Page';
import PageHeader from '../../components/ui/PageHeader';
import type { CompanySummary } from '../../features/companies/components/CompanyRow';
import CompanyTable from '../../features/companies/components/CompanyTable';

type Props = { companies: CompanySummary[]; can_create?: boolean };

export default function Index({ companies, can_create: canCreate }: Props) {
    return (
        <Page wide>
            <PageHeader
                title="Firmy"
                actions={
                    canCreate && (
                        <LinkButton href="/companies/create" variant="outlined">
                            Nová firma
                        </LinkButton>
                    )
                }
            />
            <CompanyTable companies={companies} />
        </Page>
    );
}
