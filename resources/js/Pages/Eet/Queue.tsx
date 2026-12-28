import { router, usePoll } from '@inertiajs/react';
import { Button } from '@mui/material';
import { useEffect, useState } from 'react';
import PageHeader from '../../components/ui/PageHeader';
import Pagination, { type Paginated } from '../../components/ui/Pagination';
import type { QueuedSale } from '../../features/eet/components/QueueRow';
import QueueTable from '../../features/eet/components/QueueTable';
import SendingSwitch from '../../features/eet/components/SendingSwitch';
import Page from '../../components/ui/Page';
import { useNotices } from '../../Notices';

type Props = { sending_enabled: boolean; submissions: Paginated<QueuedSale> };

export default function Queue({ sending_enabled: enabled, submissions }: Props) {
    const notices = useNotices();
    const [watching, setWatching] = useState(false);
    // Polling keeps the session alive, so it runs only while a bulk send is in progress.
    const { start, stop } = usePoll(3000, { only: ['submissions', 'eet_queue'] }, { autoStart: false });

    const polling = watching && submissions.total > 0;

    useEffect(() => {
        if (!polling) {
            return;
        }
        start();
        const limit = window.setTimeout(() => setWatching(false), 120_000);

        return () => {
            window.clearTimeout(limit);
            stop();
        };
    }, [polling, start, stop]);

    async function sendAll() {
        const accepted = await notices.confirm({
            title: 'Odeslat frontu',
            message: `Odeslat do EET všechny čekající tržby (${submissions.total})?`,
            confirmLabel: 'Odeslat',
        });
        if (accepted) {
            router.post('/eet/queue/send', {}, { onSuccess: () => setWatching(submissions.total > 10) });
        }
    }

    return (
        <Page wide>
            <PageHeader
                title="Fronta EET"
                actions={
                    <Button variant="contained" disabled={submissions.total === 0} onClick={sendAll}>
                        Odeslat vše
                    </Button>
                }
            />
            <SendingSwitch enabled={enabled} />
            <QueueTable sales={submissions.data} />
            <Pagination page={submissions} />
        </Page>
    );
}
