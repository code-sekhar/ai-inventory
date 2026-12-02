import { Button } from '@/components/ui/button';
import { PageHeading } from '@/components/workspace-ui';
import AppLayout from '@/layouts/app-layout';
import { Head, Link } from '@inertiajs/react';
export default function ServiceReports({
    status,
    workload,
    finance,
}: {
    status: { status: string; count: number }[];
    workload: { technician_name: string | null; count: number }[];
    finance: Record<string, string>;
}) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Service reports', href: route('service.reports') }]}>
            <Head title="Service reports" />
            <div className="grid gap-6 p-4 md:p-7">
                <PageHeading
                    eyebrow="Service & repair"
                    title="Service workload and financial summary"
                    description="Authorized company/branch scope only. Deposits, invoice charges and allocated collections are distinct; no profit is reported."
                />
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {status.map((s) => (
                        <div key={s.status} className="bg-card rounded-xl border p-4">
                            <p className="text-muted-foreground text-sm">{s.status}</p>
                            <p className="my-2 text-2xl font-semibold">{s.count}</p>
                            <Link className="text-primary text-sm" href={route('service.index', { status: s.status })}>
                                View jobs
                            </Link>
                        </div>
                    ))}
                </div>
                {!status.length && <p className="text-muted-foreground rounded-xl border p-6">No jobs in this authorized scope.</p>}
                <div className="flex flex-wrap gap-3">
                    <Button asChild variant="outline">
                        <Link href={route('service.index', { overdue: 1 })}>Overdue jobs</Link>
                    </Button>
                    <Button asChild variant="outline">
                        <Link href={route('service.index', { status: 'Awaiting Approval' })}>Awaiting approval</Link>
                    </Button>
                    <Button asChild variant="outline">
                        <Link href={route('service.index', { status: 'Ready for Collection' })}>Ready for collection</Link>
                    </Button>
                </div>
                <section className="bg-card rounded-xl border p-5">
                    <h2 className="mb-3 font-semibold">Pending technician workload</h2>
                    {workload.map((w, i) => (
                        <p key={i} className="border-b py-3 text-sm">
                            {w.technician_name ?? 'Unassigned'}: {w.count} open jobs
                        </p>
                    ))}
                    {!workload.length && <p className="text-muted-foreground text-sm">No pending jobs.</p>}
                </section>
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {Object.entries(finance).map(([k, v]) => (
                        <section key={k} className="bg-card rounded-xl border p-4">
                            <p className="text-muted-foreground text-sm capitalize">{k.replaceAll('_', ' ')}</p>
                            <p className="mt-2 font-mono text-xl">{v}</p>
                        </section>
                    ))}
                </div>
            </div>
        </AppLayout>
    );
}
