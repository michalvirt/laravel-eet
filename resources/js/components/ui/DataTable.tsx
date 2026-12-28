import {
    Card,
    CardActions,
    CardContent,
    Stack,
    Table,
    TableBody,
    TableCell,
    TableContainer,
    TableHead,
    TableRow,
    Typography,
    useMediaQuery,
} from '@mui/material';
import { createContext, useContext, type ReactNode } from 'react';

const WideContext = createContext(false);

type TableProps = { label: string; headers: string[]; children: ReactNode };

/** Cards on phones, a table from tablet width. Fill it with `DataTableRow`. */
export function DataTable({ label, headers, children }: TableProps) {
    const wide = useMediaQuery('(min-width:768px)');

    return (
        <WideContext.Provider value={wide}>
            {wide ? (
                <TableContainer>
                    <Table aria-label={label} size="small">
                        <TableHead>
                            <TableRow>
                                {headers.map((header) => (
                                    <TableCell key={header} sx={{ px: 1 }}>
                                        {header}
                                    </TableCell>
                                ))}
                            </TableRow>
                        </TableHead>
                        <TableBody>{children}</TableBody>
                    </Table>
                </TableContainer>
            ) : (
                <Stack component="ul" aria-label={label} spacing={1} sx={{ listStyle: 'none', p: 0, m: 0 }}>
                    {children}
                </Stack>
            )}
        </WideContext.Provider>
    );
}

export type Cell = {
    label: string;
    value: ReactNode;
    /** Free text such as an address or message, which a table may break anywhere. */
    long?: boolean;
};

/** One record. `cells` follow the table headers; an empty label marks the actions. */
export function DataTableRow({ name, cells }: { name: string; cells: Cell[] }) {
    const wide = useContext(WideContext);

    if (wide) {
        return (
            <TableRow aria-label={name}>
                {cells.map((cell, index) => (
                    <TableCell
                        key={cell.label || index}
                        sx={{ px: 1, overflowWrap: cell.long ? 'anywhere' : 'normal' }}
                    >
                        {cell.value}
                    </TableCell>
                ))}
            </TableRow>
        );
    }
    const filled = cells.filter(
        (cell) =>
            cell.value !== null && cell.value !== false && cell.value !== undefined && cell.value !== '',
    );

    return (
        <Card component="li" variant="outlined" aria-label={name}>
            <CardContent sx={{ pb: 1 }}>
                {filled
                    .filter((cell) => cell.label !== '')
                    .map((cell) => (
                        <Typography
                            key={cell.label}
                            component="div"
                            sx={{ overflowWrap: 'anywhere', py: 0.25 }}
                        >
                            <Typography component="span" color="text.secondary">
                                {cell.label}:{' '}
                            </Typography>
                            {cell.value}
                        </Typography>
                    ))}
            </CardContent>
            {filled
                .filter((cell) => cell.label === '')
                .map((cell, index) => (
                    <CardActions key={index} sx={{ flexWrap: 'wrap' }}>
                        {cell.value}
                    </CardActions>
                ))}
        </Card>
    );
}
