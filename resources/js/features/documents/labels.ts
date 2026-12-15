const statusLabels: Record<string, string> = {
    awaiting_trigger: 'čeká na potvrzení platby',
    pending_retry: 'čeká na odeslání',
    sending: 'odesílá se',
    sent: 'odesláno',
    failed: 'odeslání selhalo',
    not_applicable: 'nepodléhá evidenci',
    voided: 'stornováno',
};
export const eetStatusLabel = (status: string | null) =>
    status ? (statusLabels[status] ?? 'neznámý stav') : '—';
export const paymentLabel = (method: string) =>
    method === 'cash' ? 'Hotově' : method === 'bank_transfer' ? 'Platba QR kódem' : 'Neznámá platba';
