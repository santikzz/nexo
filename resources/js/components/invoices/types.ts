export interface InvoiceProject {
    uuid: string;
    name: string;
    currency: string;
}

export interface ProjectTask {
    uuid: string;
    ref: string;
    title: string;
}

export interface InvoicePayment {
    id: number;
    amount: string;
    paid_at: string;
    note: string | null;
}

export interface Invoice {
    id: number;
    uuid: string;
    ref: string;
    title: string;
    amount: string;
    paid_amount: string;
    status: string;
    issued_at: string;
    description: string | null;
    notes: string | null;
    task_refs: string[];
    payments: InvoicePayment[];
    created_at: string;
}
