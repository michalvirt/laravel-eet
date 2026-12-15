import { Typography } from '@mui/material';
import Layout from '../../Layout';

type Log = { id: string; event: string; created_at: string; process: string | null; message: string | null };

export default function Index({ logs }: { logs: { data: Log[] } }) {
    return (
        <Layout>
            <Typography variant="h5" sx={{ mb: 2 }}>
                Audit
            </Typography>
            {logs.data.map((log) => (
                <Typography key={log.id} sx={{ mb: 1 }}>
                    {log.created_at} · {log.event}
                    {log.process ? ` · ${log.process}` : ''}
                    {log.message ? ` · ${log.message}` : ''}
                </Typography>
            ))}
        </Layout>
    );
}
