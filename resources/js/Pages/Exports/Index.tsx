import { useForm } from '@inertiajs/react';
import { Button, Stack, Typography } from '@mui/material';
import Layout from '../../Layout';

export default function Index({
    exports,
}: {
    exports: { id: string; documents_count: number; created_at: string }[];
}) {
    const form = useForm({ period_from: '', period_to: '' });

    return (
        <Layout>
            <Typography variant="h5">Export do Money S3</Typography>
            <Typography sx={{ my: 1 }}>Evidenční export. Doklady čekající na EET se nezařadí.</Typography>
            <Button variant="contained" disabled={form.processing} onClick={() => form.post('/exports')}>
                Vytvořit XML
            </Button>
            <Stack sx={{ mt: 2 }}>
                {exports.map((row) => (
                    <Typography key={row.id}>
                        {row.created_at} · {row.documents_count} dokladů
                    </Typography>
                ))}
            </Stack>
        </Layout>
    );
}
