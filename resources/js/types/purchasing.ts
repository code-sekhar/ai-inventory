export type PurchaseLine = {
    id: number;
    product_id?: number;
    product_name?: string;
    product_type?: string;
    sku?: string;
    unit_code?: string;
    label?: string;
    name?: string;
    quantity: string;
    received_quantity?: string;
    remaining_quantity?: string;
    unit_cost?: string;
    amount?: string;
    value_change?: string;
    receipt_portion_id?: number;
    serials?: { number: string; cost?: string }[];
};
export type Allocation = {
    id: number;
    supplier_bill_id: number;
    supplier_payment_id: number;
    amount: string;
    actor_name: string;
    reversed_at: string | null;
    reversal_reason: string | null;
};
export type PurchaseRecord = {
    id: number;
    name?: string;
    code?: string;
    contact_person?: string;
    email?: string;
    phone?: string;
    address?: string;
    tax_identifier?: string;
    payment_terms?: string;
    is_active?: boolean;
    supplier_id?: number;
    branch_id?: number;
    location_id?: number;
    purchase_order_id?: number;
    reference?: string;
    supplier_name?: string;
    state?: string;
    kind?: string;
    currency?: string;
    total?: string;
    amount?: string;
    allocated?: string;
    unallocated_credit?: string;
    outstanding?: string;
    confirmed_at?: string | null;
    order_date?: string;
    expected_date?: string;
    invoice_date?: string;
    due_date?: string;
    payment_date?: string;
    effective_date?: string;
    method?: string;
    notes?: string;
    reason?: string;
    close_reason?: string;
    void_reason?: string;
    actor_name?: string;
    ordered_quantity?: string;
    received_quantity?: string;
    remaining_quantity?: string;
    progress?: string;
    version?: number;
    edit_token?: string;
    line_count?: number;
    completed_lines?: number;
    reversed_at?: string;
    reversal_id?: number;
    value_change?: string;
    display_value_change?: string;
    can_post?: boolean;
    can_reverse?: boolean;
    supplier_snapshot?: Record<string, string | null>;
    lines?: PurchaseLine[];
    allocations?: Allocation[];
    overdue?: boolean;
};
export type PurchaseOption = {
    id: number;
    name?: string;
    code?: string;
    reference?: string;
    supplier_name?: string;
    sku?: string;
    type?: string;
    branch_id?: number;
    label?: string;
    unit_cost?: string;
    remaining_quantity?: string;
    serial_number?: string;
};
export type PurchaseOptions = {
    suppliers?: PurchaseOption[];
    branches?: PurchaseOption[];
    locations?: PurchaseOption[];
    products?: PurchaseOption[];
    orders?: PurchaseOption[];
    portions?: PurchaseOption[];
    order?: PurchaseRecord;
};
export type Statement = {
    bills: PurchaseRecord[];
    payments: PurchaseRecord[];
    gross_unpaid: string;
    unallocated_credits: string;
    posted_bills: string;
    recorded_payments: string;
    active_allocations: string;
    history_limit: number;
};
export const purchaseTitles: Record<string, string> = {
    suppliers: 'Suppliers',
    orders: 'Purchase orders',
    receipts: 'Goods receipts',
    bills: 'Supplier bills',
    payments: 'Supplier payments',
    payables: 'Unpaid supplier bills',
};
