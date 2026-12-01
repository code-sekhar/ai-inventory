import { Errors } from '@/components/inventory-ui';
import { SaleTable } from '@/components/sales-ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeading } from '@/components/workspace-ui';
import AppLayout from '@/layouts/app-layout';
import { SharedData } from '@/types';
import { SalePage, salePermission, saleTitles } from '@/types/sales';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
export default function SalesIndex({
    section,
    records,
    filters,
    summary,
}: {
    section: string;
    records: SalePage;
    filters: { search: string; status: string; sort: string };
    summary: Record<string, string>;
}) {
    const { workspace } = usePage<SharedData>().props;
    const form = useForm(filters);
    return (
        <AppLayout breadcrumbs={[{ title: saleTitles[section], href: route('sales.index', { section }) }]}>
            <Head title={saleTitles[section]} />
            <div className="flex min-w-0 flex-1 flex-col gap-6 p-4 md:p-7">
                <PageHeading
                    eyebrow="Sales & customers"
                    title={saleTitles[section]}
                    description="Tax-exclusive sales. Payments and refunds are manually recorded, without provider verification."
                    action={
                        salePermission[section] && workspace.permissions.includes(salePermission[section]) ? (
                            <Button asChild>
                                <Link href={route('sales.create', { section })}>Add {section === 'sessions' ? 'session' : section.slice(0, -1)}</Link>
                            </Button>
                        ) : section === 'invoices' && workspace.permissions.includes('pos.use') ? (
                            <Button asChild>
                                <Link href={route('pos.index')}>Open POS</Link>
                            </Button>
                        ) : undefined
                    }
                />
                {Object.keys(summary).length > 0 && (
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        {Object.entries(summary).map(([k, v]) => (
                            <div key={k} className="bg-card rounded-xl border p-4">
                                <p className="text-muted-foreground text-xs capitalize">{k.replaceAll('_', ' ')}</p>
                                <p className="mt-2 text-xl font-semibold">{v}</p>
                            </div>
                        ))}
                    </div>
                )}
                <form
                    className="bg-card flex flex-wrap gap-3 rounded-xl border p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.get(route('sales.index', { section }), { preserveState: true });
                    }}
                >
                    <Input
                        aria-label="Search records"
                        placeholder="Search name or reference…"
                        className="sm:max-w-sm"
                        value={form.data.search}
                        onChange={(e) => form.setData('search', e.target.value)}
                    />
                    <select
                        aria-label="Status"
                        className="bg-card rounded border p-2"
                        value={form.data.status}
                        onChange={(e) => form.setData('status', e.target.value)}
                    >
                        <option value="">All statuses</option>
                        {(section === 'customers' || section === 'registers'
                            ? ['active', 'inactive']
                            : section === 'sessions'
                              ? ['open', 'closed']
                              : section === 'carts'
                                ? ['held']
                                : section === 'collections'
                                  ? ['posted', 'reversed']
                                  : ['posted']
                        ).map((s) => (
                            <option key={s}>{s}</option>
                        ))}
                    </select>
                    <select
                        aria-label="Sort"
                        className="bg-card rounded border p-2"
                        value={form.data.sort}
                        onChange={(e) => form.setData('sort', e.target.value)}
                    >
                        <option value="newest">Newest</option>
                        <option value="oldest">Oldest</option>
                    </select>
                    <Button variant="outline" disabled={form.processing}>
                        {form.processing ? 'Loading…' : 'Apply'}
                    </Button>
                    <Errors errors={form.errors} />
                </form>
                <SaleTable records={records} section={section} />
            </div>
        </AppLayout>
    );
}
