export type Taxpayer = {
    ruc: string;
    name: string;
    status: string | null;
    type: string | null;
    regime: string | null;
    category: string | null;
    activity: string | null;
    keeps_accounting: boolean | null;
    withholding_agent: boolean | null;
    special_taxpayer: boolean | null;
    started_at: string | null;
    establishments: {
        number: string | null;
        name: string | null;
        address: string | null;
        status: string | null;
        main: boolean;
    }[];
};

export type AccessKeyInfo = {
    value: string;
    issue_date: string | null;
    document_type: string;
    document_type_code: string;
    issuer_ruc: string;
    document_number: string;
    production: boolean;
};

export type SriInvoice = {
    id: number;
    issued_by_user: boolean;
    linked_expense: { id: number; spent_on: string; amount: number } | null;
    access_key: AccessKeyInfo;
    status: string;
    authorization_number: string;
    authorized_at: string;
    issuer: {
        ruc: string;
        name: string;
        trade_name: string | null;
        address: string;
    };
    document: { number: string; issue_date: string | null };
    buyer: { name: string; identification: string; matches_user: boolean };
    items: {
        code: string;
        description: string;
        quantity: string;
        unit_price: string;
        discount: string;
        subtotal: string;
    }[];
    totals: {
        subtotal: string;
        discount: string;
        taxes: { label: string; base: string; value: string }[];
        tip: string;
        total: string;
        currency: string;
    };
    payments: { code: string; label: string; amount: string }[];
    suggested: {
        amount: string;
        spent_on: string | null;
        description: string;
        payment_method: string | null;
    };
};
