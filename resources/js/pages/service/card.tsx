import { Button } from '@/components/ui/button';
import { Head, Link } from '@inertiajs/react';
type Snapshot = {
    company: { name: string; address?: string; phone?: string };
    branch: { name: string };
    customer: { name: string; code: string; phone?: string; address?: string };
    device: { device_type: string; brand: string; model: string; serial: string | null };
    date: string;
    staff: string;
    complaint: string;
    condition: string;
    accessories: string;
    customer_supplied_parts: string | null;
    expected_date: string | null;
    acknowledgement: string;
};
export default function JobCard({ reference, snapshot: s }: { reference: string; snapshot: Snapshot }) {
    return (
        <>
            <Head title={`Job card ${reference}`} />
            <style>{`@media print{@page{size:A4;margin:15mm}.print-controls{display:none!important}body{background:white!important;color:black!important}.job-card{border:0!important;margin:0!important;padding:0!important;max-width:none!important;font-variant-ligatures:none}section{break-inside:avoid}}`}</style>
            <div className="print-controls mx-auto flex max-w-4xl gap-3 p-4">
                <Button onClick={() => window.print()}>Print job card</Button>
                <Button asChild variant="outline">
                    <Link href={route('service.index')}>Back to jobs</Link>
                </Button>
            </div>
            <article className="job-card mx-auto my-6 grid max-w-4xl gap-5 border bg-white p-7 text-black">
                <header className="border-b pb-5">
                    <h1 className="text-2xl font-bold">{s.company.name}</h1>
                    <p>{s.company.address}</p>
                    <p>{s.company.phone}</p>
                    <h2 className="mt-4 text-xl font-semibold">Device intake · {reference}</h2>
                    <p>
                        {s.date} · {s.branch.name} · Received by {s.staff}
                    </p>
                </header>
                <section>
                    <h3 className="font-semibold">Customer-owned device</h3>
                    <p>
                        {s.customer.name} · {s.customer.code} · {s.customer.phone}
                    </p>
                    <p>{s.customer.address}</p>
                    <p className="mt-3">
                        {s.device.device_type} · {s.device.brand} {s.device.model}
                    </p>
                    <p>Serial / IMEI: {s.device.serial ?? 'Not recorded'}</p>
                </section>
                {[
                    ['Complaint', s.complaint],
                    ['Physical condition', s.condition],
                    ['Received accessories', s.accessories],
                    ['Customer-supplied parts (not shop stock)', s.customer_supplied_parts ?? 'None recorded'],
                ].map(([k, v]) => (
                    <section key={k} className="rounded border p-4">
                        <h3 className="font-semibold">{k}</h3>
                        <p className="mt-2 [overflow-wrap:anywhere] whitespace-pre-wrap">{v}</p>
                    </section>
                ))}
                <section>
                    <p>Expected delivery: {s.expected_date ?? 'To be agreed'}</p>
                    <p className="mt-3">Acknowledgement recorded by staff for: {s.acknowledgement}</p>
                    <p className="mt-2 text-sm">
                        This record is not electronic customer signing. Customer devices and supplied parts remain separate from shop inventory. No
                        device passwords or PINs are collected. Work and charges require separate estimate approval.
                    </p>
                </section>
            </article>
        </>
    );
}
