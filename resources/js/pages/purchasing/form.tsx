import { Errors } from '@/components/inventory-ui';
import { SearchableSelect } from '@/components/searchable-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Field, PageHeading } from '@/components/workspace-ui';
import AppLayout from '@/layouts/app-layout';
import { SharedData } from '@/types';
import { PurchaseOptions, PurchaseRecord, purchaseTitles } from '@/types/purchasing';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
type Line = {
    product_id: string;
    purchase_order_line_id: string;
    receipt_portion_id: string;
    quantity: string;
    unit_cost: string;
    serial_text: string;
    restore_reversed_serials: boolean;
};
const blank = (): Line => ({
    product_id: '',
    purchase_order_line_id: '',
    receipt_portion_id: '',
    quantity: '1',
    unit_cost: '',
    serial_text: '',
    restore_reversed_serials: false,
});
export default function PurchaseForm({
    section,
    record,
    options,
    today,
}: {
    section: string;
    record: PurchaseRecord | null;
    options: PurchaseOptions;
    today: string;
}) {
    const { workspace } = usePage<SharedData>().props;
    const [key] = useState(() => crypto.randomUUID());
    const noEligible =
        !!options.order &&
        ((section === 'bills' && !options.portions?.length) ||
            (section === 'receipts' &&
                (options.order.state !== 'confirmed' || options.order.lines?.every((l) => l.remaining_quantity === '0.000000'))));
    const form = useForm({
        request_key: key,
        edit_token: record?.edit_token ?? '',
        version: String(record?.version ?? 1),
        code: record?.code ?? '',
        name: record?.name ?? '',
        contact_person: record?.contact_person ?? '',
        phone: record?.phone ?? '',
        email: record?.email ?? '',
        address: record?.address ?? '',
        tax_identifier: record?.tax_identifier ?? '',
        payment_terms: record?.payment_terms ?? '',
        is_active: record?.is_active ?? true,
        supplier_id: String(record?.supplier_id ?? ''),
        location_id: String(record?.location_id ?? ''),
        branch_id: String(record?.branch_id ?? ''),
        purchase_order_id: String(options.order?.id ?? ''),
        reference: record?.reference ?? '',
        order_date: record?.order_date ?? today,
        expected_date: record?.expected_date ?? '',
        effective_date: today,
        invoice_date: record?.invoice_date ?? today,
        due_date: record?.due_date ?? today,
        payment_date: today,
        method: 'bank',
        amount: '',
        notes: record?.notes ?? '',
        reason: '',
        lines: record?.lines?.length
            ? record.lines.map((l) => ({
                  ...blank(),
                  product_id: String(l.product_id ?? ''),
                  receipt_portion_id: String(l.receipt_portion_id ?? ''),
                  quantity: l.quantity,
                  unit_cost: l.unit_cost ?? '',
              }))
            : [blank()],
    });
    type TextKey = Exclude<keyof typeof form.data, 'lines' | 'is_active'>;
    const input = (name: TextKey, label: string, required = false, type = 'text') => (
        <Field name={name} label={label} error={form.errors[name]}>
            <Input
                id={name}
                required={required}
                type={type}
                max={type === 'date' && ['order_date', 'invoice_date', 'payment_date', 'effective_date'].includes(name) ? today : undefined}
                value={form.data[name]}
                aria-invalid={!!form.errors[name]}
                onChange={(e) => form.setData(name, e.target.value)}
            />
        </Field>
    );
    const select = (name: 'supplier_id' | 'location_id' | 'branch_id', label: string, rows = options.suppliers) => (
        <Field name={name} label={label} error={form.errors[name]}>
            <SearchableSelect
                id={name}
                required
                className="bg-card h-10 w-full rounded-md border px-3 text-sm"
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
            >
                <option value="">Select…</option>
                {rows?.map((r) => (
                    <option key={r.id} value={r.id}>
                        {r.code ? `${r.code} · ` : ''}
                        {r.name}
                    </option>
                ))}
            </SearchableSelect>
        </Field>
    );
    const update = (index: number, patch: Partial<Line>) =>
        form.setData(
            'lines',
            form.data.lines.map((l, i) => (index === i ? { ...l, ...patch } : l)),
        );
    return (
        <AppLayout
            breadcrumbs={[
                { title: purchaseTitles[section], href: route('purchasing.index', { section }) },
                {
                    title: record ? 'Edit' : 'Create',
                    href: record ? route('purchasing.edit', { section, id: record.id }) : route('purchasing.create', { section }),
                },
            ]}
        >
            <Head title={`Create ${purchaseTitles[section]}`} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-7">
                <PageHeading
                    eyebrow="Purchasing & suppliers"
                    title={`${record ? 'Edit' : 'Create'} ${section === 'suppliers' ? 'supplier' : section === 'orders' ? 'purchase order' : section === 'receipts' ? 'goods receipt' : section === 'bills' ? 'supplier bill' : 'manual payment'}`}
                    description={
                        section === 'receipts'
                            ? 'Goods receiving moves inventory only. Explicit actual costs and serials are required.'
                            : section === 'payments'
                              ? 'A manual payment record, independent of receiving. This does not send a bank transfer.'
                              : 'Tax-exclusive values. Totals are calculated by the server.'
                    }
                />
                {['receipts', 'bills'].includes(section) && (
                    <div className="bg-card grid max-w-4xl gap-3 rounded-xl border p-5">
                        <label htmlFor="choose_order" className="text-sm font-medium">
                            Purchase order
                        </label>
                        <SearchableSelect
                            id="choose_order"
                            className="bg-card h-10 rounded-md border px-3 text-sm"
                            value={options.order?.id ?? ''}
                            onChange={(e) =>
                                router.get(record ? route('purchasing.edit', { section, id: record.id }) : route('purchasing.create', { section }), {
                                    purchase_order_id: e.target.value,
                                })
                            }
                        >
                            <option value="">Choose an authorized purchase order…</option>
                            {options.orders?.map((o) => (
                                <option key={o.id} value={o.id}>
                                    {o.reference} · {o.supplier_name}
                                </option>
                            ))}
                        </SearchableSelect>
                        {!options.orders?.length && (
                            <p className="text-muted-foreground text-sm">
                                No eligible purchase orders. Confirm an order before receiving or billing.
                            </p>
                        )}
                    </div>
                )}
                {noEligible && (
                    <div role="status" className="bg-card text-muted-foreground rounded-xl border border-dashed p-5 text-sm">
                        {section === 'bills'
                            ? 'No unbilled, unreversed receipt quantities remain for this order.'
                            : 'This order is closed or fully received. No further receipt can be posted.'}
                    </div>
                )}
                {(!['receipts', 'bills'].includes(section) || options.order) && (
                    <form
                        className="grid max-w-5xl gap-6"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.transform((d) =>
                                section === 'suppliers'
                                    ? {
                                          code: d.code,
                                          name: d.name,
                                          contact_person: d.contact_person,
                                          phone: d.phone,
                                          email: d.email,
                                          address: d.address,
                                          tax_identifier: d.tax_identifier,
                                          payment_terms: d.payment_terms,
                                          is_active: d.is_active,
                                      }
                                    : section === 'orders'
                                      ? {
                                            request_key: d.request_key,
                                            version: d.version,
                                            supplier_id: d.supplier_id,
                                            location_id: d.location_id,
                                            reference: d.reference,
                                            order_date: d.order_date,
                                            expected_date: d.expected_date,
                                            notes: d.notes,
                                            lines: d.lines.map((l) => ({ product_id: l.product_id, quantity: l.quantity, unit_cost: l.unit_cost })),
                                        }
                                      : section === 'receipts'
                                        ? {
                                              request_key: d.request_key,
                                              purchase_order_id: d.purchase_order_id,
                                              effective_date: d.effective_date,
                                              reason: d.reason,
                                              lines: d.lines.map((l) => {
                                                  const ordered = options.order?.lines?.find((o) => String(o.id) === l.purchase_order_line_id);
                                                  return {
                                                      purchase_order_line_id: l.purchase_order_line_id,
                                                      restore_reversed_serials: l.restore_reversed_serials,
                                                      quantity: l.quantity,
                                                      ...(ordered?.product_type !== 'serial' ? { unit_cost: l.unit_cost } : {}),
                                                      serials:
                                                          ordered?.product_type === 'serial'
                                                              ? l.serial_text
                                                                    .split('\n')
                                                                    .map((s) => s.trim())
                                                                    .filter(Boolean)
                                                                    .map((s) => {
                                                                        const [number, cost] = s.split('|').map((p) => p.trim());
                                                                        return { number, cost };
                                                                    })
                                                              : [],
                                                  };
                                              }),
                                          }
                                        : section === 'bills'
                                          ? {
                                                request_key: d.request_key,
                                                ...(record ? { edit_token: d.edit_token } : {}),
                                                purchase_order_id: d.purchase_order_id,
                                                reference: d.reference,
                                                invoice_date: d.invoice_date,
                                                due_date: d.due_date,
                                                lines: d.lines.map((l) => ({
                                                    receipt_portion_id: l.receipt_portion_id,
                                                    quantity: l.quantity,
                                                    unit_cost: l.unit_cost,
                                                })),
                                            }
                                          : {
                                                request_key: d.request_key,
                                                supplier_id: d.supplier_id,
                                                branch_id: d.branch_id,
                                                payment_date: d.payment_date,
                                                amount: d.amount,
                                                method: d.method,
                                                reference: d.reference,
                                                notes: d.notes,
                                            },
                            );
                            if (record) form.put(route('purchasing.update', { section, id: record.id }));
                            else form.post(route('purchasing.store', { section }));
                        }}
                    >
                        <div className="bg-card grid gap-5 rounded-xl border p-5 sm:grid-cols-2">
                            {section === 'suppliers' ? (
                                <>
                                    {input('code', 'Company-unique supplier code', true)}
                                    {input('name', 'Supplier name', true)}
                                    {input('contact_person', 'Contact person')}
                                    {input('phone', 'Phone')}
                                    {input('email', 'Email', false, 'email')}
                                    {input('address', 'Address')}
                                    {input('tax_identifier', 'Tax identifier (optional)')}
                                    {input('payment_terms', 'Payment terms')}
                                    <label className="flex items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            checked={form.data.is_active}
                                            onChange={(e) => form.setData('is_active', e.target.checked)}
                                        />
                                        Active supplier
                                    </label>
                                    <p className="text-muted-foreground text-xs">
                                        Retain referenced suppliers by deactivating them. No opening balance is recorded here.
                                    </p>
                                </>
                            ) : (
                                <>
                                    {['orders', 'payments'].includes(section) && select('supplier_id', 'Supplier')}
                                    {section === 'orders' && select('location_id', 'Destination stock location', options.locations)}
                                    {section === 'payments' && select('branch_id', 'Branch', options.branches)}
                                    {section !== 'receipts' &&
                                        input('reference', section === 'bills' ? 'Supplier invoice reference' : 'Reference', true)}
                                    {section === 'orders' && (
                                        <>
                                            {input('order_date', 'Order date', true, 'date')}
                                            {input('expected_date', 'Expected date', false, 'date')}
                                        </>
                                    )}
                                    {section === 'receipts' && (
                                        <>
                                            {input('effective_date', 'Receipt date', true, 'date')}
                                            {input('reason', 'Inspection / receiving reason', true)}
                                        </>
                                    )}
                                    {section === 'bills' && (
                                        <>
                                            {input('invoice_date', 'Invoice date', true, 'date')}
                                            {input('due_date', 'Due date', true, 'date')}
                                            <p className="text-muted-foreground text-xs sm:col-span-2">
                                                Bill quantities allocate posted receipt portions. Actual unit costs must match. The server
                                                recalculates rounding at posting if other bills were posted meanwhile.
                                            </p>
                                        </>
                                    )}
                                    {section === 'payments' && (
                                        <>
                                            {input('payment_date', 'Payment date', true, 'date')}
                                            {input('amount', 'Payment amount (two decimals)', true)}
                                            <Field name="method" label="Recorded payment method">
                                                <SearchableSelect
                                                    id="method"
                                                    className="bg-card h-10 rounded border px-3 text-sm"
                                                    value={form.data.method}
                                                    onChange={(e) => form.setData('method', e.target.value)}
                                                >
                                                    {['bank', 'cash', 'upi', 'card', 'other'].map((m) => (
                                                        <option key={m}>{m}</option>
                                                    ))}
                                                </SearchableSelect>
                                            </Field>
                                        </>
                                    )}
                                    {['orders', 'payments'].includes(section) && (
                                        <div className="sm:col-span-2">
                                            <Field name="notes" label="Notes" error={form.errors.notes}>
                                                <textarea
                                                    id="notes"
                                                    className="bg-card min-h-24 rounded border p-3 text-sm"
                                                    value={form.data.notes}
                                                    onChange={(e) => form.setData('notes', e.target.value)}
                                                />
                                            </Field>
                                        </div>
                                    )}
                                </>
                            )}
                        </div>
                        {['orders', 'receipts', 'bills'].includes(section) && (
                            <>
                                {form.data.lines.map((line, index) => {
                                    const ordered = options.order?.lines?.find((l) => String(l.id) === line.purchase_order_line_id);
                                    const serial = section === 'receipts' && ordered?.product_type === 'serial';
                                    return (
                                        <fieldset key={index} className="bg-card grid gap-5 rounded-xl border p-5">
                                            <legend className="px-2 text-sm font-semibold">Line {index + 1}</legend>
                                            <div className="grid gap-5 md:grid-cols-3">
                                                <Field
                                                    name={`item-${index}`}
                                                    label={
                                                        section === 'orders'
                                                            ? 'Stock / serial product'
                                                            : section === 'receipts'
                                                              ? 'Ordered line'
                                                              : 'Unbilled receipt portion'
                                                    }
                                                >
                                                    <SearchableSelect
                                                        id={`item-${index}`}
                                                        required
                                                        className="bg-card h-10 w-full rounded border px-2 text-sm"
                                                        value={
                                                            section === 'orders'
                                                                ? line.product_id
                                                                : section === 'receipts'
                                                                  ? line.purchase_order_line_id
                                                                  : line.receipt_portion_id
                                                        }
                                                        onChange={(e) =>
                                                            update(
                                                                index,
                                                                section === 'orders'
                                                                    ? { product_id: e.target.value }
                                                                    : section === 'receipts'
                                                                      ? { purchase_order_line_id: e.target.value, serial_text: '', unit_cost: '' }
                                                                      : {
                                                                            receipt_portion_id: e.target.value,
                                                                            unit_cost:
                                                                                options.portions?.find((p) => String(p.id) === e.target.value)
                                                                                    ?.unit_cost ?? '',
                                                                        },
                                                            )
                                                        }
                                                    >
                                                        <option value="">Select…</option>
                                                        {section === 'orders'
                                                            ? options.products?.map((p) => (
                                                                  <option key={p.id} value={p.id}>
                                                                      {p.sku} · {p.name}
                                                                  </option>
                                                              ))
                                                            : section === 'receipts'
                                                              ? options.order?.lines?.map((p) => (
                                                                    <option key={p.id} value={p.id} disabled={p.remaining_quantity === '0.000000'}>
                                                                        {p.sku} · Remaining {p.remaining_quantity}
                                                                    </option>
                                                                ))
                                                              : options.portions?.map((p) => (
                                                                    <option key={p.id} value={p.id}>
                                                                        {p.label} · {p.remaining_quantity} unbilled
                                                                    </option>
                                                                ))}
                                                    </SearchableSelect>
                                                </Field>
                                                <Field name={`quantity-${index}`} label="Quantity">
                                                    <Input
                                                        id={`quantity-${index}`}
                                                        required
                                                        inputMode="decimal"
                                                        value={line.quantity}
                                                        onChange={(e) => update(index, { quantity: e.target.value })}
                                                    />
                                                </Field>
                                                {!serial && (
                                                    <Field
                                                        name={`cost-${index}`}
                                                        label={
                                                            section === 'orders'
                                                                ? 'Agreed unit price (tax-exclusive)'
                                                                : section === 'bills'
                                                                  ? 'Matching receipt unit cost'
                                                                  : 'Actual receipt unit cost'
                                                        }
                                                    >
                                                        <Input
                                                            id={`cost-${index}`}
                                                            required
                                                            inputMode="decimal"
                                                            value={line.unit_cost}
                                                            onChange={(e) => update(index, { unit_cost: e.target.value })}
                                                        />
                                                    </Field>
                                                )}
                                            </div>
                                            {serial && (
                                                <Field
                                                    name={`serials-${index}`}
                                                    label="Explicit serials and actual costs — one SERIAL | COST per line"
                                                >
                                                    <textarea
                                                        id={`serials-${index}`}
                                                        required
                                                        className="bg-card min-h-32 rounded border p-3 font-mono text-sm"
                                                        placeholder="SERIAL-A | 100.00000000"
                                                        value={line.serial_text}
                                                        onChange={(e) => update(index, { serial_text: e.target.value })}
                                                    />
                                                    <p className="text-muted-foreground text-xs">
                                                        Whole-unit quantity must match serial count. Receipt costs are explicit, independent of agreed
                                                        prices.
                                                    </p>
                                                </Field>
                                            )}
                                            {serial && workspace.permissions.includes('receipts.reverse') && (
                                                <label className="flex items-start gap-2 text-sm">
                                                    <input
                                                        type="checkbox"
                                                        checked={line.restore_reversed_serials}
                                                        onChange={(e) => update(index, { restore_reversed_serials: e.target.checked })}
                                                    />
                                                    Explicitly reuse fully reversed receipt serial identities at this same location. Ordinary
                                                    adjusted-out serials require issue reversal.
                                                </label>
                                            )}
                                            {form.data.lines.length > 1 && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    className="justify-self-end"
                                                    onClick={() =>
                                                        form.setData(
                                                            'lines',
                                                            form.data.lines.filter((_, i) => i !== index),
                                                        )
                                                    }
                                                >
                                                    Remove line
                                                </Button>
                                            )}
                                        </fieldset>
                                    );
                                })}
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="justify-self-start"
                                    disabled={form.data.lines.length >= 50}
                                    onClick={() => form.setData('lines', [...form.data.lines, blank()])}
                                >
                                    Add line
                                </Button>
                            </>
                        )}
                        <Errors errors={form.errors} />
                        <div className="flex flex-wrap justify-end gap-3">
                            <Button asChild variant="outline">
                                <Link href={route('purchasing.index', { section })}>Cancel</Link>
                            </Button>
                            <Button disabled={form.processing || noEligible}>
                                {form.processing ? 'Saving…' : section === 'suppliers' ? 'Save supplier' : 'Save draft for review'}
                            </Button>
                        </div>
                    </form>
                )}
            </div>
        </AppLayout>
    );
}
