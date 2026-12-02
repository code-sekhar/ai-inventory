import { RecordTable } from '@/components/platform-table';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeading } from '@/components/workspace-ui';
import AppLayout from '@/layouts/app-layout';
import { SharedData } from '@/types';
import { JobPage, jobStatuses } from '@/types/service';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
export default function Jobs({
    records,
    filters,
    technicians,
}: {
    records: JobPage;
    filters: { search: string; status: string; technician_id: string; overdue: boolean };
    technicians: { id: number; name: string }[];
}) {
    const f = useForm(filters);
    const { workspace } = usePage<SharedData>().props;
    return (
        <AppLayout breadcrumbs={[{ title: 'Service jobs', href: route('service.index') }]}>
            <Head title="Service jobs" />
            <div className="flex min-w-0 flex-1 flex-col gap-5 p-4 md:p-7">
                <PageHeading
                    eyebrow="Service & repair"
                    title="Service jobs"
                    description="Customer-owned devices, approved work and auditable parts. No device passwords or PINs."
                    action={
                        workspace.permissions.includes('service.intake') ? (
                            <Button asChild>
                                <Link href={route('service.create')}>Receive device</Link>
                            </Button>
                        ) : undefined
                    }
                />
                <form
                    className="bg-card flex flex-wrap gap-3 rounded-xl border p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        f.get(route('service.index'), { preserveState: true });
                    }}
                >
                    <Input
                        aria-label="Search jobs"
                        placeholder="Job number or complaint…"
                        className="sm:max-w-sm"
                        value={f.data.search}
                        onChange={(e) => f.setData('search', e.target.value)}
                    />
                    <select
                        aria-label="Job status"
                        className="bg-card rounded border p-2"
                        value={f.data.status}
                        onChange={(e) => f.setData('status', e.target.value)}
                    >
                        <option value="">All statuses</option>
                        {jobStatuses.map((s) => (
                            <option key={s}>{s}</option>
                        ))}
                    </select>
                    {technicians.length > 0 && (
                        <select
                            aria-label="Assigned technician"
                            className="bg-card rounded border p-2"
                            value={f.data.technician_id}
                            onChange={(e) => f.setData('technician_id', e.target.value)}
                        >
                            <option value="">All technicians</option>
                            {technicians.map((t) => (
                                <option key={t.id} value={t.id}>
                                    {t.name}
                                </option>
                            ))}
                        </select>
                    )}
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={f.data.overdue} onChange={(e) => f.setData('overdue', e.target.checked)} />
                        Overdue only
                    </label>
                    <Button variant="outline" disabled={f.processing}>
                        {f.processing ? 'Loading…' : 'Apply'}
                    </Button>
                </form>
                <RecordTable
                    records={records}
                    emptyMessage="Receive a customer device to start a service job. Technicians see only assigned jobs."
                    columns={[
                        {
                            title: 'Job / customer',
                            render: (j) => (
                                <div>
                                    <Link className="text-primary font-semibold" href={route('service.show', j.id)}>
                                        {j.reference}
                                    </Link>
                                    <p className="mt-1 text-xs">{j.customer}</p>
                                </div>
                            ),
                        },
                        {
                            title: 'Device / complaint',
                            render: (j) => (
                                <div className="max-w-xs">
                                    <p>{j.device}</p>
                                    <p className="text-muted-foreground mt-1 text-xs">{j.complaint}</p>
                                </div>
                            ),
                        },
                        { title: 'Status', render: (j) => j.status },
                        { title: 'Technician', render: (j) => j.technician_name ?? 'Unassigned' },
                        { title: 'Expected delivery', render: (j) => j.expected_date ?? 'Not set' },
                    ]}
                />
            </div>
        </AppLayout>
    );
}
