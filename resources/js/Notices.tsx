import { router, usePage } from '@inertiajs/react';
import { Button, Dialog, DialogActions, DialogContent, DialogTitle, Snackbar, Alert } from '@mui/material';
import { createContext, useContext, useEffect, useState, type PropsWithChildren } from 'react';

type ConfirmRequest = {
    title: string;
    message: string;
    confirmLabel: string;
    resolve: (accepted: boolean) => void;
};

type NoticesApi = {
    confirm: (options: { title: string; message: string; confirmLabel?: string }) => Promise<boolean>;
    reportError: (message: string) => void;
};

const NoticesContext = createContext<NoticesApi>({
    confirm: async () => false,
    reportError: () => undefined,
});

export function useNotices(): NoticesApi {
    return useContext(NoticesContext);
}

type PageProps = {
    errors?: Record<string, string | string[]>;
    flash?: { success?: string | null; error?: string | null };
};

export default function Notices({ children }: PropsWithChildren) {
    const page = usePage<PageProps>();
    const [errorText, setErrorText] = useState<string | null>(null);
    const [successText, setSuccessText] = useState<string | null>(null);
    const [confirmRequest, setConfirmRequest] = useState<ConfirmRequest | null>(null);

    useEffect(() => {
        const messages = Object.values(page.props.errors ?? {})
            .flatMap((value) => (Array.isArray(value) ? value : [value]))
            .filter((value) => value.trim() !== '');
        setErrorText(messages.length > 0 ? messages.join('\n') : null);
    }, [page.props.errors]);

    useEffect(() => {
        if (page.props.flash?.success) {
            setSuccessText(page.props.flash.success);
        }
        if (page.props.flash?.error) {
            setErrorText(page.props.flash.error);
        }
    }, [page.props.flash]);

    useEffect(() => {
        const stopHttp = router.on('httpException', (event) => {
            setErrorText(`Požadavek selhal (${event.detail.response.status}).`);
        });
        const stopNetwork = router.on('networkError', () => {
            setErrorText('Spojení se serverem selhalo. Zkuste akci zopakovat.');
        });

        return () => {
            stopHttp();
            stopNetwork();
        };
    }, []);

    function ask(options: { title: string; message: string; confirmLabel?: string }): Promise<boolean> {
        return new Promise((resolve) => {
            setConfirmRequest({
                title: options.title,
                message: options.message,
                confirmLabel: options.confirmLabel ?? 'Potvrdit',
                resolve,
            });
        });
    }

    function closeConfirm(accepted: boolean) {
        confirmRequest?.resolve(accepted);
        setConfirmRequest(null);
    }

    return (
        <NoticesContext.Provider value={{ confirm: ask, reportError: setErrorText }}>
            {children}
            <Dialog open={errorText !== null} onClose={() => setErrorText(null)}>
                <DialogTitle>Chyba</DialogTitle>
                <DialogContent>
                    <Alert severity="error" sx={{ whiteSpace: 'pre-line' }}>
                        {errorText}
                    </Alert>
                </DialogContent>
                <DialogActions>
                    <Button onClick={() => setErrorText(null)} variant="contained">
                        Zavřít
                    </Button>
                </DialogActions>
            </Dialog>
            <Dialog open={confirmRequest !== null} onClose={() => closeConfirm(false)}>
                <DialogTitle>{confirmRequest?.title}</DialogTitle>
                <DialogContent>{confirmRequest?.message}</DialogContent>
                <DialogActions>
                    <Button onClick={() => closeConfirm(false)}>Zrušit</Button>
                    <Button onClick={() => closeConfirm(true)} variant="contained">
                        {confirmRequest?.confirmLabel}
                    </Button>
                </DialogActions>
            </Dialog>
            <Snackbar
                open={successText !== null}
                autoHideDuration={4000}
                onClose={() => setSuccessText(null)}
                anchorOrigin={{ vertical: 'top', horizontal: 'center' }}
            >
                <Alert severity="success" onClose={() => setSuccessText(null)}>
                    {successText}
                </Alert>
            </Snackbar>
        </NoticesContext.Provider>
    );
}
