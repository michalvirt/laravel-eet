export type Line = { name: string; quantity: string; unit: string; unit_price: string; vat_rate: string };
export const emptyLine = (): Line => ({
    name: '',
    quantity: '1',
    unit: 'ks',
    unit_price: '',
    vat_rate: '21',
});

export type Device = { id: string; name: string };
export type Payment = { payment_method: string; is_contact_payment: boolean; eet_device_id: string };
export type Customer = { customer_name: string; customer_address: string; customer_email: string };
export type ReceiptDraft = Payment &
    Customer & {
        lines: Line[];
        idempotency_key: string;
        company_id: string;
        /** Local time of a sale entered after the fact, otherwise null. */
        sold_at: string | null;
    };
export type Template = Customer &
    Omit<Payment, 'eet_device_id'> & {
        id: string;
        name: string;
        eet_device_id: string | null;
        lines: Line[];
    };
