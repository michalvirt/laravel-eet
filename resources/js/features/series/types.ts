export type Series = {
    id: string;
    kind: string;
    prefix: string;
    next_number: number;
    is_active: boolean;
    eet_device_id: string | null;
};
export type Unit = { id: string; id_jednotky: string; name: string };
export type Device = { id: string; name: string; id_pokl: string; eet_unit_id: string };
export type Certificate = { id: string; label: string };

export const seriesKinds: Record<string, string> = {
    cash: 'Hotovost',
    transfer: 'Převod',
    manual_backup: 'Ruční řada',
};
