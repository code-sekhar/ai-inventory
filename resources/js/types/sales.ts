import { PageRecords } from '@/components/platform-table';
export type SaleLine = {
    id: number;
    product_id: number;
    name: string;
    sku: string;
    product_type: string;
    unit_code: string;
    quantity: string;
    unit_price: string;
    gross: string;
    line_discount: string;
    order_discount: string;
    net: string;
    returned_quantity: string;
    returned_credit: string;
    serials: { id: number; number: string }[];
};
export type SaleRecord = {
    service_job_id?: number | null;
    id: number;
    code?: string;
    name?: string;
    phone?: string;
    email?: string;
    address?: string;
    is_active?: boolean;
    branch_id?: number;
    register_id?: number;
    cashier_name?: string;
    state?: string;
    reference?: string;
    currency?: string;
    total?: string;
    amount?: string;
    method?: string;
    outstanding?: string;
    collected_amount?: string;
    credited_amount?: string;
    gross?: string;
    line_discount?: string;
    order_discount?: string;
    unallocated_amount?: string;
    allocated_amount?: string;
    refunded_amount?: string;
    reversed_amount?: string;
    tendered?: string;
    change_amount?: string;
    receivable_applied?: string;
    refundable_amount?: string;
    opening_float?: string;
    expected_cash?: string;
    closing_count?: string;
    variance?: string;
    close_reason?: string;
    closed_by?: string;
    customer_id?: number;
    customer_snapshot?: { name: string; code: string } | null;
    sale_id?: number;
    return_id?: number;
    notes?: string;
    reason?: string;
    actor_name?: string;
    lines?: SaleLine[];
    version?: number;
    payload?: CartData;
    created_at?: string;
    closed_at?: string;
    posted_at?: string;
};
export type SaleOptions = {
    cashiers: { id: number; name: string }[];
    branches: { id: number; name: string }[];
    locations: { id: number; name: string; branch_id: number }[];
    sessions: { id: number; branch_id: number; cashier_name: string }[];
    registers: { id: number; name: string; branch_id: number }[];
};
export type CartLine = {
    product_id: number;
    quantity: string;
    unit_price: string;
    line_discount: string;
    serial_ids: number[];
    name?: string;
    type?: string;
};
export type CartData = { location_id: string; customer_id: string; order_discount: string; notes: string; lines: CartLine[] };
export type Allocation = { id: number; collection_id: number; sale_id: number; amount: string; reversed_amount: string; actor_name: string };
export type SalePage = PageRecords<SaleRecord>;
export const saleTitles: Record<string, string> = {
    customers: 'Customers',
    registers: 'Cash registers',
    sessions: 'Register sessions',
    invoices: 'Sales invoices',
    collections: 'Customer collections',
    returns: 'Return credits',
    refunds: 'Manual refunds',
    receivables: 'Unpaid invoices',
    reports: 'Sales & receivables report',
    carts: 'Held carts',
};
export const salePermission: Record<string, string> = {
    customers: 'customers.create',
    registers: 'registers.manage',
    sessions: 'registers.open',
    collections: 'collections.create',
    refunds: 'refunds.post',
};
