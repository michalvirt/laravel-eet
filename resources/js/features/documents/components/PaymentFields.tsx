import { FormControlLabel, MenuItem, Switch, TextField } from '@mui/material';
import type { Device, Payment } from '../fields';

type Props = {
    data: Payment;
    devices: Device[];
    eetEnabled: boolean;
    onChange: <K extends keyof Payment>(field: K, value: Payment[K]) => void;
};
export default function PaymentFields({ data, onChange, devices, eetEnabled }: Props) {
    return (
        <>
            <TextField
                select
                label="Platba"
                value={data.payment_method}
                onChange={(event) => onChange('payment_method', event.target.value)}
            >
                <MenuItem value="cash">Hotově</MenuItem>
                <MenuItem value="bank_transfer">Platba QR kódem</MenuItem>
            </TextField>
            {data.payment_method === 'bank_transfer' && (
                <FormControlLabel
                    control={
                        <Switch
                            checked={data.is_contact_payment}
                            onChange={(event) => onChange('is_contact_payment', event.target.checked)}
                        />
                    }
                    label="Kontaktní platba na místě"
                />
            )}
            {eetEnabled && (
                <TextField
                    select
                    label="Zařízení"
                    value={data.eet_device_id}
                    onChange={(event) => onChange('eet_device_id', event.target.value)}
                >
                    {devices.map((device) => (
                        <MenuItem key={device.id} value={device.id}>
                            {device.name}
                        </MenuItem>
                    ))}
                </TextField>
            )}
        </>
    );
}
