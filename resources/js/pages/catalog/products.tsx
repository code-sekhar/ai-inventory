import { StockFilterBar } from '@/components/inventory-ui';
import { PageRecords, RecordTable } from '@/components/platform-table';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeading } from '@/components/workspace-ui';
import AppLayout from '@/layouts/app-layout';
import { SharedData } from '@/types';
import { ProductData, StockFilters } from '@/types/inventory';
import { Head, Link, usePage } from '@inertiajs/react';
export default function Products({ records, filters }: { records: PageRecords<ProductData>; filters: StockFilters }) {
    const { workspace } = usePage<SharedData>().props;
    const can = (p: string) => workspace.permissions.includes(p);
    return (
        <AppLayout breadcrumbs={[{ title: 'Products', href: route('products.index') }]}>
            <Head title="Products" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-7">
                <PageHeading
                    eyebrow="Product catalog"
                    title="Products"
                    description="Stock, serial-tracked products and non-stock services in your company."
                    action={
                        can('products.create') && (
                            <Button asChild>
                                <Link href={route('products.create')}>Add product</Link>
                            </Button>
                        )
                    }
                />
                <StockFilterBar url={route('products.index')} filters={filters} statuses={['active', 'inactive']} productTypes />
                <RecordTable
                    records={records}
                    emptyMessage="Create catalog setup records, then add your first product."
                    columns={[
                        {
                            title: 'Product',
                            render: (p) => (
                                <div>
                                    <Link className="text-primary font-semibold hover:underline" href={route('products.show', p.id)}>
                                        {p.name}
                                    </Link>
                                    <p className="text-muted-foreground mt-1 text-xs">{p.sku}</p>
                                </div>
                            ),
                        },
                        {
                            title: 'Category / brand',
                            render: (p) => (
                                <div>
                                    {p.category}
                                    <p className="text-muted-foreground mt-1 text-xs">{p.brand}</p>
                                </div>
                            ),
                        },
                        {
                            title: 'Type / base unit',
                            render: (p) => (
                                <div>
                                    {p.type === 'service' ? 'Non-stock service' : p.type === 'serial' ? 'Serial-tracked' : 'Stock'}
                                    <p className="text-muted-foreground mt-1 text-xs">{p.unit}</p>
                                </div>
                            ),
                        },
                        { title: 'Selling price', render: (p) => `${workspace.company?.currency} ${p.selling_price}` },
                        ...(can('products.view_cost')
                            ? [{ title: 'Receipt-cost suggestion', render: (p: ProductData) => p.default_receipt_cost ?? 'Not set' }]
                            : []),
                        { title: 'Status', render: (p) => <Badge variant="secondary">{p.is_active ? 'Active' : 'Inactive'}</Badge> },
                    ]}
                />
            </div>
        </AppLayout>
    );
}
