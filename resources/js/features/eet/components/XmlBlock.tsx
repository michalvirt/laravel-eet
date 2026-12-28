import { Box, Typography } from '@mui/material';

export default function XmlBlock({ title, xml }: { title: string; xml: string | null }) {
    return (
        <Box sx={{ mt: 2 }}>
            <Typography variant="h6" component="h2">
                {title}
            </Typography>
            <Box
                component="pre"
                tabIndex={0}
                aria-label={title}
                sx={{
                    m: 0,
                    p: 1,
                    maxHeight: 360,
                    overflow: 'auto',
                    whiteSpace: 'pre-wrap',
                    wordBreak: 'break-all',
                    fontSize: 12,
                    bgcolor: 'grey.100',
                    borderRadius: 1,
                }}
            >
                {xml || 'Žádná data.'}
            </Box>
        </Box>
    );
}
