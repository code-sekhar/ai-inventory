import { StockFilterBar, StockTable } from '@/components/inventory-ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeading } from '@/components/workspace-ui';
import AppLayout from '@/layouts/app-layout';
import { SharedData } from '@/types';
import { ProductData, StockFilters, StockPage } from '@/types/inventory';
import { Head, Link, usePage } from '@inertiajs/react';
export default function ProductDetails({
    product,
    tab,
    records,
    filters,
    locations,
}: {
    product: ProductData;
    tab: string;
    records: StockPage | null;
    filters: StockFilters;
    locations: { id: number; name: string }[];
}) {
    const { workspace } = usePage<SharedData>().props;
    const can = (p: string) => workspace.permissions.includes(p);
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Products', href: route('products.index') },
                { title: product.name, href: route('products.show', product.id) },
            ]}
        >
            <Head title={product.name} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-7">
                <PageHeading
                    eyebrow="Product details"
                    title={product.name}
                    description={`${product.sku} · ${product.category} · ${product.brand}`}
                    action={
                        can('products.update') && (
                            <Button asChild>
                                <Link href={route('products.edit', product.id)}>Edit product</Link>
                            </Button>
                        )
                    }
                />
                <div className="grid gap-4 md:grid-cols-3">
                    <div className="bg-card rounded-xl border p-5">
                        <p className="text-muted-foreground text-xs">Selling price</p>
                        <p className="mt-2 text-xl font-semibold">
                            {workspace.company?.currency} {product.selling_price}
                        </p>
                        <Badge className="mt-3" variant="secondary">
                            {product.is_active ? 'Active' : 'Inactive'}
                        </Badge>
                    </div>
                    <div className="bg-card rounded-xl border p-5">
                        <p className="text-muted-foreground text-xs">Tracking / unit</p>
                        <p className="mt-2 font-semibold">
                            {product.type === 'service' ? 'Non-stock service' : product.type === 'serial' ? 'Serial-tracked' : 'Ordinary stock'} ·{' '}
                            {product.unit}
                        </p>
                        <p className="text-muted-foreground mt-2 text-xs">
                            Barcode: {product.barcode ?? 'Not set'} · Warranty: {product.warranty_months ?? 'Not set'} months
                        </p>
                    </div>
                    {can('products.view_cost') && product.type !== 'service' && (
                        <div className="bg-card rounded-xl border p-5">
                            <p className="text-muted-foreground text-xs">Default receipt-cost suggestion</p>
                            <p className="mt-2 font-semibold">{product.default_receipt_cost ?? 'Not set'}</p>
                            <p className="text-muted-foreground mt-2 text-xs leading-relaxed">
                                Actual costs are entered and recorded on inventory receipts. This suggestion does not value existing stock.
                            </p>
                        </div>
                    )}
                </div>
                {product.description && <div className="bg-card rounded-xl border p-5 text-sm whitespace-pre-wrap">{product.description}</div>}
                {product.type === 'service' ? (
                    <div className="bg-card text-muted-foreground rounded-xl border border-dashed p-6 text-sm">
                        Non-stock services do not have inventory balances, serials or stock movements.
                    </div>
                ) : (
                    can('inventory.view') && (
                        <>
                            <nav aria-label="Product inventory" className="flex flex-wrap gap-2 border-b pb-3">
                                <Button asChild variant={tab === 'balances' ? 'default' : 'outline'}>
                                    <Link href={route('products.show', { id: product.id, tab: 'balances' })}>Location balances</Link>
                                </Button>
                                {can('inventory.ledger.view') && (
                                    <Button asChild variant={tab === 'ledger' ? 'default' : 'outline'}>
                                        <Link href={route('products.show', { id: product.id, tab: 'ledger' })}>Stock ledger</Link>
                                    </Button>
                                )}
                                {product.type === 'serial' && (
                                    <Button variant="outline" asChild>
                                        <Link href={route('inventory.index', { section: 'serials', product_id: product.id })}>Serial identities</Link>
                                    </Button>
                                )}
                            </nav>
                            <StockFilterBar url={route('products.show', { id: product.id, tab })} filters={filters} locations={locations} />
                            {records && <StockTable records={records} section={tab === 'ledger' ? 'ledger' : 'overview'} />}
                        </>
                    )
                )}
            </div>
        </AppLayout>
    );
}
