export type Option = {
    value: string;
    label: string;
};

export type Expense = {
    id: number;
    /** Amount in cents. */
    amount: number;
    spent_on: string;
    category: string;
    category_label: string;
    payment_method: string;
    payment_method_label: string;
    description: string | null;
    receipts_count: number;
    has_invoice: boolean;
};

export type Receipt = {
    id: number;
    name: string | null;
    url: string;
};

export type EditableExpense = Omit<Expense, 'amount'> & {
    /** Amount as typed in the form, e.g. "12.50". */
    amount: string;
    receipts: Receipt[];
};

export type CategoryTotal = {
    value: string;
    label: string;
    total: number;
    count: number;
};
