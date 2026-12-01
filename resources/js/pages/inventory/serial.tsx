import { StockTable } from '@/components/inventory-ui';
import { Badge } from '@/components/ui/badge';
import { PageHeading } from '@/components/workspace-ui';
import AppLayout from '@/layouts/app-layout';
import { StockPage, StockRow } from '@/types/inventory';
import { Head } from '@inertiajs/react';
export default function SerialHistory({ serial, records }: { serial: StockRow; records: StockPage }) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Serial identities', href: route('inventory.index', { section: 'serials' }) },
                { title: serial.number ?? '', href: route('inventory.serials.show', serial.id) },
            ]}
        >
            <Head title={`Serial ${serial.number}`} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-7">
                <PageHeading eyebrow="Serial history" title={serial.number ?? ''} description={`${serial.name} · ${serial.location}`} />
                <div className="bg-card flex flex-wrap gap-4 rounded-xl border p-5">
                    <Badge variant="secondary">{serial.state?.replaceAll('_', ' ')}</Badge>
                    {serial.receipt_reversed && <p className="text-sm">Receipt reversed; identity retained.</p>}
                    {serial.receipt_cost !== undefined && (
                        <p className="text-sm">
                            Actual tracked receipt cost: <span className="font-mono">{serial.receipt_cost}</span>
                        </p>
                    )}
                </div>
                <StockTable section="ledger" records={records} />
            </div>
        </AppLayout>
    );
}
