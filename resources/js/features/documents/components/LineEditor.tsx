import { Button, Stack, TextField } from '@mui/material';
import { emptyLine, type Line } from '../fields';

export default function LineEditor({
    lines,
    onChange,
}: {
    lines: Line[];
    onChange: (lines: Line[]) => void;
}) {
    function update(index: number, field: keyof Line, value: string) {
        onChange(lines.map((line, position) => (position === index ? { ...line, [field]: value } : line)));
    }
    return (
        <>
            {/* The name takes its own row on narrow phones so the numbers stay legible. */}
            {lines.map((line, index) => (
                <Stack key={index} direction="row" spacing={1} useFlexGap sx={{ flexWrap: 'wrap' }}>
                    <TextField
                        label="Položka"
                        value={line.name}
                        onChange={(event) => update(index, 'name', event.target.value)}
                        sx={{ flex: '1 1 220px' }}
                    />
                    <TextField
                        label="Mn."
                        slotProps={{ htmlInput: { inputMode: 'decimal' } }}
                        value={line.quantity}
                        onChange={(event) => update(index, 'quantity', event.target.value)}
                        sx={{ flex: '1 1 80px' }}
                    />
                    <TextField
                        label="Kč"
                        slotProps={{ htmlInput: { inputMode: 'numeric' } }}
                        value={line.unit_price}
                        onChange={(event) => update(index, 'unit_price', event.target.value)}
                        sx={{ flex: '1 1 100px' }}
                    />
                </Stack>
            ))}
            <Button type="button" onClick={() => onChange([...lines, emptyLine()])}>
                Přidat položku
            </Button>
        </>
    );
}
