import StatusChip from '../../../components/ui/StatusChip';
import { resultColor, resultLabel } from '../labels';

export default function ResultChip({ result }: { result: string }) {
    return <StatusChip tone={resultColor(result)} label={resultLabel(result)} />;
}
