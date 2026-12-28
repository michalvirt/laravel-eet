import { Stack, Typography } from '@mui/material';
import LinkButton from './LinkButton';

export type Paginated<T> = {
    data: T[];
    total: number;
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export default function Pagination({ page }: { page: Omit<Paginated<unknown>, 'data'> }) {
    if (page.last_page <= 1) {
        return null;
    }

    return (
        <Stack direction="row" spacing={2} sx={{ mt: 2, alignItems: 'center', justifyContent: 'center' }}>
            {page.prev_page_url && <LinkButton href={page.prev_page_url}>Předchozí</LinkButton>}
            <Typography>
                {page.current_page} / {page.last_page}
            </Typography>
            {page.next_page_url && <LinkButton href={page.next_page_url}>Další</LinkButton>}
        </Stack>
    );
}
