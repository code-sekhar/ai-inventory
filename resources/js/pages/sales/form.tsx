import { Errors } from '@/components/inventory-ui';
import { SaleLookup } from '@/components/sales-ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Field, PageHeading } from '@/components/workspace-ui';
import AppLayout from '@/layouts/app-layout';
import { SaleOptions, SaleRecord, saleTitles } from '@/types/sales';
import { Head, useForm } from '@inertiajs/react';
export default function SalesForm({ section, record, options }: { section: string; record: SaleRecord | null; options: SaleOptions }) {
    const form = useForm({
        request_key: crypto.randomUUID(),
        code: record?.code ?? '',
        name: record?.name ?? '',
        phone: record?.phone ?? '',
        email: record?.email ?? '',
        address: record?.address ?? '',
        is_active: record?.is_active ?? true,
        branch_id: String(record?.branch_id ?? options.branches[0]?.id ?? ''),
        register_id: '',
        opening_float: '0.00',
        cashier_id: '',
        customer_id: '',
        sale_id: '',
        return_id: '',
        session_id: '',
        amount: '',
        tendered: '',
        allocation_amount: '0.00',
        method: 'upi',
        reference: '',
        reason: '',
        notes: '',
    });
    const f = form.data;
    const field = (name: keyof typeof f, label: string, type = 'text') => (
        <Field key={name} name={name} label={label} error={form.errors[name]}>
            <Input id={name} type={type} value={String(f[name])} onChange={(e) => form.setData(name, e.target.value)} />
        </Field>
    );
    const select = (
        name: 'branch_id' | 'register_id' | 'session_id',
        label: string,
        items: { id: number; name?: string; cashier_name?: string; branch_id?: number }[],
    ) => (
        <Field name={name} label={label} error={form.errors[name]}>
            <select id={name} className="bg-card w-full rounded border p-2" value={f[name]} onChange={(e) => form.setData(name, e.target.value)}>
                <option value="">Select…</option>
                {items.map((i) => (
                    <option key={i.id} value={i.id}>
                        #{i.id} · {i.name ?? i.cashier_name}
                    </option>
                ))}
            </select>
        </Field>
    );
    return (
        <AppLayout breadcrumbs={[{ title: saleTitles[section], href: route('sales.index', { section }) }]}>
            <Head title={`${record ? 'Edit' : 'Add'} ${saleTitles[section]}`} />
            <div className="flex flex-col gap-6 p-4 md:p-7">
                <PageHeading
                    title={`${record ? 'Edit' : 'Add'} ${saleTitles[section]}`}
                    description="Manual records only. Review details before saving."
                />
                <form
                    className="bg-card grid max-w-3xl gap-5 rounded-xl border p-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        const url = record ? route('sales.update', { section, id: record.id }) : route('sales.store', { section });
                        if (record) {
                            form.put(url);
                        } else {
                            form.post(url);
                        }
                    }}
                >
                    <Errors errors={form.errors} />
                    {['customers', 'registers'].includes(section) && (
                        <>
                            {field('code', 'Code')}
                            {field('name', 'Name')}
                            {section === 'customers' ? (
                                <>
                                    {field('phone', 'Phone')}
                                    {field('email', 'Email', 'email')}
                                    {field('address', 'Address')}
                                </>
                            ) : (
                                select('branch_id', 'Branch', options.branches)
                            )}
                            <label className="flex gap-2">
                                <input type="checkbox" checked={f.is_active} onChange={(e) => form.setData('is_active', e.target.checked)} />
                                Active
                            </label>
                        </>
                    )}
                    {section === 'sessions' && (
                        <>
                            {select('register_id', 'Register', options.registers)}
                            {field('opening_float', 'Opening float')}
                            {!!options.cashiers.length && (
                                <Field name="cashier_id" label="Assign cashier (authorized branch access required)" error={form.errors.cashier_id}>
                                    <select
                                        id="cashier_id"
                                        className="bg-card rounded border p-2"
                                        value={f.cashier_id}
                                        onChange={(e) => form.setData('cashier_id', e.target.value)}
                                    >
                                        <option value="">Use my account</option>
                                        {options.cashiers.map((c) => (
                                            <option key={c.id} value={c.id}>
                                                {c.name}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                            )}
                        </>
                    )}
                    {['collections', 'refunds'].includes(section) && (
                        <>
                            {select('branch_id', 'Branch', options.branches)}
                            <Field name="customer_id" label="Named customer">
                                <SaleLookup
                                    resource="customers"
                                    value={f.customer_id}
                                    onSelect={(c) => form.setData('customer_id', String(c?.id ?? ''))}
                                />
                            </Field>
                            {section === 'collections' ? (
                                <>
                                    <Field name="sale_id" label="Invoice (optional for an advance)">
                                        <SaleLookup
                                            resource="invoices"
                                            extra={{ branch_id: f.branch_id, customer_id: f.customer_id }}
                                            value={f.sale_id}
                                            onSelect={(s) => {
                                                form.setData('sale_id', String(s?.id ?? ''));
                                                if (s) {
                                                    form.setData('customer_id', String(s.customer_id ?? ''));
                                                }
                                            }}
                                        />
                                    </Field>
                                    {field('allocation_amount', 'Amount to allocate to this invoice')}
                                </>
                            ) : (
                                <Field name="return_id" label="Return credit (required for walk-in refund)">
                                    <SaleLookup
                                        resource="returns"
                                        extra={{ branch_id: f.branch_id }}
                                        value={f.return_id}
                                        onSelect={(s) => form.setData('return_id', String(s?.id ?? ''))}
                                    />
                                </Field>
                            )}
                            {field('amount', section === 'refunds' ? 'Refund amount' : 'Amount recorded')}
                            <Field name="method" label="Method">
                                <select
                                    id="method"
                                    className="bg-card rounded border p-2"
                                    value={f.method}
                                    onChange={(e) => form.setData('method', e.target.value)}
                                >
                                    {['cash', 'upi', 'card', 'bank', 'other'].map((m) => (
                                        <option key={m}>{m}</option>
                                    ))}
                                </select>
                            </Field>
                            {f.method === 'cash' && (
                                <>
                                    {select(
                                        'session_id',
                                        'Open register session',
                                        options.sessions.filter((s) => String(s.branch_id) === f.branch_id),
                                    )}
                                    {section === 'collections' && field('tendered', 'Cash tendered (blank = amount recorded)')}
                                </>
                            )}
                            {field('reference', 'Manual reference')}
                            {section === 'refunds' ? field('reason', 'Refund reason') : field('notes', 'Notes')}
                        </>
                    )}
                    <div>
                        <Button disabled={form.processing}>{form.processing ? 'Saving…' : 'Save record'}</Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
