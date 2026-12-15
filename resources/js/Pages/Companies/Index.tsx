import { router } from '@inertiajs/react';
import { Button, Stack, Typography } from '@mui/material';
import Layout from '../../Layout';
import { useNotices } from '../../Notices';

type CompanyRow = {
    id: string;
    name: string;
    ico: string;
    role: string;
    archived: boolean;
    document_count: number;
    current: boolean;
};

export default function Index({ companies }: { companies: CompanyRow[] }) {
    const notices = useNotices();

    return (
        <Layout>
            <Typography variant="h5" sx={{ mb: 2 }}>
                Firmy
            </Typography>
            {companies.length === 0 && <Typography sx={{ mb: 2 }}>Zatím nemáte žádnou firmu.</Typography>}
            {companies.map((company) => (
                <Stack key={company.id} spacing={1} sx={{ mb: 2, pb: 2, borderBottom: '1px solid #ddd' }}>
                    <Typography variant="subtitle1">{company.name}</Typography>
                    <Typography variant="body2">
                        IČO {company.ico}
                        {' · '}
                        {company.role === 'owner' ? 'Vlastník' : 'Pokladní'}
                        {' · '}
                        {company.document_count} dokladů
                        {company.current ? ' · aktivní' : ''}
                        {company.archived ? ' · archiv' : ''}
                    </Typography>
                    <Stack direction="row" spacing={1}>
                        {!company.current && (
                            <Button
                                variant="contained"
                                onClick={() => router.post(`/companies/${company.id}/switch`)}
                            >
                                Přepnout
                            </Button>
                        )}
                        {company.role === 'owner' && !company.archived && company.document_count === 0 && (
                            <Button
                                color="error"
                                onClick={async () => {
                                    const accepted = await notices.confirm({
                                        title: 'Smazat firmu',
                                        message: `Smazat firmu ${company.name}? Nemá doklady, zmizí i certifikáty a číselné řady.`,
                                        confirmLabel: 'Smazat',
                                    });
                                    if (accepted) {
                                        router.delete(`/companies/${company.id}`);
                                    }
                                }}
                            >
                                Smazat
                            </Button>
                        )}
                        {company.role === 'owner' && !company.archived && company.document_count > 0 && (
                            <Button
                                onClick={async () => {
                                    const accepted = await notices.confirm({
                                        title: 'Archivovat firmu',
                                        message: `Firma ${company.name} má doklady, takže ji nelze smazat. Archivace ji označí a doklady zůstanou.`,
                                        confirmLabel: 'Archivovat',
                                    });
                                    if (accepted) {
                                        router.post(`/companies/${company.id}/archive`);
                                    }
                                }}
                            >
                                Archivovat
                            </Button>
                        )}
                    </Stack>
                </Stack>
            ))}
            <Button component="a" href="/companies/create" variant="outlined">
                Nová firma
            </Button>
        </Layout>
    );
}
