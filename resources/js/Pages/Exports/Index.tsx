import { Typography } from '@mui/material';
import Page from '../../components/ui/Page';
import PageHeader from '../../components/ui/PageHeader';
import ExportForm, {
    type ExportFilters,
    type ExportPreview,
} from '../../features/exports/components/ExportForm';
import ExportTable, { type ExportSummary } from '../../features/exports/components/ExportTable';

type Props = { filters: ExportFilters; preview: ExportPreview; exports: ExportSummary[] };

export default function Index({ filters, preview, exports }: Props) {
    return (
        <Page wide>
            <PageHeader title="Export pro účetní" />
            <Typography sx={{ mb: 2 }}>
                Každý doklad se do jednoho programu exportuje jen jednou. Hotové soubory stáhnete v historii.
            </Typography>
            <ExportForm filters={filters} preview={preview} />
            <ExportTable exports={exports} />
        </Page>
    );
}
