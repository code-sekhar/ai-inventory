import { Errors } from '@/components/inventory-ui';
import { SaleLookup, salesJson } from '@/components/sales-ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Field, PageHeading } from '@/components/workspace-ui';
import AppLayout from '@/layouts/app-layout';
import { SharedData } from '@/types';
import { CartData, CartLine, SaleOptions, SaleRecord } from '@/types/sales';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
type ProductResult = {
    id: number;
    name: string;
    sku: string;
    type: string;
    selling_price: string;
    on_hand: string | null;
    reserved: string | null;
    available: string | null;
};
type Quote = {
    total: string;
    gross: string;
    line_discount: string;
    order_discount: string;
    lines: { product_id: number; name: string; net: string }[];
};
export default function Pos({ options, cart }: { options: SaleOptions; cart: (SaleRecord & { payload: CartData }) | null }) {
    const { workspace } = usePage<SharedData>().props;
    const can = (p: string) => workspace.permissions.includes(p);
    const form = useForm({
        request_key: crypto.randomUUID(),
        location_id: String(cart?.payload.location_id ?? options.locations[0]?.id ?? ''),
        customer_id: String(cart?.payload.customer_id ?? ''),
        order_discount: cart?.payload.order_discount ?? '0',
        notes: cart?.payload.notes ?? '',
        lines: cart?.payload.lines ?? ([] as CartLine[]),
        name: cart?.name ?? '',
        version: cart?.version ?? null,
        cart_id: cart?.id ?? null,
        cart_version: cart?.version ?? null,
        payments: [] as { method: string; amount: string; tendered: string; session_id: string; reference: string }[],
        expected_total: '',
    });
    const [search, setSearch] = useState('');
    const [products, setProducts] = useState<ProductResult[]>([]);
    const [quote, setQuote] = useState<Quote | null>(null);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [serials, setSerials] = useState<{ id: number; number: string }[]>([]);
    const [serialProduct, setSerialProduct] = useState<number | null>(null);
    const [serialSearch, setSerialSearch] = useState('');
    const [serialPage, setSerialPage] = useState(1);
    const [serialLast, setSerialLast] = useState(1);
    const [customerName, setCustomerName] = useState('');
    const [customerCode, setCustomerCode] = useState('');
    const f = form.data;
    const payload = () => ({
        ...f,
        cart_id: cart?.id ?? null,
        cart_version: cart?.version ?? null,
        version: cart?.version ?? null,
        lines: f.lines.map((l) => ({
            product_id: l.product_id,
            quantity: l.quantity,
            unit_price: l.unit_price,
            line_discount: l.line_discount,
            serial_ids: l.serial_ids,
        })),
    });
    form.transform(() => payload());
    const invalidate = () => {
        setQuote(null);
        form.setData('expected_total', '');
    };
    const updateLine = (i: number, change: Partial<CartLine>) => {
        form.setData(
            'lines',
            f.lines.map((l, j) => (j === i ? { ...l, ...change } : l)),
        );
        invalidate();
    };
    const run = async (fn: () => Promise<void>) => {
        setBusy(true);
        setError('');
        try {
            await fn();
        } catch (e) {
            setError(e instanceof Error ? e.message : String(e));
        } finally {
            setBusy(false);
        }
    };
    const loadSerials = async (id: number, page = 1) => {
        const result = await salesJson(route('pos.serials', { id, location_id: f.location_id, search: serialSearch, page }));
        setSerials(result.data);
        setSerialProduct(id);
        setSerialPage(result.current_page);
        setSerialLast(result.last_page);
    };
    return (
        <AppLayout breadcrumbs={[{ title: 'Point of sale', href: route('pos.index') }]}>
            <Head title="Point of sale" />
            <div className="flex min-w-0 flex-1 flex-col gap-5 p-4 md:p-7">
                <PageHeading
                    eyebrow="Checkout"
                    title="Point of sale"
                    description="Held carts do not reserve stock. Checkout revalidates stock, serials and prices."
                    action={
                        <Button asChild variant="outline">
                            <Link href={route('sales.index', { section: 'carts' })}>Held carts</Link>
                        </Button>
                    }
                />
                <Errors errors={form.errors} />
                {error && (
                    <p role="alert" className="text-destructive rounded border p-3 text-sm">
                        {error}
                    </p>
                )}
                <div className="grid min-w-0 gap-5 xl:grid-cols-[1fr_1.4fr]">
                    <section className="bg-card grid min-w-0 content-start gap-4 rounded-xl border p-4">
                        <Field name="location" label="Stock location">
                            <select
                                id="location"
                                className="bg-card rounded border p-2"
                                value={f.location_id}
                                onChange={(e) => {
                                    form.setData('location_id', e.target.value);
                                    form.setData('lines', []);
                                    setProducts([]);
                                    invalidate();
                                }}
                            >
                                <option value="">Choose a location</option>
                                {options.locations.map((l) => (
                                    <option key={l.id} value={l.id}>
                                        {l.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <form
                            className="flex gap-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                void run(async () =>
                                    setProducts(await salesJson(route('pos.search', { resource: 'products', search, location_id: f.location_id }))),
                                );
                            }}
                        >
                            <Input
                                autoFocus
                                aria-label="SKU barcode or name"
                                placeholder="SKU, barcode or product name…"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                            />
                            <Button disabled={busy || !f.location_id}>Find</Button>
                        </form>
                        <div className="grid gap-2">
                            {products.map((p) => (
                                <button
                                    key={p.id}
                                    type="button"
                                    className="hover:bg-accent flex items-center justify-between gap-3 rounded-lg border p-3 text-left"
                                    onClick={() => {
                                        if (!f.lines.some((l) => l.product_id === p.id)) {
                                            form.setData('lines', [
                                                ...f.lines,
                                                {
                                                    product_id: p.id,
                                                    name: p.name,
                                                    type: p.type,
                                                    quantity: '1',
                                                    unit_price: p.selling_price,
                                                    line_discount: '0',
                                                    serial_ids: [],
                                                },
                                            ]);
                                            invalidate();
                                        }
                                    }}
                                >
                                    <div>
                                        <p className="font-medium">{p.name}</p>
                                        <p className="text-muted-foreground text-xs">
                                            {p.sku} · {p.type} ·{' '}
                                            {p.on_hand === null
                                                ? 'Non-stock service'
                                                : `${p.on_hand} on hand · ${p.reserved} reserved · ${p.available} available`}
                                        </p>
                                    </div>
                                    <span className="font-mono text-sm">{p.selling_price}</span>
                                </button>
                            ))}
                            {!products.length && (
                                <p className="text-muted-foreground py-5 text-sm">Search your catalog to add a product or service.</p>
                            )}
                        </div>
                        <Field name="customer" label="Customer (or walk-in)">
                            <SaleLookup
                                resource="customers"
                                value={f.customer_id}
                                onSelect={(c) => form.setData('customer_id', String(c?.id ?? ''))}
                            />
                        </Field>
                        {can('customers.create') && (
                            <details className="rounded border p-3">
                                <summary className="cursor-pointer text-sm font-semibold">Quick create customer</summary>
                                <div className="mt-3 grid gap-2">
                                    <Input
                                        aria-label="New customer code"
                                        placeholder="Customer code"
                                        value={customerCode}
                                        onChange={(e) => setCustomerCode(e.target.value)}
                                    />
                                    <Input
                                        aria-label="New customer name"
                                        placeholder="Customer name"
                                        value={customerName}
                                        onChange={(e) => setCustomerName(e.target.value)}
                                    />
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={busy}
                                        onClick={() =>
                                            void run(async () => {
                                                const c = await salesJson(route('pos.customer'), {
                                                    code: customerCode,
                                                    name: customerName,
                                                    is_active: true,
                                                });
                                                form.setData('customer_id', String(c.id));
                                                setCustomerName('');
                                                setCustomerCode('');
                                            })
                                        }
                                    >
                                        Create and select
                                    </Button>
                                </div>
                            </details>
                        )}
                    </section>
                    <section className="bg-card grid min-w-0 content-start gap-4 rounded-xl border p-4">
                        <h2 className="font-semibold">{cart ? `Held cart: ${cart.name}` : 'Current cart'}</h2>
                        {!f.lines.length && <p className="text-muted-foreground py-6 text-sm">Add products to begin.</p>}
                        {f.lines.map((l, i) => (
                            <div key={l.product_id} className="grid gap-3 rounded-lg border p-3">
                                <div className="flex justify-between gap-2">
                                    <p className="font-semibold">{l.name ?? `Product #${l.product_id}`}</p>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => {
                                            form.setData(
                                                'lines',
                                                f.lines.filter((_, j) => j !== i),
                                            );
                                            invalidate();
                                        }}
                                    >
                                        Remove
                                    </Button>
                                </div>
                                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                    <Field name={`quantity-${i}`} label="Quantity">
                                        <Input
                                            id={`quantity-${i}`}
                                            inputMode="decimal"
                                            value={l.quantity}
                                            onChange={(e) => updateLine(i, { quantity: e.target.value })}
                                        />
                                    </Field>
                                    <Field name={`price-${i}`} label="Unit selling price">
                                        <Input
                                            id={`price-${i}`}
                                            inputMode="decimal"
                                            readOnly={!can('sales.price_override')}
                                            value={l.unit_price}
                                            onChange={(e) => updateLine(i, { unit_price: e.target.value })}
                                        />
                                    </Field>
                                    {can('sales.discounts') && (
                                        <Field name={`discount-${i}`} label="Line discount">
                                            <Input
                                                id={`discount-${i}`}
                                                value={l.line_discount}
                                                onChange={(e) => updateLine(i, { line_discount: e.target.value })}
                                            />
                                        </Field>
                                    )}
                                </div>
                                {(l.type === 'serial' || l.serial_ids.length > 0 || !l.type) && (
                                    <>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={busy}
                                            onClick={() => void run(() => loadSerials(l.product_id))}
                                        >
                                            Select serials ({l.serial_ids.length})
                                        </Button>
                                        {serialProduct === l.product_id && (
                                            <div className="grid gap-2">
                                                <div className="flex gap-2">
                                                    <Input
                                                        aria-label="Serial search"
                                                        placeholder="Search serial number"
                                                        value={serialSearch}
                                                        onChange={(e) => setSerialSearch(e.target.value)}
                                                    />
                                                    <Button
                                                        variant="outline"
                                                        disabled={busy}
                                                        onClick={() => void run(() => loadSerials(l.product_id))}
                                                    >
                                                        Find
                                                    </Button>
                                                </div>
                                                {serials.map((s) => (
                                                    <label key={s.id} className="flex gap-2 text-sm">
                                                        <input
                                                            type="checkbox"
                                                            checked={l.serial_ids.includes(s.id)}
                                                            onChange={(e) =>
                                                                updateLine(i, {
                                                                    serial_ids: e.target.checked
                                                                        ? [...l.serial_ids, s.id]
                                                                        : l.serial_ids.filter((id) => id !== s.id),
                                                                })
                                                            }
                                                        />
                                                        {s.number}
                                                    </label>
                                                ))}
                                                <div className="flex gap-2">
                                                    <Button
                                                        variant="outline"
                                                        disabled={busy || serialPage <= 1}
                                                        onClick={() => void run(() => loadSerials(l.product_id, serialPage - 1))}
                                                    >
                                                        Previous
                                                    </Button>
                                                    <Button
                                                        variant="outline"
                                                        disabled={busy || serialPage >= serialLast}
                                                        onClick={() => void run(() => loadSerials(l.product_id, serialPage + 1))}
                                                    >
                                                        Next
                                                    </Button>
                                                </div>
                                            </div>
                                        )}
                                    </>
                                )}
                                {quote?.lines[i] && <p className="text-right font-mono">Net {quote.lines[i].net}</p>}
                            </div>
                        ))}
                        {can('sales.discounts') && (
                            <Field name="order-discount" label="Order discount (after line discounts)">
                                <Input
                                    id="order-discount"
                                    value={f.order_discount}
                                    onChange={(e) => {
                                        form.setData('order_discount', e.target.value);
                                        invalidate();
                                    }}
                                />
                            </Field>
                        )}
                        <Field name="notes" label="Notes">
                            <Input id="notes" value={f.notes} onChange={(e) => form.setData('notes', e.target.value)} />
                        </Field>
                        <div className="bg-accent/40 flex flex-wrap items-center justify-between gap-3 rounded-lg p-3">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={busy || !f.lines.length}
                                onClick={() =>
                                    void run(async () => {
                                        const q = await salesJson(route('pos.quote'), payload());
                                        setQuote(q);
                                        form.setData('expected_total', q.total);
                                    })
                                }
                            >
                                Review server totals
                            </Button>
                            <strong className="text-xl">{quote ? `${workspace.company?.currency} ${quote.total}` : 'Review required'}</strong>
                        </div>
                        {quote && (
                            <p className="text-muted-foreground text-xs">
                                Gross {quote.gross} − line discounts {quote.line_discount} − order discount {quote.order_discount}. Tax-exclusive.
                            </p>
                        )}
                        <h3 className="text-sm font-semibold">Manual payments</h3>
                        <p className="text-muted-foreground text-xs">
                            Apply only the amount due. Cash tendered can exceed applied cash; the difference is change. Named customer and credit-sale
                            permission are required for an unpaid balance.
                        </p>
                        {f.payments.map((p, i) => (
                            <div key={i} className="grid gap-2 rounded border p-3 sm:grid-cols-2">
                                <select
                                    aria-label={`Payment method ${i + 1}`}
                                    className="bg-card rounded border p-2"
                                    value={p.method}
                                    onChange={(e) =>
                                        form.setData(
                                            'payments',
                                            f.payments.map((x, j) => (j === i ? { ...x, method: e.target.value } : x)),
                                        )
                                    }
                                >
                                    {['cash', 'upi', 'card'].map((m) => (
                                        <option key={m}>{m}</option>
                                    ))}
                                </select>
                                <Input
                                    aria-label={`Applied amount ${i + 1}`}
                                    placeholder="Applied amount"
                                    value={p.amount}
                                    onChange={(e) =>
                                        form.setData(
                                            'payments',
                                            f.payments.map((x, j) => (j === i ? { ...x, amount: e.target.value } : x)),
                                        )
                                    }
                                />
                                {p.method === 'cash' && (
                                    <>
                                        <Input
                                            aria-label={`Tendered cash ${i + 1}`}
                                            placeholder="Cash tendered (blank = applied)"
                                            value={p.tendered}
                                            onChange={(e) =>
                                                form.setData(
                                                    'payments',
                                                    f.payments.map((x, j) => (j === i ? { ...x, tendered: e.target.value } : x)),
                                                )
                                            }
                                        />
                                        <select
                                            aria-label={`Register session ${i + 1}`}
                                            className="bg-card rounded border p-2"
                                            value={p.session_id}
                                            onChange={(e) =>
                                                form.setData(
                                                    'payments',
                                                    f.payments.map((x, j) => (j === i ? { ...x, session_id: e.target.value } : x)),
                                                )
                                            }
                                        >
                                            <option value="">Open register session…</option>
                                            {options.sessions
                                                .filter(
                                                    (s) => s.branch_id === options.locations.find((l) => String(l.id) === f.location_id)?.branch_id,
                                                )
                                                .map((s) => (
                                                    <option key={s.id} value={s.id}>
                                                        #{s.id} · {s.cashier_name}
                                                    </option>
                                                ))}
                                        </select>
                                    </>
                                )}
                                <Input
                                    aria-label={`Payment reference ${i + 1}`}
                                    placeholder="Manual reference (optional)"
                                    value={p.reference}
                                    onChange={(e) =>
                                        form.setData(
                                            'payments',
                                            f.payments.map((x, j) => (j === i ? { ...x, reference: e.target.value } : x)),
                                        )
                                    }
                                />
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={() =>
                                        form.setData(
                                            'payments',
                                            f.payments.filter((_, j) => j !== i),
                                        )
                                    }
                                >
                                    Remove payment
                                </Button>
                            </div>
                        ))}
                        {can('collections.create') && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    form.setData('payments', [
                                        ...f.payments,
                                        {
                                            method: 'upi',
                                            amount: f.payments.length ? '' : (quote?.total ?? ''),
                                            tendered: '',
                                            session_id: '',
                                            reference: '',
                                        },
                                    ])
                                }
                            >
                                Add payment
                            </Button>
                        )}
                        <div className="grid gap-3 border-t pt-4">
                            <Field name="cart-name" label="Hold cart name">
                                <Input id="cart-name" value={f.name} onChange={(e) => form.setData('name', e.target.value)} />
                            </Field>
                            <div className="flex flex-wrap gap-3">
                                <Button
                                    variant="outline"
                                    disabled={form.processing || !f.lines.length}
                                    onClick={() => (cart ? form.put(route('pos.cart.update', cart.id)) : form.post(route('pos.cart.store')))}
                                >
                                    Hold cart
                                </Button>
                                {can('sales.post') && (
                                    <Button
                                        disabled={form.processing || !quote || busy}
                                        onClick={() => {
                                            if (window.confirm(`Post immutable sale for ${quote?.total}? Payments are manual records.`)) {
                                                form.post(route('pos.checkout'));
                                            }
                                        }}
                                    >
                                        {form.processing ? 'Completing…' : 'Complete sale'}
                                    </Button>
                                )}
                            </div>
                        </div>
                    </section>
                </div>
            </div>
        </AppLayout>
    );
}
