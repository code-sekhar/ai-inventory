import { Button } from '@/components/ui/button';
import { SharedData } from '@/types';
import { PurchaseRecord } from '@/types/purchasing';
import { JobDetail } from '@/types/service';
import { Link, usePage } from '@inertiajs/react';
import { CheckCircle2, Circle, LockKeyhole } from 'lucide-react';

type Step = { label: string; state: 'complete' | 'current' | 'blocked'; help: string };
export function WorkflowTimeline({ steps }: { steps: Step[] }) {
    return (
        <ol aria-label="Workflow progress" className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            {steps.map((s) => (
                <li key={s.label} className="flex gap-2 rounded-lg border p-3">
                    {s.state === 'complete' ? (
                        <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-600" />
                    ) : s.state === 'blocked' ? (
                        <LockKeyhole className="text-muted-foreground mt-0.5 size-4 shrink-0" />
                    ) : (
                        <Circle className="text-primary mt-0.5 size-4 shrink-0" />
                    )}
                    <div>
                        <p className="text-xs font-semibold">
                            {s.label} · {s.state === 'complete' ? 'Done' : s.state === 'current' ? 'Next' : 'Waiting'}
                        </p>
                        <p className="text-muted-foreground mt-1 text-xs">{s.help}</p>
                    </div>
                </li>
            ))}
        </ol>
    );
}
export function OperationalGuide() {
    const page = usePage<SharedData>();
    const can = (p: string) => page.props.workspace.permissions.includes(p);
    const props = page.props as SharedData & {
        section?: string;
        record?: PurchaseRecord;
        document?: PurchaseRecord;
        job?: JobDetail['job'];
        estimates?: JobDetail['estimates'];
        invoice?: JobDetail['invoice'];
        options?: { locations?: unknown[]; sessions?: unknown[]; categories?: unknown[]; registers?: unknown[]; units?: unknown[] };
        records?: { total: number };
    };
    const component = page.component;
    let text = '';
    const links: { label: string; href: string }[] = [];
    let steps: Step[] = [];
    let action: { label: string; title: string; status?: string } | null = null;
    const link = (label: string, permission: string, href: string) => {
        const allowed =
            can(permission) &&
            (permission !== 'products.create' || can('products.view')) &&
            (permission !== 'inventory.opening.create' || (can('inventory.view') && can('products.view_cost') && can('inventory.view_valuation')));
        if (allowed) links.push({ label, href });
    };
    if (component === 'catalog/products') {
        text =
            props.records?.total === 0
                ? 'Add your first product or service. A unique SKU and base unit help identify it at the counter.'
                : 'Keep your products and services here. Open an item to review its balances and history.';
        link('Add your first product', 'products.create', route('products.create'));
    }
    if (component === 'catalog/product-form') {
        text =
            'SKU is your own unique item code (for example USB-C-1M). Base-unit precision controls fractional quantities. Serial items use whole units; services never hold stock. Receipt-cost suggestion is a default for future receipts, not current inventory value.';
        link('Set up units', 'catalog.units.manage', route('catalog.index', { section: 'units' }));
        link('Set up categories', 'catalog.categories.manage', route('catalog.index', { section: 'categories' }));
    }
    if (component === 'inventory/index' && ['overview', 'documents', 'low-stock'].includes(props.section ?? 'overview')) {
        text =
            'Opening stock is for goods already on hand at initial setup. Receive new supplier purchases through Purchasing instead. Reservations reduce available stock but do not change on-hand or value.';
        link('Enter opening stock', 'inventory.opening.create', route('inventory.documents.create', { kind: 'opening' }));
        if (can('inventory.view')) link('Receive a purchase', 'receipts.create', route('purchasing.index', { section: 'orders' }));
    }
    if (component === 'inventory/document-form') {
        text =
            'Save a draft, review quantities and actual receipt costs, then confirm the stock update. Serial quantities must match explicit serial numbers. Posted history cannot be edited.';
        link('Review products', 'products.view', route('products.index'));
    }
    if (component === 'purchasing/index' || component === 'purchasing/form') {
        text =
            (
                {
                    suppliers: 'Add a supplier before an order. Deactivate suppliers you no longer use; retain their history.',
                    orders: 'Save and edit a draft first. Confirming freezes commercial lines; receiving and paying remain separate.',
                    receipts:
                        'Start from a confirmed order. Receive only quantities actually delivered and record actual costs/serials. Saving a receipt draft does not change stock.',
                    bills: 'A bill records supplier debt, not stock or payment. Allocate received quantities; bill prices must match their receipt valuation costs.',
                    payments:
                        'Record a manual payment independently of receiving. Allocate it to bills; any remainder stays as an advance. No external transfer is initiated.',
                    payables: 'Gross unpaid bills and unallocated supplier credits remain separate. Open a supplier statement to review them.',
                } as Record<string, string>
            )[props.section ?? ''] ?? '';
        if (props.section === 'orders') {
            link('Add supplier', 'suppliers.manage', route('purchasing.create', { section: 'suppliers' }));
            link('Add stock product', 'products.create', route('products.create'));
        }
        if (props.section === 'receipts')
            link('Find confirmed orders', 'purchases.view', route('purchasing.index', { section: 'orders', status: 'confirmed' }));
    }
    if ((component === 'sales/index' || component === 'sales/form') && props.section === 'sessions') {
        text =
            'Cash sessions keep opening float, cash receipts/refunds and counted closing cash together. Electronic payments are excluded. A session is only needed for cash.';
        if (component === 'sales/form' && !props.options?.registers?.length)
            text += ' No active register is available in your branch access. Ask your Owner to create one, then return here.';
        if (can('registers.view')) link('Set up a cash register', 'registers.manage', route('sales.create', { section: 'registers' }));
        if (component === 'sales/index' && can('registers.view'))
            link('Open cash session', 'registers.open', route('sales.create', { section: 'sessions' }));
    }
    if (component === 'sales/pos') {
        text =
            'Choose a stock location and search by SKU, barcode or name. Held carts do not reserve stock. Review the server-calculated total before checkout. Cash needs your authorized open register session; electronic payment records do not.';
        link('Open / review cash session', 'registers.view', route('sales.index', { section: 'sessions' }));
        link('Add product or service', 'products.create', route('products.create'));
    }
    if (component === 'sales/form' && ['collections', 'refunds'].includes(props.section ?? '')) {
        text =
            props.section === 'collections'
                ? 'Record money received, then allocate all or part to an invoice. An unallocated amount stays customer credit. Cash tendered minus applied cash is change, not credit.'
                : 'A refund records money returned separately from a return credit. Available refundable credit is checked on the server; cash refunds need an open session.';
        link('Review invoices', 'sales.view', route('sales.index', { section: 'invoices' }));
        link('Register sessions', 'registers.view', route('sales.index', { section: 'sessions' }));
    }
    if (component === 'service/intake') {
        text =
            'Choose a named customer and an active location. Record their device separately from shop stock, including accessories and condition. Photos can be attached privately after saving. Never enter device passwords or PINs.';
        link('Add customer', 'customers.create', route('sales.create', { section: 'customers' }));
        link('Review locations', 'locations.manage', route('workspace.index', { section: 'locations' }));
    }
    if (component === 'purchasing/detail' && props.section === 'orders' && props.record) {
        const r = props.record;
        const terminal = ['closed', 'cancelled'].includes(r.state ?? '');
        const received = r.progress === 'Fully received';
        text =
            r.state === 'draft'
                ? 'Review quantities, supplier and destination, then confirm the order. Drafts remain editable.'
                : terminal
                  ? 'This order is closed. Existing receipts, bills and allocations retain their own correction rules.'
                  : received
                    ? 'All ordered quantities have been received. Review supplier bills and payments separately.'
                    : 'The order is confirmed. Receive only the goods that arrived; the remaining quantities stay open.';
        steps = [
            { label: 'Draft', state: r.state === 'draft' ? 'current' : 'complete', help: 'Editable before confirmation.' },
            { label: 'Confirm', state: r.confirmed_at ? 'complete' : 'blocked', help: 'Commercial lines become fixed.' },
            {
                label: 'Receive goods',
                state: received ? 'complete' : r.state === 'confirmed' ? 'current' : 'blocked',
                help: terminal && !received ? 'Remaining quantities closed.' : (r.progress ?? 'Awaiting confirmation.'),
            },
        ];
        if (
            r.state === 'confirmed' &&
            !received &&
            can('inventory.view') &&
            can('receipts.create') &&
            can('products.view_cost') &&
            can('inventory.view_valuation')
        )
            links.push({ label: 'Receive goods', href: route('purchasing.create', { section: 'receipts', purchase_order_id: r.id }) });
        if (r.state === 'confirmed' && r.progress !== 'Not received')
            link('Review bills for this order', 'supplier-bills.view', route('purchasing.index', { section: 'bills', purchase_order_id: r.id }));
    }
    const receipt = props.document ?? (props.section === 'receipts' ? props.record : undefined);
    if (
        receipt?.kind === 'purchase' &&
        receipt.state === 'posted' &&
        !receipt.reversed_at &&
        can('supplier-bills.create') &&
        can('supplier-bills.view')
    ) {
        text =
            'Goods are in stock. Supplier billing and payment are still separate operations; only unbilled, unreversed received quantities can be billed.';
        links.push({
            label: 'Review / create supplier bill',
            href: route('purchasing.index', { section: 'bills', purchase_order_id: receipt.purchase_order_id }),
        });
    }
    if (component === 'service/detail' && props.job) {
        const j = props.job;
        const terminal = ['Delivered', 'Cancelled'].includes(j.status);
        const estimate = props.estimates?.data.find((e) => e.id === j.current_estimate_id);
        const approved = estimate?.approval?.approved;
        const qc = j.qc?.passed;
        steps = [
            { label: 'Device intake', state: 'complete', help: 'Original intake snapshot retained.' },
            {
                label: 'Agree scope',
                state: approved ? 'complete' : terminal ? 'blocked' : 'current',
                help: approved ? 'Approved version frozen.' : 'Create an estimate and record a customer decision.',
            },
            {
                label: 'Repair & quality check',
                state: qc ? 'complete' : approved && !terminal ? 'current' : 'blocked',
                help: qc ? 'Quality checks passed.' : 'Consume approved parts once; complete QC.',
            },
        ];
        if (can('service.finance.view'))
            steps.push({
                label: 'Invoice & settlement',
                state: props.invoice && props.invoice.outstanding === '0.00' ? 'complete' : qc && !terminal ? 'current' : 'blocked',
                help: props.invoice ? `Invoice outstanding: ${props.invoice.outstanding}` : 'Final invoice requires passing QC.',
            });
        steps.push({
            label: 'Delivery',
            state: j.status === 'Delivered' ? 'complete' : j.status === 'Ready for Collection' ? 'current' : 'blocked',
            help: terminal ? j.status : 'Invoice, settlement and acknowledgement required.',
        });
        if (props.invoice && props.invoice.outstanding !== '0.00' && can('collections.create') && can('collections.view'))
            links.push({ label: 'Collect remaining balance', href: route('sales.create', { section: 'collections' }) });
        text = terminal
            ? `${j.status}. Original history remains. Rework creates a linked job; warranty does not grant free parts or charges.`
            : 'Follow the next step below. Every approval, stock or financial action retains its own confirmation and history.';
        if (!terminal) {
            if (j.status === 'Received' && !j.technician_id && can('service.assign'))
                action = { label: 'Assign technician', title: 'Assign / reassign technician' };
            else if (j.status === 'Received' && can('service.transition'))
                action = { label: 'Begin diagnosis', title: 'Update workflow status', status: 'Diagnosing' };
            else if ((!estimate || estimate.approval?.approved === false) && can('service.estimates'))
                action = { label: 'Create estimate', title: 'Create new estimate version' };
            else if (estimate && !estimate.approval && can('service.approval'))
                action = { label: 'Record customer approval', title: 'Record customer approval / rejection' };
            else if (approved && ['Awaiting Parts', 'Diagnosing'].includes(j.status) && can('service.transition'))
                action = { label: 'Start repair', title: 'Update workflow status', status: 'In Progress' };
            else if (approved && j.status === 'In Progress' && can('service.transition'))
                action = { label: 'Send to quality check', title: 'Update workflow status', status: 'Quality Check' };
            else if (approved && j.status === 'Quality Check' && !qc && can('service.qc'))
                action = { label: 'Complete quality check', title: 'Record quality check' };
            else if (qc && !props.invoice && can('service.invoice'))
                action = { label: 'Create final invoice', title: 'Post final approved service invoice' };
            else if (qc && props.invoice && j.status === 'Quality Check' && can('service.transition'))
                action = { label: 'Mark ready for collection', title: 'Update workflow status', status: 'Ready for Collection' };
            else if (j.status === 'Ready for Collection' && can('service.deliver'))
                action = { label: 'Deliver device', title: 'Record delivery acknowledgement' };
        }
    }
    if (!text) return null;
    return (
        <section aria-label="Screen guidance" className="bg-card mx-4 mt-4 grid gap-4 rounded-xl border p-4 md:mx-7">
            <p className="text-muted-foreground text-sm leading-relaxed">{text}</p>
            {!!steps.length && <WorkflowTimeline steps={steps} />}
            <div className="flex flex-wrap gap-2">
                {links.map((l) => (
                    <Button key={l.label} asChild size="sm" variant="outline">
                        <Link href={l.href}>{l.label}</Link>
                    </Button>
                ))}
                {action && (
                    <Button
                        size="sm"
                        onClick={() => {
                            const d = [...document.querySelectorAll('details')].find(
                                (d) => d.querySelector('summary')?.textContent?.trim() === action?.title,
                            );
                            if (d) {
                                d.open = true;
                                if (action?.status) {
                                    const select = d.querySelector('select');
                                    if (select) {
                                        select.value = action.status;
                                        select.dispatchEvent(new Event('change', { bubbles: true }));
                                    }
                                }
                                d.scrollIntoView({ behavior: 'smooth', block: 'center' });
                                (d.querySelector('input,textarea,select') as HTMLElement)?.focus();
                            }
                        }}
                    >
                        {action.label}
                    </Button>
                )}
            </div>
        </section>
    );
}
