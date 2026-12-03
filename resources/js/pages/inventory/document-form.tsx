import { Errors } from '@/components/inventory-ui';
import { SearchableSelect } from '@/components/searchable-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Field, PageHeading } from '@/components/workspace-ui';
import AppLayout from '@/layouts/app-layout';
import { SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
type Choice = { id: number; name: string; sku: string; type: string; unit: string; quantity_precision: number; default_receipt_cost?: string | null };
type LineInput = { product_id: string; quantity: string; unit_cost: string; serial_text: string; restore_reversed_serials: boolean };
const blankLine = (): LineInput => ({ product_id: '', quantity: '1', unit_cost: '', serial_text: '', restore_reversed_serials: false });
export default function StockDocumentForm({
    kind,
    today,
    products,
    locations,
}: {
    kind: string;
    today: string;
    products: Choice[];
    locations: { id: number; name: string }[];
}) {
    const { workspace } = usePage<SharedData>().props;
    const [key] = useState(() => crypto.randomUUID());
    const form = useForm({ kind, request_key: key, location_id: '', effective_date: today, reason: '', lines: [blankLine()] });
    const title = kind === 'opening' ? 'Opening stock' : kind === 'positive' ? 'Increase stock' : 'Decrease stock';
    function update(index: number, patch: Partial<LineInput>) {
        form.setData(
            'lines',
            form.data.lines.map((line, i) => (i === index ? { ...line, ...patch } : line)),
        );
    }
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Stock documents', href: route('inventory.index', { section: 'documents' }) },
                { title, href: route('inventory.documents.create', { kind }) },
            ]}
        >
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-7">
                <PageHeading
                    eyebrow="Inventory document"
                    title={title}
                    description={
                        kind === 'opening'
                            ? 'Opening is available only before the first posted movement at a product/location.'
                            : 'A reasoned inventory correction. Purchases and transfers are separate future workflows.'
                    }
                />
                {(!products.length || !locations.length) && (
                    <div role="status" className="bg-card rounded-lg border p-4 text-sm">
                        Create active stock products and an allowed active branch/location before drafting stock.
                    </div>
                )}
                <form
                    className="grid max-w-6xl gap-6"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.transform((data) => ({
                            kind: data.kind,
                            request_key: data.request_key,
                            location_id: data.location_id,
                            effective_date: data.effective_date,
                            reason: data.reason,
                            lines: data.lines.map((line) => {
                                const product = products.find((p) => String(p.id) === line.product_id);
                                return {
                                    product_id: line.product_id,
                                    quantity: line.quantity,
                                    ...(kind !== 'negative' && product?.type === 'stock' ? { unit_cost: line.unit_cost } : {}),
                                    serials:
                                        product?.type === 'serial'
                                            ? line.serial_text
                                                  .split('\n')
                                                  .map((value) => value.trim())
                                                  .filter(Boolean)
                                                  .map((value) => {
                                                      const [number, cost] = value.split('|').map((part) => part.trim());
                                                      return { number, ...(kind !== 'negative' && cost !== undefined ? { cost } : {}) };
                                                  })
                                            : [],
                                    restore_reversed_serials: line.restore_reversed_serials,
                                };
                            }),
                        }));
                        form.post(route('inventory.documents.store'));
                    }}
                >
                    <div className="bg-card grid gap-5 rounded-xl border p-5 sm:grid-cols-2">
                        <Field name="location_id" label="Stock location" error={form.errors.location_id}>
                            <SearchableSelect
                                id="location_id"
                                required
                                className="bg-card h-10 rounded-md border px-3 text-sm"
                                value={form.data.location_id}
                                onChange={(e) => form.setData('location_id', e.target.value)}
                            >
                                <option value="">Select location</option>
                                {locations.map((location) => (
                                    <option key={location.id} value={location.id}>
                                        {location.name}
                                    </option>
                                ))}
                            </SearchableSelect>
                        </Field>
                        <Field name="effective_date" label="Effective date" error={form.errors.effective_date}>
                            <Input
                                id="effective_date"
                                type="date"
                                required
                                max={today}
                                value={form.data.effective_date}
                                onChange={(e) => form.setData('effective_date', e.target.value)}
                            />
                        </Field>
                        <div className="sm:col-span-2">
                            <Field name="reason" label="Reason" error={form.errors.reason}>
                                <textarea
                                    id="reason"
                                    required
                                    maxLength={1000}
                                    className="bg-card min-h-20 rounded-md border p-3 text-sm"
                                    value={form.data.reason}
                                    onChange={(e) => form.setData('reason', e.target.value)}
                                />
                            </Field>
                        </div>
                    </div>
                    {form.data.lines.map((line, index) => {
                        const product = products.find((p) => String(p.id) === line.product_id);
                        return (
                            <fieldset key={index} className="bg-card grid gap-5 rounded-xl border p-5">
                                <legend className="px-2 text-sm font-semibold">Line {index + 1}</legend>
                                <div className="grid gap-5 md:grid-cols-3">
                                    <Field name={`product-${index}`} label="Product">
                                        <SearchableSelect
                                            id={`product-${index}`}
                                            required
                                            className="bg-card h-10 w-full rounded-md border px-3 text-sm"
                                            value={line.product_id}
                                            onChange={(e) =>
                                                update(index, {
                                                    product_id: e.target.value,
                                                    serial_text: '',
                                                    unit_cost: '',
                                                    restore_reversed_serials: false,
                                                })
                                            }
                                        >
                                            <option value="">Select product</option>
                                            {products.map((p) => (
                                                <option key={p.id} value={p.id}>
                                                    {p.sku} · {p.name}
                                                </option>
                                            ))}
                                        </SearchableSelect>
                                    </Field>
                                    <Field name={`quantity-${index}`} label={`Quantity${product ? ` (${product.unit})` : ''}`}>
                                        <Input
                                            id={`quantity-${index}`}
                                            required
                                            inputMode="decimal"
                                            value={line.quantity}
                                            onChange={(e) => update(index, { quantity: e.target.value })}
                                        />
                                        <p className="text-muted-foreground text-xs">
                                            {product?.type === 'serial'
                                                ? 'Whole units; explicit serial count must match.'
                                                : `Up to ${product?.quantity_precision ?? 6} decimal places.`}
                                        </p>
                                    </Field>
                                    {kind !== 'negative' && product?.type === 'stock' && (
                                        <Field name={`cost-${index}`} label="Actual receipt unit cost">
                                            <Input
                                                id={`cost-${index}`}
                                                required
                                                inputMode="decimal"
                                                value={line.unit_cost}
                                                onChange={(e) => update(index, { unit_cost: e.target.value })}
                                            />
                                            <p className="text-muted-foreground text-xs">
                                                Suggestion only: {product.default_receipt_cost ?? 'not set'}. Enter the actual cost explicitly.
                                            </p>
                                        </Field>
                                    )}
                                </div>
                                {product?.type === 'serial' && (
                                    <Field
                                        name={`serials-${index}`}
                                        label={
                                            kind === 'negative'
                                                ? 'Available serial numbers (one per line)'
                                                : 'Serials and actual receipt costs (one per line: SERIAL | COST)'
                                        }
                                    >
                                        <textarea
                                            id={`serials-${index}`}
                                            required
                                            className="bg-card min-h-36 rounded-md border p-3 font-mono text-sm"
                                            placeholder={kind === 'negative' ? 'SN-A\nSN-B' : 'SN-A | 125.00000000\nSN-B | 130.00000000'}
                                            value={line.serial_text}
                                            onChange={(e) => update(index, { serial_text: e.target.value })}
                                        />
                                        <p className="text-muted-foreground text-xs">
                                            {line.serial_text.split('\n').filter((value) => value.trim()).length} serial entries. Numbers are trimmed
                                            and uppercased within each product.
                                        </p>
                                    </Field>
                                )}
                                {kind === 'positive' && product?.type === 'serial' && workspace.permissions.includes('inventory.reverse') && (
                                    <div>
                                        <label className="flex items-start gap-2 text-sm">
                                            <input
                                                className="mt-1"
                                                type="checkbox"
                                                checked={line.restore_reversed_serials}
                                                onChange={(e) => update(index, { restore_reversed_serials: e.target.checked })}
                                            />
                                            Explicitly correct a fully reversed receipt using its existing serial identities.
                                        </label>
                                        <p className="text-muted-foreground mt-2 text-xs">
                                            Same location only. Ordinary adjusted-out serials must be restored by reversing their issue.
                                        </p>
                                    </div>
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
                    <Errors errors={form.errors} />
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={form.data.lines.length >= 50}
                            onClick={() => form.setData('lines', [...form.data.lines, blankLine()])}
                        >
                            Add line
                        </Button>
                        <div className="flex gap-3">
                            <Button asChild variant="outline">
                                <Link href={route('inventory.index', { section: 'documents' })}>Cancel</Link>
                            </Button>
                            <Button type="submit" disabled={form.processing || !products.length || !locations.length}>
                                {form.processing ? 'Saving…' : 'Save draft for review'}
                            </Button>
                        </div>
                    </div>
                    <p className="text-muted-foreground text-xs">
                        Draft creation does not change stock. Authoritative quantities and valuation are calculated by the server at posting.
                    </p>
                </form>
            </div>
        </AppLayout>
    );
}
