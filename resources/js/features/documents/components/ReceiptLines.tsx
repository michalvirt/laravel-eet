import { List, ListItem, ListItemText } from '@mui/material';
import Money from '../../../components/ui/Money';

export default function ReceiptLines({ lines }: { lines: { name: string; total_with_vat: string }[] }) {
    return (
        <List dense aria-label="Položky">
            {lines.map((line, index) => (
                <ListItem
                    key={index}
                    divider
                    disableGutters
                    secondaryAction={<Money amount={line.total_with_vat} />}
                >
                    <ListItemText primary={line.name} sx={{ pr: 6 }} />
                </ListItem>
            ))}
        </List>
    );
}
