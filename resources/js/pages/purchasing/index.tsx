import { Errors } from '@/components/inventory-ui';
import { PageRecords, RecordTable } from '@/components/platform-table';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeading } from '@/components/workspace-ui';
import AppLayout from '@/layouts/app-layout';
import { SharedData } from '@/types';
import { PurchaseRecord, purchaseTitles } from '@/types/purchasing';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
export default function PurchaseIndex({
    section,
    records,
    filters,
}: {
    section: string;
    records: PageRecords<PurchaseRecord>;
    filters: { search: string; status: string; sort: string; supplier_id: string; purchase_order_id: string };
}) {
    const { workspace } = usePage<SharedData>().props;
    const can = (p: string) => workspace.permissions.includes(p);
    const create =
        section === 'suppliers'
            ? can('suppliers.manage')
            : section === 'orders'
              ? can('purchases.create') && can('products.view_cost')
              : section === 'receipts'
                ? can('receipts.create') && can('products.view_cost') && can('inventory.view_valuation') && can('purchases.view')
                : section === 'bills'
                  ? can('supplier-bills.create') && can('products.view_cost') && can('inventory.view_valuation') && can('purchases.view')
                  : section === 'payments' && can('supplier-payments.create');
    const form = useForm(filters);
    const states =
        section === 'suppliers'
            ? ['active', 'inactive']
            : section === 'orders'
              ? ['draft', 'confirmed', 'closed', 'cancelled']
              : section === 'payables'
                ? ['due', 'overdue']
                : section === 'receipts'
                  ? ['draft', 'posted']
                  : ['draft', 'posted', 'voided'];
    return (
        <AppLayout breadcrumbs={[{ title: purchaseTitles[section], href: route('purchasing.index', { section }) }]}>
            <Head title={purchaseTitles[section]} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-7">
                <PageHeading
                    eyebrow="Purchasing & suppliers"
                    title={purchaseTitles[section]}
                    description={
                        section === 'payments'
                            ? 'Manual payment records. No bank transfer or provider verification is performed.'
                            : section === 'payables'
                              ? 'Gross unpaid bills. Unallocated supplier credits are reported separately in supplier statements.'
                              : 'Company records within your authorized branch context.'
                    }
                    action={
                        create && (
                            <Button asChild>
                                <Link href={route('purchasing.create', { section })}>
                                    Add{' '}
                                    {section === 'suppliers'
                                        ? 'supplier'
                                        : section === 'orders'
                                          ? 'purchase order'
                                          : section === 'receipts'
                                            ? 'receipt'
                                            : section === 'bills'
                                              ? 'bill'
                                              : 'payment'}
                                </Link>
                            </Button>
                        )
                    }
                />
                <form
                    className="bg-card flex flex-wrap gap-3 rounded-xl border p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.get(route('purchasing.index', { section }), { preserveState: true });
                    }}
                >
                    <Input
                        aria-label="Search records"
                        placeholder="Search reference or supplier…"
                        className="sm:max-w-sm"
                        value={form.data.search}
                        onChange={(e) => form.setData('search', e.target.value)}
                    />
                    <select
                        aria-label="Filter status"
                        className="bg-card rounded border p-2 text-sm"
                        value={form.data.status}
                        onChange={(e) => form.setData('status', e.target.value)}
                    >
                        <option value="">All statuses</option>
                        {states.map((s) => (
                            <option key={s}>{s}</option>
                        ))}
                    </select>
                    <select
                        aria-label="Sort records"
                        className="bg-card rounded border p-2 text-sm"
                        value={form.data.sort}
                        onChange={(e) => form.setData('sort', e.target.value)}
                    >
                        <option value="newest">Newest first</option>
                        <option value="oldest">Oldest first</option>
                    </select>
                    <Button variant="outline" disabled={form.processing}>
                        {form.processing ? 'Loading…' : 'Apply'}
                    </Button>
                    <Errors errors={form.errors} />
                </form>
                <RecordTable
                    records={records}
                    emptyMessage="No matching records. Create a record or adjust your filters."
                    columns={[
                        {
                            title: section === 'suppliers' ? 'Supplier' : 'Reference',
                            render: (r) => (
                                <Link
                                    className="text-primary font-semibold hover:underline"
                                    href={route('purchasing.show', { section: section === 'payables' ? 'bills' : section, id: r.id })}
                                >
                                    {r.name ?? r.reference}
                                    <p className="text-muted-foreground mt-1 text-xs">{r.code ?? r.supplier_name}</p>
                                </Link>
                            ),
                        },
                        {
                            title: 'State',
                            render: (r) => (
                                <Badge variant="secondary">
                                    {r.is_active !== undefined ? (r.is_active ? 'Active' : 'Inactive') : r.reversed_at ? 'Reversed' : r.state}
                                </Badge>
                            ),
                        },
                        ...(section === 'orders'
                            ? [
                                  {
                                      title: 'Receiving progress',
                                      render: (r: PurchaseRecord) => (
                                          <div className="text-xs">
                                              <p>{r.progress}</p>
                                              <p className="mt-1 font-mono">
                                                  {r.completed_lines} / {r.line_count} lines complete
                                              </p>
                                          </div>
                                      ),
                                  },
                              ]
                            : []),
                        {
                            title: 'Date / contact',
                            render: (r) => r.invoice_date ?? r.payment_date ?? r.order_date ?? r.effective_date ?? r.phone ?? r.email ?? '—',
                        },
                        {
                            title: 'Tax-exclusive total / payment',
                            render: (r) =>
                                r.total !== undefined || r.amount !== undefined ? (
                                    <span className="font-mono text-xs">
                                        {r.currency ?? workspace.company?.currency} {r.total ?? r.amount}
                                    </span>
                                ) : (
                                    '—'
                                ),
                        },
                        ...(section === 'bills' || section === 'payables'
                            ? [
                                  {
                                      title: 'Outstanding / due',
                                      render: (r: PurchaseRecord) => (
                                          <div className="text-xs">
                                              <p className="font-mono">{r.outstanding}</p>
                                              <p className={r.overdue ? 'text-destructive mt-1' : 'text-muted-foreground mt-1'}>
                                                  {r.due_date}
                                                  {r.overdue ? ' · Overdue' : ''}
                                              </p>
                                          </div>
                                      ),
                                  },
                              ]
                            : []),
                        ...(section === 'payments'
                            ? [
                                  {
                                      title: 'Allocated / unallocated credit',
                                      render: (r: PurchaseRecord) => (
                                          <div className="font-mono text-xs">
                                              {r.allocated} / {r.unallocated_credit}
                                          </div>
                                      ),
                                  },
                              ]
                            : []),
                    ]}
                />
                <p className="text-muted-foreground text-xs">
                    Ordered goods, received quantities, supplier bills and manual payments are separate records. No tax, profit or full-accounting
                    report is implied.
                </p>
            </div>
        </AppLayout>
    );
}
