import { Button, type ButtonProps } from '@mui/material';
import { useNotices } from '../../Notices';

type Props = Omit<ButtonProps, 'onClick'> & {
    title: string;
    message: string;
    confirmLabel: string;
    onConfirm: () => void;
};

/** A button whose action runs only after it is confirmed in a dialog. */
export default function ConfirmButton({ title, message, confirmLabel, onConfirm, ...button }: Props) {
    const notices = useNotices();

    return (
        <Button
            type="button"
            {...button}
            onClick={async () => {
                if (await notices.confirm({ title, message, confirmLabel })) {
                    onConfirm();
                }
            }}
        />
    );
}
