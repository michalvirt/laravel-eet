import { router } from '@inertiajs/react';
import { Button, Card, CardActions, CardContent, Chip, Typography } from '@mui/material';
import { useId } from 'react';
import { roleLabel } from '../../users/roles';

export type CompanyChoice = {
    id: string;
    name: string;
    ico: string;
    role: string;
    is_default: boolean;
};

export default function CompanyChoiceCard({ choice }: { choice: CompanyChoice }) {
    const headingId = useId();

    return (
        <Card
            component="article"
            aria-labelledby={headingId}
            variant="outlined"
            sx={choice.is_default ? { borderColor: 'primary.main', borderWidth: 2 } : undefined}
        >
            <CardContent sx={{ pb: 1 }}>
                <Typography id={headingId} variant="h6" component="h2">
                    {choice.name}
                </Typography>
                <Typography color="text.secondary">
                    IČO {choice.ico} · {roleLabel(choice.role)}
                </Typography>
                {choice.is_default && <Chip size="small" color="primary" label="Výchozí" sx={{ mt: 1 }} />}
            </CardContent>
            <CardActions sx={{ flexWrap: 'wrap', justifyContent: 'space-between' }}>
                <Button
                    variant={choice.is_default ? 'contained' : 'outlined'}
                    autoFocus={choice.is_default}
                    onClick={() => router.post(`/companies/${choice.id}/switch`, { then: 'list' })}
                >
                    Vybrat
                </Button>
                <Button
                    onClick={() =>
                        router.post(
                            `/companies/${choice.id}/default`,
                            { default: !choice.is_default },
                            { preserveScroll: true },
                        )
                    }
                >
                    {choice.is_default ? 'Zrušit výchozí' : 'Nastavit jako výchozí'}
                </Button>
            </CardActions>
        </Card>
    );
}
