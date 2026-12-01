import { Errors } from '@/components/inventory-ui';
import { RecordTable } from '@/components/platform-table';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Field, PageHeading } from '@/components/workspace-ui';
import AppLayout from '@/layouts/app-layout';
import DocumentDetails from '@/pages/inventory/document';
import { SharedData } from '@/types';
import { DocumentData } from '@/types/inventory';
import { Allocation, PurchaseRecord, Statement, purchaseTitles } from '@/types/purchasing';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
function page<T>(rows: T[]) {
    return {
        data: rows,
        total: rows.length,
        from: rows.length ? 1 : null,
        to: rows.length || null,
        current_page: 1,
        last_page: 1,
        prev_page_url: null,
        next_page_url: null,
    };
}
function Action({ section, id, action, label, reason = false }: { section: string; id: number; action: string; label: string; reason?: boolean }) {
    const [open, setOpen] = useState(false);
    const [key] = useState(() => crypto.randomUUID());
    const form = useForm({ reason: '', request_key: key });
    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">{label}</Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{label}?</DialogTitle>
                    <DialogDescription>
                        {action === 'confirm'
                            ? 'Confirmation freezes supplier, destination and commercial lines. Receipts and bills remain separate operations.'
                            : action === 'post'
                              ? 'Posting commits this record atomically. Corrections preserve its original history.'
                              : 'This action is recorded with its reason. Dependent stock, bills or payment allocations may need to be reversed first.'}
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(route('purchasing.action', { section, id, action }), { onSuccess: () => setOpen(false) });
                    }}
                >
                    {reason && (
                        <Field name={`reason-${id}`} label="Reason" error={form.errors.reason}>
                            <textarea
                                id={`reason-${id}`}
                                required
                                maxLength={1000}
                                className="bg-card min-h-24 rounded border p-3 text-sm"
                                value={form.data.reason}
                                onChange={(e) => form.setData('reason', e.target.value)}
                            />
                        </Field>
                    )}
                    <Errors errors={form.errors} />
                    <Button disabled={form.processing}>
                        {form.processing
                            ? 'Working…'
                            : (
                                  {
                                      confirm: 'Confirm order',
                                      post: 'Confirm posting',
                                      close: 'Confirm closure',
                                      cancel: 'Confirm cancellation',
                                      void: 'Confirm void',
                                      reverse: 'Confirm reversal',
                                  } as Record<string, string>
                              )[action]}
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}
function History({ title, section, rows }: { title: string; section: string; rows: PurchaseRecord[] }) {
    return (
        <section className="grid gap-3">
            <h2 className="text-base font-semibold">{title}</h2>
            <RecordTable
                records={page(rows)}
                emptyMessage="No records in this branch context."
                columns={[
                    {
                        title: 'Reference',
                        render: (r) => (
                            <Link className="text-primary underline" href={route('purchasing.show', { section, id: r.id })}>
                                {r.reference}
                            </Link>
                        ),
                    },
                    { title: 'State', render: (r) => (r.reversed_at ? 'Reversed' : r.state) },
                    { title: 'Progress / amount', render: (r) => r.progress ?? r.total ?? r.amount ?? '—' },
                    { title: 'Outstanding / credit', render: (r) => r.outstanding ?? r.unallocated_credit ?? '—' },
                ]}
            />
        </section>
    );
}
function AllocationForm({ payment, bills }: { payment: PurchaseRecord; bills: PurchaseRecord[] }) {
    const [key] = useState(() => crypto.randomUUID());
    const form = useForm({ request_key: key, supplier_bill_id: '', amount: '' });
    return (
        <form
            className="bg-card grid grid-cols-1 gap-4 rounded-xl border p-5 sm:grid-cols-2"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(route('purchasing.action', { section: 'payments', id: payment.id, action: 'allocate' }), {
                    preserveScroll: true,
                    onSuccess: () => {
                        form.reset('amount', 'supplier_bill_id');
                        form.setData('request_key', crypto.randomUUID());
                    },
                });
            }}
        >
            <h2 className="text-base font-semibold sm:col-span-2">Allocate manual payment</h2>
            <p className="text-muted-foreground text-xs sm:col-span-2">
                Unallocated credit: {payment.unallocated_credit}. Only posted bills for this supplier/branch/currency can be allocated.
            </p>
            <Field name="supplier_bill_id" label="Supplier bill" error={form.errors.supplier_bill_id}>
                <select
                    id="supplier_bill_id"
                    required
                    className="bg-card h-10 w-full min-w-0 rounded border px-3 text-sm"
                    value={form.data.supplier_bill_id}
                    onChange={(e) => form.setData('supplier_bill_id', e.target.value)}
                >
                    <option value="">Choose a bill…</option>
                    {bills.map((b) => (
                        <option key={b.id} value={b.id}>
                            {b.reference} · Outstanding {b.outstanding}
                        </option>
                    ))}
                </select>
            </Field>
            <Field name="allocation_amount" label="Allocation amount" error={form.errors.amount}>
                <Input
                    id="allocation_amount"
                    required
                    inputMode="decimal"
                    value={form.data.amount}
                    onChange={(e) => form.setData('amount', e.target.value)}
                />
            </Field>
            <Errors errors={form.errors} />
            <Button disabled={form.processing || !bills.length} className="justify-self-end sm:col-span-2">
                {form.processing ? 'Allocating…' : 'Allocate payment'}
            </Button>
        </form>
    );
}
export default function PurchaseDetail({
    section,
    record: r,
    related,
}: {
    section: string;
    record: PurchaseRecord;
    related: { orders?: PurchaseRecord[]; receipts?: PurchaseRecord[]; bills?: PurchaseRecord[]; statement?: Statement };
}) {
    const { workspace } = usePage<SharedData>().props;
    const can = (p: string) => workspace.permissions.includes(p);
    if (section === 'receipts') return <DocumentDetails document={r as unknown as DocumentData} />;
    const title = r.name ?? r.reference ?? purchaseTitles[section];
    const actions = (
        <div className="flex flex-wrap gap-2">
            {section === 'suppliers' && can('suppliers.manage') && (
                <Button asChild>
                    <Link href={route('purchasing.edit', { section, id: r.id })}>Edit supplier</Link>
                </Button>
            )}
            {section === 'orders' && (
                <>
                    {r.state === 'draft' && can('purchases.update') && can('products.view_cost') && (
                        <Button asChild>
                            <Link href={route('purchasing.edit', { section, id: r.id })}>Edit draft</Link>
                        </Button>
                    )}
                    {r.state === 'draft' && can('purchases.confirm') && can('products.view_cost') && (
                        <Action section={section} id={r.id} action="confirm" label="Confirm order" />
                    )}
                    {r.state === 'confirmed' &&
                        can('receipts.create') &&
                        can('inventory.view') &&
                        can('products.view_cost') &&
                        can('inventory.view_valuation') && (
                            <Button asChild>
                                <Link href={route('purchasing.create', { section: 'receipts', purchase_order_id: r.id })}>Receive goods</Link>
                            </Button>
                        )}
                    {['confirmed', 'closed'].includes(r.state ?? '') &&
                        can('supplier-bills.create') &&
                        can('supplier-bills.view') &&
                        can('products.view_cost') &&
                        can('inventory.view_valuation') && (
                            <Button asChild variant="outline">
                                <Link href={route('purchasing.create', { section: 'bills', purchase_order_id: r.id })}>Create supplier bill</Link>
                            </Button>
                        )}
                    {can('purchases.close') && ['draft', 'confirmed'].includes(r.state ?? '') && (
                        <>
                            <Action section={section} id={r.id} action="cancel" label="Cancel unreceived order" reason />
                            {r.state === 'confirmed' && (
                                <Action section={section} id={r.id} action="close" label="Close remaining quantities" reason />
                            )}
                        </>
                    )}
                </>
            )}
            {section === 'bills' &&
                r.state === 'draft' &&
                can('purchases.view') &&
                can('supplier-bills.create') &&
                can('products.view_cost') &&
                can('inventory.view_valuation') && (
                    <Button variant="outline" asChild>
                        <Link href={route('purchasing.edit', { section, id: r.id })}>Edit bill draft</Link>
                    </Button>
                )}
            {['bills', 'payments'].includes(section) && (
                <>
                    {r.state === 'draft' &&
                        can(section === 'bills' ? 'supplier-bills.post' : 'supplier-payments.post') &&
                        (section !== 'bills' || (can('products.view_cost') && can('inventory.view_valuation'))) && (
                            <Action
                                section={section}
                                id={r.id}
                                action="post"
                                label={section === 'bills' ? 'Post supplier bill' : 'Post manual payment'}
                            />
                        )}
                    {r.state === 'posted' && can(section === 'bills' ? 'supplier-bills.void' : 'supplier-payments.void') && (
                        <Action
                            section={section}
                            id={r.id}
                            action="void"
                            label={section === 'bills' ? 'Void supplier bill' : 'Void manual payment'}
                            reason
                        />
                    )}
                </>
            )}
        </div>
    );
    return (
        <AppLayout
            breadcrumbs={[
                { title: purchaseTitles[section], href: route('purchasing.index', { section }) },
                { title, href: route('purchasing.show', { section, id: r.id }) },
            ]}
        >
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-7">
                <PageHeading
                    eyebrow={purchaseTitles[section]}
                    title={title}
                    description={r.supplier_name ?? r.code ?? 'Supplier company profile'}
                    action={actions}
                />
                <div className="bg-card flex flex-wrap gap-3 rounded-xl border p-5">
                    <Badge variant="secondary">{section === 'suppliers' ? (r.is_active ? 'Active' : 'Inactive') : r.state}</Badge>
                    {r.currency && <span className="text-muted-foreground text-sm">{r.currency}</span>}
                    {r.actor_name && <p className="text-sm">Recorded by {r.actor_name}</p>}
                    {r.purchase_order_id && can('purchases.view') && (
                        <Link
                            className="text-primary text-sm underline"
                            href={route('purchasing.show', { section: 'orders', id: r.purchase_order_id })}
                        >
                            Purchase order
                        </Link>
                    )}
                </div>
                {section === 'suppliers' && (
                    <>
                        <dl className="bg-card grid gap-5 rounded-xl border p-5 sm:grid-cols-2">
                            {(['contact_person', 'phone', 'email', 'address', 'tax_identifier', 'payment_terms'] as const).map((k) => (
                                <div key={k}>
                                    <dt className="text-muted-foreground text-xs capitalize">{k.replaceAll('_', ' ')}</dt>
                                    <dd className="mt-1 text-sm break-words">{r[k] || 'Not set'}</dd>
                                </div>
                            ))}
                        </dl>
                        {related.orders && (
                            <>
                                <History title="Recent purchase orders" section="orders" rows={related.orders} />
                                <Link
                                    className="text-primary text-sm underline"
                                    href={route('purchasing.index', { section: 'orders', supplier_id: r.id })}
                                >
                                    All purchase orders for this supplier
                                </Link>
                            </>
                        )}
                        {related.statement && (
                            <>
                                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                    {(
                                        [
                                            ['Gross unpaid bills', related.statement.gross_unpaid],
                                            ['Unallocated supplier credits', related.statement.unallocated_credits],
                                            ['Posted bills (not voided; tax-exclusive)', related.statement.posted_bills],
                                            ['Posted payments (not voided)', related.statement.recorded_payments],
                                            ['Active payment allocations', related.statement.active_allocations],
                                        ] as const
                                    ).map(([label, value]) => (
                                        <div key={label} className="bg-card rounded-xl border p-5">
                                            <p className="text-muted-foreground text-xs">{label}</p>
                                            <p className="mt-2 font-mono text-xl font-semibold">
                                                {workspace.company?.currency} {value}
                                            </p>
                                        </div>
                                    ))}
                                </div>
                                <p className="text-muted-foreground text-xs">
                                    Statement totals cover only this branch selection and authorized branches. History previews show the latest{' '}
                                    {related.statement.history_limit} records; full lists remain searchable.
                                </p>
                                <History title="Supplier bills" section="bills" rows={related.statement.bills} />
                                <Link
                                    className="text-primary text-sm underline"
                                    href={route('purchasing.index', { section: 'bills', supplier_id: r.id })}
                                >
                                    All supplier bills
                                </Link>
                                <History title="Manual supplier payments" section="payments" rows={related.statement.payments} />
                                <Link
                                    className="text-primary text-sm underline"
                                    href={route('purchasing.index', { section: 'payments', supplier_id: r.id })}
                                >
                                    All supplier payments
                                </Link>
                            </>
                        )}
                    </>
                )}
                {section === 'orders' && (
                    <>
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            {[
                                ['Order date', r.order_date],
                                ['Expected date', r.expected_date ?? 'Not set'],
                                ['Fully received lines', `${r.completed_lines} / ${r.line_count}`],
                                ['Remaining quantities', 'See individual line units below'],
                            ].map(([k, v]) => (
                                <div key={k} className="bg-card rounded-xl border p-5">
                                    <p className="text-muted-foreground text-xs">{k}</p>
                                    <p className="mt-2 text-sm font-semibold">{v}</p>
                                </div>
                            ))}
                        </div>
                        <p className="text-sm">
                            {r.progress} · Commercial quantities and prices freeze at confirmation. Closure stops further receiving.
                        </p>
                        {r.supplier_snapshot && (
                            <details className="bg-card rounded-xl border p-5 text-sm">
                                <summary>Supplier snapshot at order creation</summary>
                                <dl className="mt-3 grid gap-3 sm:grid-cols-2">
                                    {Object.entries(r.supplier_snapshot).map(([k, v]) => (
                                        <div key={k}>
                                            <dt className="text-muted-foreground text-xs capitalize">{k.replaceAll('_', ' ')}</dt>
                                            <dd>{v ?? 'Not set'}</dd>
                                        </div>
                                    ))}
                                </dl>
                            </details>
                        )}
                    </>
                )}
                {r.lines && (
                    <RecordTable
                        records={page(r.lines)}
                        emptyMessage="No lines."
                        columns={[
                            { title: 'Product / receipt portion', render: (l) => l.product_name ?? l.label ?? l.name ?? l.sku ?? 'Receipt portion' },
                            {
                                title: 'Quantity',
                                render: (l) => (
                                    <span className="font-mono text-xs">
                                        {l.quantity} {l.unit_code}
                                    </span>
                                ),
                            },
                            ...(section === 'orders'
                                ? [
                                      {
                                          title: 'Received / remaining',
                                          render: (l: NonNullable<PurchaseRecord['lines']>[number]) =>
                                              `${l.received_quantity} / ${l.remaining_quantity}`,
                                      },
                                  ]
                                : []),
                            ...(r.lines.some((l) => l.unit_cost !== undefined)
                                ? [
                                      {
                                          title: section === 'orders' ? 'Agreed unit price' : 'Receipt unit cost',
                                          render: (l: NonNullable<PurchaseRecord['lines']>[number]) => (
                                              <span className="font-mono text-xs">{l.unit_cost}</span>
                                          ),
                                      },
                                  ]
                                : []),
                            ...(r.lines.some((l) => l.amount !== undefined)
                                ? [
                                      {
                                          title: 'Tax-exclusive amount',
                                          render: (l: NonNullable<PurchaseRecord['lines']>[number]) => (
                                              <span className="font-mono text-xs">{l.amount}</span>
                                          ),
                                      },
                                  ]
                                : []),
                        ]}
                    />
                )}
                {(r.total !== undefined || section === 'payments') && (
                    <div className="bg-card grid gap-4 rounded-xl border p-5 sm:grid-cols-3">
                        <div>
                            <p className="text-muted-foreground text-xs">
                                {section === 'payments' ? 'Manual payment recorded' : 'Server-calculated tax-exclusive total'}
                            </p>
                            <p className="mt-2 font-mono text-xl font-semibold">
                                {r.currency} {r.total ?? r.amount}
                            </p>
                        </div>
                        {r.allocated !== undefined && (
                            <>
                                <div>
                                    <p className="text-muted-foreground text-xs">Allocated</p>
                                    <p className="mt-2 font-mono text-lg">{r.allocated}</p>
                                </div>
                                <div>
                                    <p className="text-muted-foreground text-xs">
                                        {section === 'payments' ? 'Unallocated supplier credit' : 'Bill outstanding'}
                                    </p>
                                    <p className="mt-2 font-mono text-lg">{r.unallocated_credit ?? r.outstanding}</p>
                                </div>
                            </>
                        )}
                    </div>
                )}
                {section === 'bills' && (
                    <p className="text-muted-foreground text-sm">
                        Invoice date {r.invoice_date} · Due {r.due_date}
                        {r.overdue ? ' · Overdue' : ''}.{' '}
                        {r.state === 'draft'
                            ? 'Draft amounts are a preview; posting revalidates remaining receipt quantities and rounding.'
                            : 'A supplier bill creates a payable, not a stock movement.'}
                    </p>
                )}
                {section === 'payments' && (
                    <p className="text-muted-foreground text-sm">
                        Payment date {r.payment_date} · Recorded method {r.method}. Manually recorded; no external transfer or provider verification
                        occurred.
                    </p>
                )}
                {r.notes && <p className="bg-card rounded-xl border p-5 text-sm whitespace-pre-wrap">{r.notes}</p>}
                {(r.close_reason || r.void_reason) && (
                    <p className="bg-card rounded-xl border p-5 text-sm">Reason: {r.close_reason ?? r.void_reason}</p>
                )}
                {section === 'orders' && (
                    <>
                        {related.receipts && (
                            <>
                                <History title="Recent receipts" section="receipts" rows={related.receipts} />
                                <Link
                                    className="text-primary text-sm underline"
                                    href={route('purchasing.index', { section: 'receipts', purchase_order_id: r.id })}
                                >
                                    All order receipts
                                </Link>
                            </>
                        )}
                        {related.bills && (
                            <>
                                <History title="Recent supplier bills" section="bills" rows={related.bills} />
                                <Link
                                    className="text-primary text-sm underline"
                                    href={route('purchasing.index', { section: 'bills', purchase_order_id: r.id })}
                                >
                                    All order bills
                                </Link>
                            </>
                        )}
                    </>
                )}
                {r.allocations && (
                    <section className="grid gap-3">
                        <h2 className="text-base font-semibold">Payment allocation history</h2>
                        <RecordTable
                            records={page(r.allocations)}
                            emptyMessage="No payment allocations."
                            columns={[
                                {
                                    title: 'Bill / payment',
                                    render: (a: Allocation) => (
                                        <div className="flex gap-2 text-sm">
                                            <Link
                                                className="text-primary underline"
                                                href={route('purchasing.show', { section: 'bills', id: a.supplier_bill_id })}
                                            >
                                                Bill #{a.supplier_bill_id}
                                            </Link>
                                            <Link
                                                className="text-primary underline"
                                                href={route('purchasing.show', { section: 'payments', id: a.supplier_payment_id })}
                                            >
                                                Payment #{a.supplier_payment_id}
                                            </Link>
                                        </div>
                                    ),
                                },
                                { title: 'Allocated amount', render: (a) => a.amount },
                                { title: 'State / reason', render: (a) => (a.reversed_at ? `Reversed · ${a.reversal_reason}` : 'Active') },
                                {
                                    title: 'Action',
                                    render: (a) =>
                                        !a.reversed_at && can('supplier-allocations.reverse') ? (
                                            <Action section="allocations" id={a.id} action="reverse" label="Reverse allocation" reason />
                                        ) : (
                                            '—'
                                        ),
                                },
                            ]}
                        />
                    </section>
                )}
                {section === 'payments' && r.state === 'posted' && can('supplier-allocations.create') && can('supplier-bills.view') && (
                    <AllocationForm payment={r} bills={related.bills ?? []} />
                )}
            </div>
        </AppLayout>
    );
}
