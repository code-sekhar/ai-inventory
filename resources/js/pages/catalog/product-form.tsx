import { Errors } from '@/components/inventory-ui';
import { SearchableSelect } from '@/components/searchable-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Field, PageHeading } from '@/components/workspace-ui';
import AppLayout from '@/layouts/app-layout';
import { SetupEditor } from '@/pages/catalog/setup';
import { SharedData } from '@/types';
import { CatalogOption, ProductData } from '@/types/inventory';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
export default function ProductForm({
    product,
    options,
}: {
    product: ProductData | null;
    options: { categories: CatalogOption[]; brands: CatalogOption[]; units: CatalogOption[] };
}) {
    const { workspace } = usePage<SharedData>().props;
    const cost = workspace.permissions.includes('products.view_cost');
    const form = useForm({
        name: product?.name ?? '',
        description: product?.description ?? '',
        sku: product?.sku ?? '',
        barcode: product?.barcode ?? '',
        type: product?.type ?? 'stock',
        category_id: String(product?.category_id ?? ''),
        brand_id: String(product?.brand_id ?? ''),
        unit_id: String(product?.unit_id ?? ''),
        selling_price: product?.selling_price ?? '',
        default_receipt_cost: product?.default_receipt_cost ?? '',
        low_stock_threshold: product?.low_stock_threshold ?? '0',
        warranty_months: product?.warranty_months === null || !product ? '' : String(product.warranty_months),
        is_active: product?.is_active ?? true,
    });
    const input = (
        key: 'name' | 'sku' | 'barcode' | 'selling_price' | 'default_receipt_cost' | 'low_stock_threshold' | 'warranty_months',
        label: string,
        decimal = false,
        required = false,
    ) => (
        <Field name={key} label={label} error={form.errors[key]}>
            <Input
                id={key}
                required={required}
                value={form.data[key]}
                inputMode={decimal ? 'decimal' : undefined}
                aria-invalid={!!form.errors[key]}
                aria-describedby={`${key}-error`}
                onChange={(e) => form.setData(key, e.target.value)}
            />
        </Field>
    );
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Products', href: route('products.index') },
                { title: product ? 'Edit product' : 'Add product', href: product ? route('products.edit', product.id) : route('products.create') },
            ]}
        >
            <Head title={product ? 'Edit product' : 'Add product'} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-7">
                <PageHeading
                    eyebrow="Product catalog"
                    title={product ? 'Edit product' : 'Add product'}
                    description="Maintain the catalog without changing historical inventory values."
                />
                {Object.values(options).some((rows) => !rows.some((r) => r.is_active)) && (
                    <div className="bg-card rounded-lg border p-4 text-sm">
                        This catalog requires a category, brand and base unit. Add missing choices here, then continue without losing your product
                        details.
                        <div className="mt-3 flex flex-wrap gap-3">
                            {['categories', 'brands', 'units']
                                .filter((s) => workspace.permissions.includes(`catalog.${s}.manage`))
                                .map((s) => (
                                    <SetupEditor key={s} section={s} />
                                ))}
                        </div>
                    </div>
                )}
                <form
                    className="bg-card grid max-w-4xl gap-6 rounded-xl border p-5 md:p-7"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.transform((data) => {
                            const { default_receipt_cost, ...rest } = data;
                            return {
                                ...rest,
                                ...(cost
                                    ? { default_receipt_cost: data.type === 'service' || default_receipt_cost === '' ? null : default_receipt_cost }
                                    : {}),
                            };
                        });
                        if (product) form.put(route('products.update', product.id));
                        else form.post(route('products.store'));
                    }}
                >
                    <div className="grid gap-5 sm:grid-cols-2">
                        {input('name', 'Product name', false, true)}
                        {input('sku', 'Unique SKU', false, true)}
                        {input('barcode', 'Barcode (optional)')}
                        <Field name="type" label="Product type" error={form.errors.type}>
                            <SearchableSelect
                                id="type"
                                disabled={product?.has_history}
                                className="bg-card h-10 rounded-md border px-3 text-sm"
                                value={form.data.type}
                                onChange={(e) => {
                                    form.setData('type', e.target.value as ProductData['type']);
                                    if (e.target.value === 'service') {
                                        form.setData('default_receipt_cost', '');
                                        form.setData('low_stock_threshold', '0');
                                    }
                                }}
                            >
                                <option value="stock">Stock product</option>
                                <option value="serial">Serial-tracked product</option>
                                <option value="service">Non-stock service</option>
                            </SearchableSelect>
                        </Field>
                    </div>
                    <Field name="description" label="Description" error={form.errors.description}>
                        <textarea
                            id="description"
                            className="bg-card min-h-24 rounded-md border p-3 text-sm"
                            value={form.data.description}
                            onChange={(e) => form.setData('description', e.target.value)}
                        />
                    </Field>
                    <div className="grid gap-5 sm:grid-cols-3">
                        {(['category_id', 'brand_id', 'unit_id'] as const).map((key, index) => {
                            const rows = options[(['categories', 'brands', 'units'] as const)[index]];
                            return (
                                <Field
                                    key={key}
                                    name={key}
                                    label={['Category (required)', 'Brand (required)', 'Base unit (required)'][index]}
                                    error={form.errors[key]}
                                >
                                    <SearchableSelect
                                        id={key}
                                        required
                                        disabled={key === 'unit_id' && product?.has_history}
                                        className="bg-card h-10 rounded-md border px-3 text-sm"
                                        value={form.data[key]}
                                        onChange={(e) => form.setData(key, e.target.value)}
                                    >
                                        <option value="">Select…</option>
                                        {rows.map((r) => (
                                            <option key={r.id} value={r.id} disabled={!r.is_active && String(r.id) !== form.data[key]}>
                                                {r.name}
                                                {r.quantity_precision !== undefined ? ` (${r.quantity_precision} dp)` : ''}
                                                {!r.is_active ? ' · Inactive' : ''}
                                            </option>
                                        ))}
                                    </SearchableSelect>
                                </Field>
                            );
                        })}
                    </div>
                    {product?.has_history && (
                        <p className="text-muted-foreground text-xs">
                            Product type and base unit are fixed after confirmed purchasing or posted stock history, including reversals.
                        </p>
                    )}
                    <div className="grid gap-5 sm:grid-cols-2">
                        {input('selling_price', `Selling price (${workspace.company?.currency})`, true, true)}
                        {cost && form.data.type !== 'service' && (
                            <div className="grid gap-2">
                                {input('default_receipt_cost', 'Default receipt-cost suggestion', true)}
                                <p className="text-muted-foreground text-xs">
                                    A suggestion only. Actual receipt costs must be explicitly entered on stock documents.
                                </p>
                            </div>
                        )}
                        {form.data.type !== 'service' && input('low_stock_threshold', 'Low-stock threshold (0 disables alerts)', true, true)}
                        {input('warranty_months', 'Warranty duration in months (optional)')}
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.checked)} />
                        Active product
                    </label>
                    <Errors errors={form.errors} />
                    <div className="flex justify-end gap-3 border-t pt-5">
                        <Button variant="outline" asChild>
                            <Link href={route('products.index')}>Cancel</Link>
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing ? 'Saving…' : 'Save product'}
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
