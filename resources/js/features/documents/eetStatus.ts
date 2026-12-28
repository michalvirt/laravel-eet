import type { Tone } from '../../components/ui/StatusChip';

const tones: Record<string, Tone> = {
    sent: 'success',
    failed: 'error',
    pending_retry: 'warning',
    sending: 'warning',
    awaiting_trigger: 'primary',
};

export const eetStatusTone = (status: string | null): Tone =>
    status ? (tones[status] ?? 'default') : 'default';

/** Statuses an administrator can push to EET by hand. */
export const canBeSent = (status: string | null) =>
    ['pending_retry', 'failed', 'sending'].includes(status ?? '');
