import { StockFilterBar, StockTable } from '@/components/inventory-ui';
import { Button } from '@/components/ui/button';
import { PageHeading } from '@/components/workspace-ui';
import AppLayout from '@/layouts/app-layout';
import { SharedData } from '@/types';
import { StockFilters, StockPage } from '@/types/inventory';
import { Head, Link, usePage } from '@inertiajs/react';
const configs: Record<string, { title: string; description: string }> = {
    overview: { title: 'Stock overview', description: 'Physical on-hand by product and allowed location.' },
    'low-stock': {
        title: 'Low-stock report',
        description: 'Active stock products at or below a positive alert threshold, including unstocked locations.',
    },
    ledger: { title: 'Stock ledger', description: 'Immutable posted quantity and value movements, including compensating entries.' },
    documents: { title: 'Stock documents', description: 'Opening stock and inventory corrections. Review drafts, then post controlled movements.' },
    serials: { title: 'Serial identities', description: 'Tracked identities, current stock states and movement history.' },
};
export default function InventoryIndex({
    section,
    records,
    filters,
    locations,
}: {
    section: string;
    records: StockPage;
    filters: StockFilters;
    locations: { id: number; name: string }[];
}) {
    const { workspace } = usePage<SharedData>().props;
    const can = (p: string) => workspace.permissions.includes(p);
    const receipt = can('products.view_cost') && can('inventory.view_valuation') && can('products.view');
    const config = configs[section];
    return (
        <AppLayout breadcrumbs={[{ title: config.title, href: route('inventory.index', { section }) }]}>
            <Head title={config.title} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-7">
                <PageHeading
                    eyebrow="Auditable inventory"
                    {...config}
                    action={
                        <div className="flex flex-wrap gap-2">
                            {receipt && can('inventory.opening.create') && (
                                <Button variant="outline" asChild>
                                    <Link href={route('inventory.documents.create', { kind: 'opening' })}>Opening stock</Link>
                                </Button>
                            )}
                            {can('inventory.adjust') && can('products.view') && (
                                <>
                                    <Button variant="outline" asChild>
                                        <Link href={route('inventory.documents.create', { kind: 'negative' })}>Decrease stock</Link>
                                    </Button>
                                    {receipt && (
                                        <Button asChild>
                                            <Link href={route('inventory.documents.create', { kind: 'positive' })}>Increase stock</Link>
                                        </Button>
                                    )}
                                </>
                            )}
                        </div>
                    }
                />
                <StockFilterBar
                    filters={filters}
                    url={route('inventory.index', { section })}
                    locations={locations}
                    statuses={
                        section === 'documents'
                            ? ['draft', 'posted', 'reversed']
                            : section === 'serials'
                              ? ['in_stock', 'adjusted_out', 'sold', 'service_used']
                              : []
                    }
                    kinds={section === 'documents'}
                />
                <StockTable records={records} section={section} />
                <p className="text-muted-foreground text-xs">
                    Only allowed company/branch locations are shown. There are no reserved or transferred quantities in this milestone.
                    {can('inventory.view_valuation') && can('products.view_cost')
                        ? ' Inventory values retain 8 decimal places for reconciliation.'
                        : ''}
                </p>
            </div>
        </AppLayout>
    );
}
