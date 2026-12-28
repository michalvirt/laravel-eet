import { Stack } from '@mui/material';
import EmptyState from '../../components/ui/EmptyState';
import LinkButton from '../../components/ui/LinkButton';
import PageHeader from '../../components/ui/PageHeader';
import CompanyChoiceCard, { type CompanyChoice } from '../../features/companies/components/CompanyChoiceCard';
import Page from '../../components/ui/Page';

type Props = { choices: CompanyChoice[]; can_create: boolean };

export default function Select({ choices, can_create: canCreate }: Props) {
    return (
        <Page>
            <PageHeader title="Výběr firmy" />
            <Stack spacing={2}>
                {choices.map((choice) => (
                    <CompanyChoiceCard key={choice.id} choice={choice} />
                ))}
                {choices.length === 0 && <EmptyState text="Všechny vaše firmy jsou archivované." />}
                <LinkButton href="/companies">Správa firem</LinkButton>
                {canCreate && <LinkButton href="/companies/create">Nová firma</LinkButton>}
            </Stack>
        </Page>
    );
}
