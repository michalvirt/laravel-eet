import { Box, Stack, Typography } from '@mui/material';
import LinkButton from '../../../components/ui/LinkButton';
import PageHeader from '../../../components/ui/PageHeader';
import ResultChip from '../../../features/eet/components/ResultChip';
import type { TransactionSummary } from '../../../features/eet/components/TransactionRow';
import XmlBlock from '../../../features/eet/components/XmlBlock';
import { sourceLabel } from '../../../features/eet/labels';
import Page from '../../../components/ui/Page';

type Transaction = TransactionSummary & {
    document_id: string | null;
    responded_at: string | null;
    server_time: string | null;
    duration_ms: number | null;
    endpoint: string;
    id_pokl: string;
    eet_device_id: string | null;
    eet_certificate_id: string | null;
    certificate_serial: string | null;
    message_uuid: string;
    first_send: boolean;
    http_status: number | null;
    global_transaction_id: string | null;
    signature_verified: boolean | null;
    test_flag: boolean;
    pok: string | null;
    error_message: string | null;
    warnings: { code: string; message: string }[];
    request_xml: string;
    response_xml: string | null;
};

const yesNo = (value: boolean) => (value ? 'ano' : 'ne');

export default function Show({ transaction }: { transaction: Transaction }) {
    const details: [string, string | number | null][] = [
        ['Odesláno', transaction.requested_at],
        ['Odpověď', transaction.responded_at],
        ['Čas na serveru EET', transaction.server_time],
        ['Doba (ms)', transaction.duration_ms],
        ['Doklad', transaction.verification ? 'ověřovací volání' : transaction.document_number],
        ['Spustil', [sourceLabel(transaction.source), transaction.user].filter(Boolean).join(' · ')],
        ['Pokus', transaction.attempt_number],
        ['První zaslání', yesNo(transaction.first_send)],
        ['Pokladna', transaction.id_pokl],
        ['ID pokladny', transaction.eet_device_id],
        ['ID certifikátu', transaction.eet_certificate_id],
        ['Sériové číslo certifikátu', transaction.certificate_serial],
        ['UUID zprávy', transaction.message_uuid],
        ['Adresa', transaction.endpoint],
        ['HTTP stav', transaction.http_status],
        ['X-Global-Transaction-Id', transaction.global_transaction_id],
        [
            'Podpis odpovědi ověřen',
            transaction.signature_verified === null ? null : yesNo(transaction.signature_verified),
        ],
        ['Neprodukční prostředí', yesNo(transaction.test_flag)],
        ['POK', transaction.pok],
        ['Chybový kód', transaction.error_code],
        ['Chybová zpráva', transaction.error_message],
        ['Varování', transaction.warnings.map((warning) => `${warning.code}: ${warning.message}`).join('; ')],
    ];

    return (
        <Page wide>
            <PageHeader
                title="Zpráva EET"
                actions={
                    <Stack direction="row" spacing={1} sx={{ flexWrap: 'wrap' }}>
                        {transaction.document_id && (
                            <LinkButton href={`/documents/${transaction.document_id}`}>
                                Otevřít doklad
                            </LinkButton>
                        )}
                        <LinkButton href="/eet/transactions">Zpět na seznam</LinkButton>
                    </Stack>
                }
            />
            <ResultChip result={transaction.result} />
            <Box component="dl" sx={{ mt: 2 }}>
                {details
                    .filter(([, value]) => value !== null && value !== '')
                    .map(([label, value]) => (
                        <Box key={label} sx={{ mb: 1 }}>
                            <Typography component="dt" variant="body2" color="text.secondary">
                                {label}
                            </Typography>
                            <Typography component="dd" sx={{ m: 0, overflowWrap: 'anywhere' }}>
                                {value}
                            </Typography>
                        </Box>
                    ))}
            </Box>
            <XmlBlock title="Odchozí XML" xml={transaction.request_xml} />
            <XmlBlock title="Příchozí XML" xml={transaction.response_xml} />
        </Page>
    );
}
