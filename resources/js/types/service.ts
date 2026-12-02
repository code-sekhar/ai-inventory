import { PageRecords } from '@/components/platform-table';
export type Job = {
    id: number;
    reference: string;
    branch_id: number;
    location_id: number;
    customer_id: number;
    device_id: number;
    parent_id: number | null;
    invoice_id?: number | null;
    version: number;
    status: string;
    technician_id: number | null;
    technician_name: string | null;
    complaint: string;
    condition: string;
    accessories: string;
    customer_supplied_parts: string | null;
    acknowledgement: string;
    expected_date: string | null;
    customer: string;
    device: string;
    qc: { passed: boolean; reason: string } | null;
    delivery: { acknowledged_by?: string; accessories?: string } | null;
    warranty_start: string | null;
    warranty_days: number;
    warranty_terms: string | null;
    current_estimate_id: number | null;
};
export type EstimateLine = {
    product_id: number;
    kind: string;
    product_type?: string;
    name?: string;
    quantity: string;
    unit_price?: string;
    amount?: string;
};
export type Estimate = {
    id: number;
    version: number;
    lines: EstimateLine[];
    total?: string;
    currency?: string;
    approval: { approved: boolean; channel: string; customer_name: string } | null;
};
export type Reservation = {
    id: number;
    product_id: number;
    serial_id: number | null;
    serial_number: string | null;
    quantity: string;
    remaining: string;
    state: string;
};
export type Consumption = {
    id: number;
    product_id: number;
    quantity: string;
    returned_quantity: string;
    installed: boolean;
    document_id: number;
    serials: { id: number; number: string }[];
    value?: string;
    returned_value?: string;
};
export type Deposit = { id: number; collection_id: number; amount: string; remaining: string; allocated: string; released: string };
export type History = { id: number; action: string; reason: string; visibility: string; actor_name: string; created_at: string };
export type JobOptions = {
    sessions: { id: number; branch_id: number; cashier_name: string }[];
    locations: { id: number; name: string; branch_id: number }[];
    technicians: { id: number; name: string }[];
};
export type JobPage = PageRecords<Job>;
export type JobDetail = {
    reworks: JobPage;
    job: Job;
    events: PageRecords<History>;
    estimates: PageRecords<Estimate>;
    reservations: PageRecords<Reservation>;
    consumptions: PageRecords<Consumption>;
    deposits: PageRecords<Deposit> | null;
    invoice: { id: number; reference: string; total: string; collected_amount: string; outstanding: string } | null;
    photos: { id: number; url: string; mime: string; size: number }[];
    options: JobOptions;
};
export const jobStatuses = [
    'Received',
    'Diagnosing',
    'Awaiting Approval',
    'Awaiting Parts',
    'In Progress',
    'Quality Check',
    'Ready for Collection',
    'Delivered',
    'Cancelled',
];
