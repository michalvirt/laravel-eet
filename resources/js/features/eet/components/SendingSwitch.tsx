import { router } from '@inertiajs/react';
import { FormControlLabel, Switch } from '@mui/material';
import { useNotices } from '../../../Notices';

export default function SendingSwitch({ enabled }: { enabled: boolean }) {
    const notices = useNotices();

    async function toggle() {
        const accepted = await notices.confirm(
            enabled
                ? {
                      title: 'Vypnout odesílání EET',
                      message:
                          'Tržbu je nutné odeslat nejpozději při jejím uskutečnění. Odložit ji lze jen kvůli technické překážce a nejdéle o 48 hodin, jinak hrozí pokuta až 500 000 Kč.',
                      confirmLabel: 'Vypnout',
                  }
                : {
                      title: 'Zapnout odesílání EET',
                      message: 'Čekající tržby se začnou odesílat automaticky.',
                      confirmLabel: 'Zapnout',
                  },
        );
        if (accepted) {
            router.post('/eet/sending', { enabled: !enabled });
        }
    }

    return (
        <FormControlLabel
            control={<Switch checked={enabled} onChange={toggle} />}
            label="Automatické odesílání"
        />
    );
}
