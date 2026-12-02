import { Errors } from '@/components/inventory-ui';
import { PageRecords, RecordTable } from '@/components/platform-table';
import { SaleLookup, SaleTable } from '@/components/sales-ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Field, PageHeading } from '@/components/workspace-ui';
import AppLayout from '@/layouts/app-layout';
import { SharedData } from '@/types';
import { Allocation, SaleOptions, SalePage, SaleRecord, saleTitles } from '@/types/sales';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ReactNode, useState } from 'react';
function Action({
    url,
    title,
    children,
    fields,
}: {
    url: string;
    title: string;
    children?: (data: Record<string, string>, set: (k: string, v: string) => void) => ReactNode;
    fields: Record<string, string>;
}) {
    const form = useForm<Record<string, string>>({ request_key: crypto.randomUUID(), ...fields });
    return (
        <form
            className="bg-card grid gap-3 rounded-xl border p-4"
            onSubmit={(e) => {
                e.preventDefault();
                if (window.confirm(`${title}? This action is recorded in history.`)) {
                    form.post(url, { preserveScroll: true, onSuccess: () => form.setData('request_key', crypto.randomUUID()) });
                }
            }}
        >
            <h3 className="font-semibold">{title}</h3>
            <Errors errors={form.errors} />
            {children?.(form.data, (k, v) => form.setData(k, v))}
            {Object.keys(fields)
                .filter((k) => !['sale_id', 'kind'].includes(k))
                .map((k) => (
                    <Field key={k} name={k} label={k.replaceAll('_', ' ')} error={form.errors[k]}>
                        <Input id={k} value={form.data[k]} onChange={(e) => form.setData(k, e.target.value)} />
                    </Field>
                ))}
            <Button className="w-fit" disabled={form.processing}>
                {form.processing ? 'Recording…' : title}
            </Button>
        </form>
    );
}
function ReturnForm({ record }: { record: SaleRecord }) {
    const f = useForm({
        request_key: crypto.randomUUID(),
        reason: '',
        lines: (record.lines ?? []).map((l) => ({
            sale_line_id: l.id,
            quantity: '',
            disposition: l.product_type === 'service' ? 'no_restock' : 'restock',
            serial_ids: [] as number[],
        })),
    });
    const [open, setOpen] = useState(false);
    return (
        <section className="bg-card rounded-xl border p-4">
            <Button variant="outline" onClick={() => setOpen(!open)}>
                Create original-sale return
            </Button>
            {open && (
                <form
                    className="mt-4 grid gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (window.confirm('Post immutable return credit? Refunds are recorded separately.')) {
                            f.transform((d) => ({ ...d, lines: d.lines.filter((l) => l.quantity !== '' && l.quantity !== '0') }));
                            f.post(route('sales.return', record.id), { preserveScroll: true });
                        }
                    }}
                >
                    <Errors errors={f.errors} />
                    <p className="text-muted-foreground text-sm">
                        Enter quantities only for returned lines. No-restock records a credit without adding sellable stock. Service credits never
                        move stock.
                    </p>
                    {record.lines?.map((line, i) => (
                        <div key={line.id} className="grid gap-3 rounded border p-3">
                            <p className="font-semibold">{line.name}</p>
                            <p className="text-muted-foreground text-xs">
                                Sold {line.quantity} · already returned {line.returned_quantity}
                            </p>
                            <Input
                                aria-label={`Return quantity ${line.name}`}
                                placeholder="Quantity to return"
                                value={f.data.lines[i].quantity}
                                onChange={(e) =>
                                    f.setData(
                                        'lines',
                                        f.data.lines.map((l, j) => (j === i ? { ...l, quantity: e.target.value } : l)),
                                    )
                                }
                            />
                            <select
                                aria-label={`Disposition ${line.name}`}
                                className="bg-card rounded border p-2"
                                value={f.data.lines[i].disposition}
                                onChange={(e) =>
                                    f.setData(
                                        'lines',
                                        f.data.lines.map((l, j) => (j === i ? { ...l, disposition: e.target.value } : l)),
                                    )
                                }
                            >
                                {line.product_type !== 'service' && <option value="restock">Sellable restock at original issued cost</option>}
                                <option value="no_restock">No restock / service credit</option>
                            </select>
                            {line.serials.map((s) => (
                                <label className="flex gap-2 text-sm" key={s.id}>
                                    <input
                                        type="checkbox"
                                        checked={f.data.lines[i].serial_ids.includes(s.id)}
                                        onChange={(e) =>
                                            f.setData(
                                                'lines',
                                                f.data.lines.map((l, j) =>
                                                    j === i
                                                        ? {
                                                              ...l,
                                                              serial_ids: e.target.checked
                                                                  ? [...l.serial_ids, s.id]
                                                                  : l.serial_ids.filter((id) => id !== s.id),
                                                          }
                                                        : l,
                                                ),
                                            )
                                        }
                                    />
                                    {s.number}
                                </label>
                            ))}
                        </div>
                    ))}
                    <Field name="return-reason" label="Return / disposition reason" error={f.errors.reason}>
                        <Input id="return-reason" value={f.data.reason} onChange={(e) => f.setData('reason', e.target.value)} />
                    </Field>
                    <Button disabled={f.processing}>{f.processing ? 'Posting…' : 'Post return credit'}</Button>
                </form>
            )}
        </section>
    );
}
export default function SaleDetail({
    section,
    record,
    options,
    allocations,
    history,
    statement,
    entries,
    returns,
}: {
    section: string;
    record: SaleRecord;
    options: SaleOptions;
    allocations?: PageRecords<Allocation> | null;
    history?: SalePage | null;
    statement?: Record<string, string> | null;
    entries?: PageRecords<{ id: number; kind: string; amount: string; reason: string; actor_name: string }>;
    returns?: SalePage | null;
}) {
    const { workspace } = usePage<SharedData>().props;
    const can = (p: string) => workspace.permissions.includes(p);
    const action = (sec: string, id: number, a: string) => route('sales.action', { section: sec, id, action: a });
    return (
        <AppLayout
            breadcrumbs={[
                { title: saleTitles[section], href: route('sales.index', { section }) },
                { title: record.reference ?? record.name ?? `#${record.id}`, href: route('sales.show', { section, id: record.id }) },
            ]}
        >
            <Head title={record.reference ?? record.name ?? saleTitles[section]} />
            <div className="flex min-w-0 flex-1 flex-col gap-5 p-4 md:p-7">
                <PageHeading
                    title={record.reference ?? record.name ?? `${saleTitles[section]} #${record.id}`}
                    description="Original posted history is retained. Financial amounts are tax-exclusive."
                    action={
                        ['customers', 'registers'].includes(section) && can(section === 'customers' ? 'customers.manage' : 'registers.manage') ? (
                            <Button asChild>
                                <Link href={route('sales.edit', { section, id: record.id })}>Edit profile</Link>
                            </Button>
                        ) : undefined
                    }
                />
                <div className="bg-card grid gap-4 rounded-xl border p-5 sm:grid-cols-2 lg:grid-cols-4">
                    {Object.entries(record)
                        .filter(
                            ([k, v]) =>
                                !['lines', 'customer_snapshot', 'company_snapshot', 'branch_snapshot', 'payload', 'id'].includes(k) &&
                                v !== null &&
                                v !== undefined &&
                                typeof v !== 'object',
                        )
                        .map(([k, v]) => (
                            <div key={k} className="min-w-0">
                                <p className="text-muted-foreground text-xs capitalize">{k.replaceAll('_', ' ')}</p>
                                <p className="mt-1 text-sm font-medium [overflow-wrap:anywhere]">{String(v)}</p>
                            </div>
                        ))}
                </div>
                {statement && (
                    <>
                        <h2 className="font-semibold">Customer statement · authorized branches</h2>
                        <div className="grid gap-3 sm:grid-cols-3">
                            {Object.entries(statement).map(([k, v]) => (
                                <div key={k} className="bg-card rounded-lg border p-4">
                                    <p className="text-muted-foreground text-xs">{k.replaceAll('_', ' ')}</p>
                                    <p className="mt-2 font-mono">{v}</p>
                                </div>
                            ))}
                        </div>
                        <p className="text-muted-foreground text-xs">
                            Gross unpaid invoices and unallocated credits are separate. They are not cash balance or profit.
                        </p>
                    </>
                )}
                {section === 'invoices' && (
                    <>
                        <div className="flex flex-wrap gap-2">
                            {can('sales.print') && (
                                <>
                                    <Button asChild variant="outline">
                                        <Link href={route('sales.print', { id: record.id })}>A4 invoice</Link>
                                    </Button>
                                    <Button asChild variant="outline">
                                        <Link href={route('sales.print', { id: record.id, format: 'thermal' })}>Thermal receipt</Link>
                                    </Button>
                                </>
                            )}
                            {can('collections.create') && record.customer_id && (
                                <Button asChild variant="outline">
                                    <Link href={route('sales.create', { section: 'collections' })}>Record collection</Link>
                                </Button>
                            )}
                        </div>
                        <RecordTable
                            records={{
                                data: record.lines ?? [],
                                current_page: 1,
                                last_page: 1,
                                total: record.lines?.length ?? 0,
                                from: 1,
                                to: record.lines?.length ?? 0,
                                prev_page_url: null,
                                next_page_url: null,
                            }}
                            emptyMessage="No lines."
                            columns={[
                                {
                                    title: 'Item',
                                    render: (l) => (
                                        <div>
                                            {l.name}
                                            <p className="text-xs">
                                                {l.sku} · {l.unit_code}
                                            </p>
                                            {l.serials.map((s) => (
                                                <p key={s.id} className="text-xs">
                                                    {s.number}
                                                </p>
                                            ))}
                                        </div>
                                    ),
                                },
                                { title: 'Quantity', render: (l) => l.quantity },
                                { title: 'Unit selling price', render: (l) => l.unit_price },
                                { title: 'Discounts', render: (l) => `${l.line_discount} + ${l.order_discount}` },
                                { title: 'Net amount', render: (l) => l.net },
                                { title: 'Returned', render: (l) => l.returned_quantity },
                            ]}
                        />
                        {record.service_job_id && (
                            <p className="text-muted-foreground text-sm">
                                Job-consumed parts were issued before invoicing. Generic POS returns are unavailable; service-aware corrections are
                                required.
                            </p>
                        )}
                        {!record.service_job_id && can('returns.post') && <ReturnForm record={record} />}
                    </>
                )}
                {section === 'returns' && can('refunds.post') && (
                    <Button asChild className="w-fit">
                        <Link href={route('sales.create', { section: 'refunds' })}>Record separate refund</Link>
                    </Button>
                )}
                {section === 'returns' && record.lines && (
                    <div className="bg-card rounded-xl border p-4">
                        <h2 className="font-semibold">Return dispositions</h2>
                        {record.lines.map((l) => (
                            <div className="mt-3 text-sm" key={l.id}>
                                {Object.entries(l)
                                    .filter(([k]) => k !== 'serials')
                                    .map(([k, v]) => (
                                        <p key={k}>
                                            {k.replaceAll('_', ' ')}: {String(v)}
                                        </p>
                                    ))}
                            </div>
                        ))}
                    </div>
                )}
                {section === 'collections' && record.state === 'posted' && (
                    <div className="grid gap-4 lg:grid-cols-2">
                        {can('collections.allocate') && can('sales.view') && (
                            <Action title="Allocate collection" url={action(section, record.id, 'allocate')} fields={{ sale_id: '', amount: '' }}>
                                {(data, set) => (
                                    <SaleLookup
                                        resource="invoices"
                                        value={data.sale_id}
                                        extra={{ branch_id: String(record.branch_id), customer_id: String(record.customer_id ?? '') }}
                                        onSelect={(r) => set('sale_id', String(r?.id ?? ''))}
                                    />
                                )}
                            </Action>
                        )}
                        {can('collections.reverse') && (
                            <Action title="Reverse unallocated collection" url={action(section, record.id, 'reverse')} fields={{ reason: '' }} />
                        )}
                    </div>
                )}
                {allocations && (
                    <section className="grid gap-3">
                        <h2 className="font-semibold">Collection allocations · immutable events</h2>
                        <RecordTable
                            records={allocations}
                            emptyMessage="No allocations."
                            columns={[
                                {
                                    title: 'Collection / invoice',
                                    render: (a) => (
                                        <span>
                                            Collection #{a.collection_id} → Invoice #{a.sale_id}
                                        </span>
                                    ),
                                },
                                { title: 'Original allocated', render: (a) => a.amount },
                                { title: 'Released', render: (a) => a.reversed_amount },
                            ]}
                        />
                        {can('collections.allocation.reverse') &&
                            can('collections.view') &&
                            allocations.data.map((a) => (
                                <details key={a.id} className="rounded border p-3">
                                    <summary className="cursor-pointer text-sm">Release allocation #{a.id}</summary>
                                    <Action
                                        title="Reverse allocation amount"
                                        url={action('allocations', a.id, 'reverse')}
                                        fields={{ amount: '', reason: '' }}
                                    />
                                </details>
                            ))}
                    </section>
                )}
                {section === 'sessions' && record.state === 'open' && (
                    <div className="grid gap-4 lg:grid-cols-2">
                        {can('registers.cash') && (
                            <Action
                                title="Record cash in/out"
                                url={action(section, record.id, 'cash')}
                                fields={{ kind: 'in', amount: '', reason: '' }}
                            >
                                {(data, set) => (
                                    <select
                                        aria-label="Cash direction"
                                        className="bg-card rounded border p-2"
                                        value={data.kind}
                                        onChange={(e) => set('kind', e.target.value)}
                                    >
                                        <option value="in">Cash in</option>
                                        <option value="out">Cash out</option>
                                    </select>
                                )}
                            </Action>
                        )}
                        {can('registers.close') && (
                            <Action
                                title="Close register session"
                                url={action(section, record.id, 'close')}
                                fields={{ closing_count: '', reason: '' }}
                            />
                        )}
                    </div>
                )}
                {entries && (
                    <RecordTable
                        records={entries}
                        emptyMessage="No cash entries; opening float is shown separately."
                        columns={[
                            { title: 'Type', render: (e) => e.kind },
                            { title: 'Signed cash movement', render: (e) => e.amount },
                            { title: 'Reason', render: (e) => e.reason },
                            { title: 'Actor', render: (e) => e.actor_name },
                        ]}
                    />
                )}
                {history && <SaleTable records={history} section={section === 'customers' ? 'invoices' : 'sessions'} />}
                {returns && <SaleTable records={returns} section="returns" />}
                {section === 'registers' && can('registers.open') && (
                    <Button asChild className="w-fit">
                        <Link href={route('sales.create', { section: 'sessions' })}>Open session</Link>
                    </Button>
                )}
                {!options.locations.length && section === 'registers' && (
                    <p className="text-muted-foreground text-sm">No active stock locations in this branch context.</p>
                )}
            </div>
        </AppLayout>
    );
}
