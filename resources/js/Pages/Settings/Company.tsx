import Page from '../../components/ui/Page';
import PageHeader from '../../components/ui/PageHeader';
import CompanyProfileForm from '../../features/companies/components/CompanyProfileForm';
import type { CompanyProfile } from '../../features/companies/profile';

export default function Company({ profile }: { profile: CompanyProfile }) {
    return (
        <Page>
            <PageHeader title="Nastavení firmy" />
            <CompanyProfileForm profile={profile} />
        </Page>
    );
}
