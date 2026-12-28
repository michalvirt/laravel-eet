import { Typography } from '@mui/material';
import Page from '../../components/ui/Page';

export default function NoAccess() {
    return (
        <Page>
            <Typography variant="h5" sx={{ mb: 2 }}>
                Nemáte přístup k žádné firmě
            </Typography>
            <Typography>Požádejte administrátora firmy, aby vás do ní přidal.</Typography>
        </Page>
    );
}
