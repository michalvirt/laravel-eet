const format = new Intl.NumberFormat('cs-CZ', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export const formatMoney = (amount: string | number) => `${format.format(Number(amount))} Kč`;

/** Displays an amount computed by the server; it never calculates one. */
export default function Money({ amount }: { amount: string | number }) {
    return <span style={{ whiteSpace: 'nowrap' }}>{formatMoney(amount)}</span>;
}
