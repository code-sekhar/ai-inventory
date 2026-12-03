import { Errors } from '@/components/inventory-ui';
import { PageRecords, RecordTable } from '@/components/platform-table';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Field, PageHeading } from '@/components/workspace-ui';
import AppLayout from '@/layouts/app-layout';
import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';

type SetupRecord = { id: number; name: string; code: string; is_active: boolean; quantity_precision?: number };
export function SetupEditor({ section, record }: { section: string; record?: SetupRecord }) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        name: record?.name ?? '',
        code: record?.code ?? '',
        is_active: record?.is_active ?? true,
        quantity_precision: record?.quantity_precision ?? 0,
    });
    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant={record ? 'outline' : 'default'} size={record ? 'sm' : 'default'}>
                    {record ? 'Edit' : `Add ${section === 'categories' ? 'category' : section === 'brands' ? 'brand' : 'unit'}`}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {record ? 'Edit' : 'Add'} {section === 'categories' ? 'category' : section === 'brands' ? 'brand' : 'unit'}
                    </DialogTitle>
                    <DialogDescription>Company catalog records are retained and can be deactivated.</DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        const options = { preserveScroll: true, onSuccess: () => setOpen(false) };
                        if (record) form.put(route('catalog.update', { section, id: record.id }), options);
                        else form.post(route('catalog.store', { section }), options);
                    }}
                >
                    <Field name={`setup-${section}-${record?.id ?? 'new'}-name`} label="Name" error={form.errors.name}>
                        <Input
                            id={`setup-${section}-${record?.id ?? 'new'}-name`}
                            required
                            maxLength={160}
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                        />
                    </Field>
                    <Field name={`setup-${section}-${record?.id ?? 'new'}-code`} label="Unique code" error={form.errors.code}>
                        <Input
                            id={`setup-${section}-${record?.id ?? 'new'}-code`}
                            required
                            maxLength={32}
                            value={form.data.code}
                            onChange={(e) => form.setData('code', e.target.value)}
                        />
                    </Field>
                    {section === 'units' && (
                        <Field
                            name={`setup-${section}-${record?.id ?? 'new'}-quantity_precision`}
                            label="Quantity decimal places (0–6)"
                            error={form.errors.quantity_precision}
                        >
                            <Input
                                id={`setup-${section}-${record?.id ?? 'new'}-quantity_precision`}
                                type="number"
                                min={0}
                                max={6}
                                value={form.data.quantity_precision}
                                onChange={(e) => form.setData('quantity_precision', Number(e.target.value))}
                            />
                            <p className="text-muted-foreground text-xs">
                                Use 0 for whole units and serial-tracked products. Precision cannot change after confirmed purchasing or stock
                                history.
                            </p>
                        </Field>
                    )}
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.checked)} />
                        Active
                    </label>
                    <Errors errors={form.errors} />
                    <Button type="submit" disabled={form.processing}>
                        {form.processing ? 'Saving…' : 'Save changes'}
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}
export default function CatalogSetup({
    section,
    records,
    filters,
}: {
    section: string;
    records: PageRecords<SetupRecord>;
    filters: { search: string; sort: string; status: string };
}) {
    const title = section[0].toUpperCase() + section.slice(1);
    const search = useForm(filters);
    return (
        <AppLayout breadcrumbs={[{ title, href: route('catalog.index', { section }) }]}>
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-7">
                <PageHeading
                    eyebrow="Product catalog"
                    title={title}
                    description="Company-wide setup for a consistent product catalog."
                    action={<SetupEditor section={section} />}
                />
                <form
                    className="bg-card flex flex-wrap gap-3 rounded-xl border p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        search.get(route('catalog.index', { section }), { preserveState: true });
                    }}
                >
                    <Input
                        className="flex-1 md:max-w-sm"
                        aria-label="Search records"
                        placeholder="Search by name…"
                        value={search.data.search}
                        onChange={(e) => search.setData('search', e.target.value)}
                    />
                    <select
                        aria-label="Filter status"
                        className="bg-card rounded border px-2 text-sm"
                        value={search.data.status}
                        onChange={(e) => search.setData('status', e.target.value)}
                    >
                        <option value="">All statuses</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                    <select
                        aria-label="Sort records"
                        className="bg-card rounded border px-2 text-sm"
                        value={search.data.sort}
                        onChange={(e) => search.setData('sort', e.target.value)}
                    >
                        <option value="newest">Newest first</option>
                        <option value="oldest">Oldest first</option>
                        <option value="name">Name</option>
                    </select>
                    <Button type="submit" disabled={search.processing} variant="outline">
                        Search
                    </Button>
                </form>
                <RecordTable
                    records={records}
                    emptyMessage={`Add your first ${section === 'categories' ? 'category' : section === 'brands' ? 'brand' : 'unit'} to begin.`}
                    columns={[
                        { title: 'Name', render: (r) => <span className="font-semibold">{r.name}</span> },
                        { title: 'Code', render: (r) => r.code },
                        ...(section === 'units'
                            ? [{ title: 'Quantity precision', render: (r: SetupRecord) => `${r.quantity_precision} decimal places` }]
                            : []),
                        { title: 'Status', render: (r) => <Badge variant="secondary">{r.is_active ? 'Active' : 'Inactive'}</Badge> },
                        { title: 'Actions', render: (r) => <SetupEditor section={section} record={r} /> },
                    ]}
                />
            </div>
        </AppLayout>
    );
}
