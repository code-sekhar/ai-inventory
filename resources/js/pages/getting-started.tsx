import { Button } from '@/components/ui/button';
import { PageHeading } from '@/components/workspace-ui';
import AppLayout from '@/layouts/app-layout';
import { SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';

export default function GettingStarted() {
    const { workspace } = usePage<SharedData>().props;
    const can = (p: string) => workspace.permissions.includes(p);
    const step = (title: string, copy: string, permission: string, href: string) => (
        <li key={title} className="rounded-lg border p-4">
            <h3 className="font-medium">{title}</h3>
            <p className="text-muted-foreground my-2 text-sm leading-relaxed">{copy}</p>
            {can(permission) && (
                <Link className="text-primary text-sm font-semibold hover:underline" href={href}>
                    Open screen →
                </Link>
            )}
            {!can(permission) && <p className="text-muted-foreground text-xs">Your company Owner can help with access.</p>}
        </li>
    );
    return (
        <AppLayout breadcrumbs={[{ title: 'Getting started', href: route('getting-started') }]}>
            <Head title="Getting started" />
            <div className="grid gap-6 p-4 md:p-7">
                <PageHeading
                    title="Getting started"
                    description="Choose the workflow you need. Nothing here creates stock, invoices or payments automatically."
                    action={
                        <Button asChild variant="outline">
                            <Link href={route('dashboard')}>Back to overview</Link>
                        </Button>
                    }
                />
                <div className="grid gap-6 lg:grid-cols-2">
                    <section className="bg-card rounded-xl border p-5">
                        <h2 className="mb-4 text-xl font-semibold">Retail · from stock to sale</h2>
                        <ol className="grid list-inside list-decimal gap-3">
                            {step(
                                'Set up your products',
                                'Add categories, a base unit and a product. SKU is your own unique item code; a barcode is optional.',
                                'products.view',
                                route('products.index'),
                            )}
                            {step(
                                'Start with stock you actually hold',
                                'Opening stock records existing stock at initial setup. For new purchases, create a supplier/order and receive the goods. You do not need both.',
                                'inventory.view',
                                route('inventory.index', { section: 'overview' }),
                            )}
                            {step(
                                'Sell and collect',
                                'Open a cash session only for cash. Electronic payment records need no register. A named customer and permission are required for credit sales.',
                                'pos.use',
                                route('pos.index'),
                            )}
                            {step(
                                'Collect unpaid invoices',
                                'A collection records money; allocation applies it to an invoice. Unallocated credit and unpaid invoices remain separate.',
                                'collections.view',
                                route('sales.index', { section: 'collections' }),
                            )}
                            {step(
                                'Returns and refunds',
                                'Start from the original sale. Return credit and refund are separate. Refunds cannot exceed available credit; cash refunds require an open session.',
                                'sales.view',
                                route('sales.index', { section: 'invoices' }),
                            )}
                            {step(
                                'Close the counter',
                                'Count actual cash, review the difference and close the session. Non-cash payments are excluded.',
                                'registers.view',
                                route('sales.index', { section: 'sessions' }),
                            )}
                        </ol>
                    </section>
                    <section className="bg-card rounded-xl border p-5">
                        <h2 className="mb-4 text-xl font-semibold">Repair · from intake to delivery</h2>
                        <ol className="grid list-inside list-decimal gap-3">
                            {step(
                                'Receive a customer device',
                                'Choose a named customer. Record condition/accessories and acknowledgement; attach private photos from the job. Never enter device passwords or PINs.',
                                'service.intake',
                                route('service.create'),
                            )}
                            {step(
                                'Diagnose and agree scope',
                                'Assign a technician, create an estimate and record customer approval. A changed scope needs a new approved version. Approval is recorded by staff, not electronically signed.',
                                'service.jobs.view',
                                route('service.index'),
                            )}
                            {step(
                                'Reserve and consume parts',
                                'Reservations reduce available stock, not on-hand. Consume only parts used; final invoicing must not issue them again. No stock is needed for labour-only repairs.',
                                'service.jobs.view',
                                route('service.index'),
                            )}
                            {step(
                                'QC and final invoice',
                                'Pass the quality checks, then invoice approved labour and actual parts. Deposits are earmarked collections; allocate them once.',
                                'service.jobs.view',
                                route('service.index'),
                            )}
                            {step(
                                'Collect and deliver',
                                'Collect the balance, mark Ready for Collection and record accessories/customer acknowledgement and warranty. Unpaid delivery requires explicit authority.',
                                'service.jobs.view',
                                route('service.index'),
                            )}
                        </ol>
                    </section>
                </div>
                <section className="bg-card rounded-xl border p-5">
                    <h2 className="font-semibold">Before your first real transaction</h2>
                    <ul className="text-muted-foreground mt-3 list-disc space-y-2 pl-5 text-sm">
                        <li>Billing is tax-exclusive. No GST or tax-compliance claim is made.</li>
                        <li>Payment entries are manual records, not provider verification or external transfers.</li>
                        <li>
                            Posted service invoices and installed parts have no generic correction shortcut. Check charges before invoicing; agree a
                            correction procedure before using the pilot for cases needing one.
                        </li>
                        <li>Use browser Print for A4 or 80 mm receipts. Check paper size, margins and your physical printer before customer use.</li>
                        <li>Invitations and password recovery require configured private mail delivery. This guide sends no messages.</li>
                    </ul>
                </section>
            </div>
        </AppLayout>
    );
}
