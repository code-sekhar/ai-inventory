import { RecordTable } from '@/components/platform-table';
import { DepositFields, EstimateEditor, SerialReservationPicker, ServiceAction, ServiceInput, ServiceSelect } from '@/components/service-ui';
import { Button } from '@/components/ui/button';
import { PageHeading } from '@/components/workspace-ui';
import AppLayout from '@/layouts/app-layout';
import { SharedData } from '@/types';
import { EstimateLine, JobDetail } from '@/types/service';
import { Head, Link, router, usePage } from '@inertiajs/react';
export default function JobDetailPage({
    job,
    events,
    estimates,
    reservations,
    consumptions,
    deposits,
    invoice,
    photos,
    options,
    reworks,
}: JobDetail) {
    const { workspace } = usePage<SharedData>().props;
    const can = (p: string) => workspace.permissions.includes(p);
    const terminal = ['Delivered', 'Cancelled'].includes(job.status);
    const current = estimates.data.find((e) => e.id === job.current_estimate_id);
    const parts = current?.lines.filter((l) => l.kind === 'part') ?? [];
    const productName = (id: number) => current?.lines.find((l) => l.product_id === id)?.name ?? `Part ${id}`;
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Service jobs', href: route('service.index') },
                { title: job.reference, href: route('service.show', job.id) },
            ]}
        >
            <Head title={job.reference} />
            <div className="flex min-w-0 flex-1 flex-col gap-6 p-4 md:p-7">
                <PageHeading
                    eyebrow="Service & repair"
                    title={job.reference}
                    description={`${job.customer} · ${job.device}`}
                    action={
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" onClick={() => router.reload()}>
                                Refresh job
                            </Button>
                            {can('service.print') && (
                                <Button asChild variant="outline">
                                    <Link href={route('service.card', job.id)}>Print job card</Link>
                                </Button>
                            )}
                        </div>
                    }
                />
                <div className="bg-card grid gap-4 rounded-xl border p-5 sm:grid-cols-2 lg:grid-cols-4">
                    {[
                        ['Status', job.status],
                        ['Technician', job.technician_name ?? 'Unassigned'],
                        ['Expected delivery', job.expected_date ?? 'Not set'],
                        ['Version', String(job.version)],
                    ].map(([k, v]) => (
                        <div key={k}>
                            <p className="text-muted-foreground text-xs">{k}</p>
                            <p className="mt-1 font-semibold">{v}</p>
                        </div>
                    ))}
                </div>
                <section className="bg-card grid gap-3 rounded-xl border p-5">
                    <h2 className="font-semibold">Intake and customer-owned device</h2>
                    {[
                        ['Complaint', job.complaint],
                        ['Physical condition', job.condition],
                        ['Received accessories', job.accessories],
                        ['Customer-supplied parts (not stock)', job.customer_supplied_parts ?? 'None recorded'],
                        ['Staff-recorded intake acknowledgement', job.acknowledgement],
                    ].map(([k, v]) => (
                        <div key={k}>
                            <p className="text-muted-foreground text-xs">{k}</p>
                            <p className="mt-1 text-sm [overflow-wrap:anywhere] whitespace-pre-wrap">{v}</p>
                        </div>
                    ))}
                    {job.parent_id && (
                        <Link className="text-primary text-sm" href={route('service.show', job.parent_id)}>
                            Original job #{job.parent_id}
                        </Link>
                    )}
                    <p className="text-muted-foreground text-xs">Do not record device passwords, PINs or unlock codes.</p>
                    <div className="flex flex-wrap gap-3">
                        {photos.map((p) => (
                            <a key={p.id} href={p.url} target="_blank" rel="noreferrer" className="text-primary text-sm underline">
                                Private intake photo #{p.id}
                            </a>
                        ))}
                    </div>
                    {!terminal && can('service.photos') && (
                        <ServiceAction
                            job={job}
                            action="photos"
                            title="Attach private intake photos"
                            defaults={{ photos: [], reason: 'Intake documentation' }}
                        >
                            {(d, set) => (
                                <div>
                                    <input
                                        aria-label="Private intake photos"
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        multiple
                                        onChange={(e) => set('photos', Array.from(e.target.files ?? []))}
                                    />
                                    <p className="text-muted-foreground mt-2 text-xs">
                                        JPEG, PNG, WebP only; up to 5MB and 6000px per image, at most 12 per job.
                                    </p>
                                </div>
                            )}
                        </ServiceAction>
                    )}
                </section>
                {!terminal && (
                    <div className="grid gap-4 lg:grid-cols-2">
                        {can('service.assign') && !invoice && (
                            <ServiceAction
                                job={job}
                                action="assign"
                                title="Assign / reassign technician"
                                defaults={{ technician_id: job.technician_id ?? '' }}
                            >
                                {(d, set) => (
                                    <ServiceSelect
                                        name="technician_id"
                                        label="Eligible company/branch technician"
                                        data={d}
                                        set={set}
                                        options={options.technicians.map((t) => ({ value: String(t.id), label: t.name }))}
                                    />
                                )}
                            </ServiceAction>
                        )}
                        {can('service.transition') && (
                            <ServiceAction job={job} action="transition" title="Update workflow status" defaults={{ status: '' }}>
                                {(d, set) => (
                                    <ServiceSelect
                                        name="status"
                                        label="Next status (valid transitions enforced)"
                                        data={d}
                                        set={set}
                                        options={[
                                            'Diagnosing',
                                            'Awaiting Approval',
                                            'Awaiting Parts',
                                            'In Progress',
                                            'Quality Check',
                                            'Ready for Collection',
                                        ].map((s) => ({ value: s, label: s }))}
                                    />
                                )}
                            </ServiceAction>
                        )}
                        {can('service.diagnose') && (
                            <ServiceAction job={job} action="diagnosis" title="Record diagnosis" defaults={{ visibility: 'internal' }}>
                                {(d, set) => (
                                    <ServiceSelect
                                        name="visibility"
                                        label="Note audience"
                                        data={d}
                                        set={set}
                                        options={[
                                            { value: 'internal', label: 'Internal technical note' },
                                            { value: 'customer', label: 'Customer-visible update (record only)' },
                                        ]}
                                    />
                                )}
                            </ServiceAction>
                        )}
                        {can('service.notes') && (
                            <ServiceAction job={job} action="note" title="Add work note / customer update" defaults={{ visibility: 'internal' }}>
                                {(d, set) => (
                                    <ServiceSelect
                                        name="visibility"
                                        label="Note audience"
                                        data={d}
                                        set={set}
                                        options={[
                                            { value: 'internal', label: 'Internal staff note' },
                                            { value: 'customer', label: 'Customer-visible update (no message sent)' },
                                        ]}
                                    />
                                )}
                            </ServiceAction>
                        )}
                    </div>
                )}
                <section className="grid gap-3">
                    <h2 className="text-lg font-semibold">Versioned estimates and recorded approvals</h2>
                    <RecordTable
                        records={estimates}
                        emptyMessage="Create an estimate to propose labour/services and catalog parts."
                        columns={[
                            { title: 'Version', render: (e) => `Version ${e.version}` },
                            {
                                title: 'Scope',
                                render: (e) => (
                                    <div className="grid gap-2">
                                        {e.lines.map((l) => (
                                            <p key={l.product_id} className="text-sm">
                                                {l.name} · {l.kind} · {l.quantity}
                                                {l.amount !== undefined ? ` · ${l.amount}` : ''}
                                            </p>
                                        ))}
                                    </div>
                                ),
                            },
                            {
                                title: 'Total / decision',
                                render: (e) => (
                                    <div>
                                        {e.total !== undefined && (
                                            <p>
                                                {e.currency} {e.total} · tax-exclusive
                                            </p>
                                        )}
                                        <p className="mt-1">
                                            {e.approval ? (e.approval.approved ? 'Approved' : 'Rejected') : 'Awaiting recorded decision'}
                                        </p>
                                        {e.approval && (
                                            <p className="text-muted-foreground mt-1 text-xs">
                                                {e.approval.channel.replaceAll('_', ' ')} · {e.approval.customer_name}
                                            </p>
                                        )}
                                    </div>
                                ),
                            },
                        ]}
                    />
                    {!terminal && !invoice && can('service.estimates') && (
                        <ServiceAction job={job} action="estimate" title="Create new estimate version" defaults={{ lines: [] }}>
                            {(d, set) => (
                                <>
                                    <EstimateEditor
                                        job={job}
                                        lines={d.lines as EstimateLine[]}
                                        onChange={(lines) =>
                                            set(
                                                'lines',
                                                lines.map((l) => ({
                                                    product_id: l.product_id,
                                                    kind: l.kind,
                                                    quantity: l.quantity,
                                                    unit_price: l.unit_price ?? '0',
                                                    name: l.name,
                                                })),
                                            )
                                        }
                                    />
                                    <p className="text-muted-foreground text-xs">
                                        A new version requires new approval. Server totals are calculated when saved. Approved versions are never
                                        edited.
                                    </p>
                                </>
                            )}
                        </ServiceAction>
                    )}
                    {!terminal && !invoice && can('service.approval') && current && !current.approval && (
                        <ServiceAction
                            job={job}
                            action="approval"
                            title="Record customer approval / rejection"
                            defaults={{ estimate_id: current.id, approved: true, channel: 'staff_recorded_in_person', customer_name: job.customer }}
                        >
                            {(d, set) => (
                                <>
                                    <p className="text-sm">
                                        Current estimate version {current.version}. Staff-recorded evidence; no electronic signing is claimed.
                                    </p>
                                    <label className="flex gap-2">
                                        <input type="checkbox" checked={Boolean(d.approved)} onChange={(e) => set('approved', e.target.checked)} />
                                        Customer approved (unchecked = rejected)
                                    </label>
                                    <ServiceSelect
                                        name="channel"
                                        label="Approval evidence channel"
                                        data={d}
                                        set={set}
                                        options={[
                                            { value: 'staff_recorded_in_person', label: 'Staff-recorded in person' },
                                            { value: 'staff_recorded_phone', label: 'Staff-recorded phone approval' },
                                            { value: 'staff_recorded_written', label: 'Staff-recorded written approval' },
                                        ]}
                                    />
                                    <ServiceInput name="customer_name" label="Customer representative" data={d} set={set} />
                                </>
                            )}
                        </ServiceAction>
                    )}
                </section>
                <section className="grid gap-3">
                    <h2 className="text-lg font-semibold">Shop parts and reservations</h2>
                    <p className="text-muted-foreground text-sm">
                        On-hand is physical stock; available excludes active reservations. Reservation holds quantity only, without stock valuation
                        changes.
                    </p>
                    <RecordTable
                        records={reservations}
                        emptyMessage="No reserved parts. Customer-supplied parts stay outside shop inventory."
                        columns={[
                            {
                                title: 'Part / serial',
                                render: (r) => (
                                    <div>
                                        {productName(r.product_id)}
                                        <p className="text-xs">{r.serial_number}</p>
                                    </div>
                                ),
                            },
                            { title: 'Reserved / unconsumed', render: (r) => `${r.quantity} / ${r.remaining}` },
                            { title: 'State', render: (r) => r.state },
                        ]}
                    />
                    {!terminal && !invoice && can('service.parts.reserve') && current?.approval?.approved && (
                        <ServiceAction
                            job={job}
                            action="reserve"
                            title="Reserve approved parts"
                            defaults={{ product_id: '', quantity: '1', serial_ids: [] }}
                        >
                            {(d, set) => (
                                <>
                                    <ServiceSelect
                                        name="product_id"
                                        label="Approved catalog part"
                                        data={d}
                                        set={(k, v) => {
                                            set(k, v);
                                            set('serial_ids', []);
                                        }}
                                        options={parts.map((l) => ({ value: String(l.product_id), label: `${l.name} · approved ${l.quantity}` }))}
                                    />
                                    <ServiceInput name="quantity" label="Quantity to reserve" data={d} set={set} />
                                    {parts.find((l) => String(l.product_id) === String(d.product_id))?.product_type === 'serial' && (
                                        <SerialReservationPicker
                                            job={job}
                                            productId={String(d.product_id)}
                                            value={d.serial_ids as number[]}
                                            onChange={(v) => set('serial_ids', v)}
                                        />
                                    )}{' '}
                                </>
                            )}
                        </ServiceAction>
                    )}
                    {!terminal && !invoice && (
                        <div className="grid gap-4 lg:grid-cols-2">
                            {can('service.parts.release') && (
                                <ServiceAction job={job} action="release" title="Release unused reservation" defaults={{ reservation_id: '' }}>
                                    {(d, set) => (
                                        <ServiceSelect
                                            name="reservation_id"
                                            label="Active reservation"
                                            data={d}
                                            set={set}
                                            options={reservations.data
                                                .filter((r) => r.state === 'active')
                                                .map((r) => ({
                                                    value: String(r.id),
                                                    label: `${productName(r.product_id)} · ${r.remaining} · ${r.serial_number ?? 'ordinary stock'}`,
                                                }))}
                                        />
                                    )}
                                </ServiceAction>
                            )}
                            {can('service.parts.consume') && (
                                <ServiceAction
                                    job={job}
                                    action="consume"
                                    title="Consume reserved parts"
                                    defaults={{ reservation_id: '', quantity: '1', installed: false }}
                                >
                                    {(d, set) => (
                                        <>
                                            <ServiceSelect
                                                name="reservation_id"
                                                label="Active job reservation"
                                                data={d}
                                                set={set}
                                                options={reservations.data
                                                    .filter((r) => r.state === 'active')
                                                    .map((r) => ({
                                                        value: String(r.id),
                                                        label: `${productName(r.product_id)} · unconsumed ${r.remaining} · ${r.serial_number ?? ''}`,
                                                    }))}
                                            />
                                            <ServiceInput name="quantity" label="Quantity to consume" data={d} set={set} />
                                            {can('service.parts.install') && (
                                                <label className="flex gap-2">
                                                    <input
                                                        type="checkbox"
                                                        checked={Boolean(d.installed)}
                                                        onChange={(e) => set('installed', e.target.checked)}
                                                    />
                                                    Mark installed / used immediately
                                                </label>
                                            )}
                                            <p className="text-muted-foreground text-xs">
                                                Requires approved scope and In Progress status. This is the physical stock issue; invoicing will not
                                                deduct it again.
                                            </p>
                                        </>
                                    )}
                                </ServiceAction>
                            )}
                        </div>
                    )}
                    <RecordTable
                        records={consumptions}
                        emptyMessage="No parts have been physically consumed."
                        columns={[
                            {
                                title: 'Consumed part / serials',
                                render: (c) => (
                                    <div>
                                        {productName(c.product_id)}
                                        {c.serials.map((s) => (
                                            <p key={s.id} className="text-xs">
                                                {s.number}
                                            </p>
                                        ))}
                                    </div>
                                ),
                            },
                            { title: 'Consumed / returned', render: (c) => `${c.quantity} / ${c.returned_quantity}` },
                            { title: 'Use state', render: (c) => (c.installed ? 'Installed / used' : 'Not marked installed') },
                            { title: 'Authorized actual value', render: (c) => c.value ?? 'Restricted' },
                        ]}
                    />
                    {!terminal && !invoice && (
                        <div className="grid gap-4 lg:grid-cols-2">
                            {can('service.parts.install') && (
                                <ServiceAction
                                    job={job}
                                    action="install"
                                    title="Mark consumed part installed / used"
                                    defaults={{ consumption_id: '' }}
                                >
                                    {(d, set) => (
                                        <ServiceSelect
                                            name="consumption_id"
                                            label="Consumed part"
                                            data={d}
                                            set={set}
                                            options={consumptions.data
                                                .filter((c) => !c.installed)
                                                .map((c) => ({
                                                    value: String(c.id),
                                                    label: `${productName(c.product_id)} · consumed ${c.quantity}`,
                                                }))}
                                        />
                                    )}
                                </ServiceAction>
                            )}
                            {can('service.parts.return') && (
                                <ServiceAction
                                    job={job}
                                    action="part-return"
                                    title="Return unused uninstalled part"
                                    defaults={{ consumption_id: '', quantity: '1', serial_ids: [] }}
                                >
                                    {(d, set) => (
                                        <>
                                            <ServiceSelect
                                                name="consumption_id"
                                                label="Original consumption"
                                                data={d}
                                                set={set}
                                                options={consumptions.data
                                                    .filter((c) => !c.installed)
                                                    .map((c) => ({
                                                        value: String(c.id),
                                                        label: `${productName(c.product_id)} · consumed ${c.quantity}, returned ${c.returned_quantity}`,
                                                    }))}
                                            />
                                            <ServiceInput name="quantity" label="Unused quantity to restore" data={d} set={set} />
                                            {consumptions.data
                                                .find((c) => String(c.id) === String(d.consumption_id))
                                                ?.serials.map((s) => (
                                                    <label className="flex gap-2 text-sm" key={s.id}>
                                                        <input
                                                            type="checkbox"
                                                            checked={(d.serial_ids as number[]).includes(s.id)}
                                                            onChange={(e) =>
                                                                set(
                                                                    'serial_ids',
                                                                    e.target.checked
                                                                        ? [...(d.serial_ids as number[]), s.id]
                                                                        : (d.serial_ids as number[]).filter((id) => id !== s.id),
                                                                )
                                                            }
                                                        />
                                                        {s.number}
                                                    </label>
                                                ))}
                                            <p className="text-muted-foreground text-xs">
                                                Only unused/uninstalled parts. Original issued cost is restored; installed or invoiced parts require a
                                                separate service-aware correction.
                                            </p>
                                        </>
                                    )}
                                </ServiceAction>
                            )}
                        </div>
                    )}
                </section>
                {can('service.finance.view') && (
                    <section className="grid gap-3">
                        <h2 className="text-lg font-semibold">Deposits, invoice and settlement</h2>
                        <p className="text-muted-foreground text-sm">
                            Earmarks lock existing collection credit to this job. Releasing a deposit is not a refund; manual refunds remain
                            separately authorized.
                        </p>
                        {deposits && (
                            <RecordTable
                                records={deposits}
                                emptyMessage="No collections are earmarked to this job."
                                columns={[
                                    { title: 'Collection', render: (d) => `Collection #${d.collection_id}` },
                                    { title: 'Earmarked originally', render: (d) => d.amount },
                                    { title: 'Remaining locked', render: (d) => d.remaining },
                                    { title: 'Allocated / released', render: (d) => `${d.allocated} / ${d.released}` },
                                ]}
                            />
                        )}
                        {!terminal && !invoice && can('service.deposits') && (
                            <ServiceAction
                                job={job}
                                action="deposit"
                                title="Record and earmark deposit"
                                defaults={{ amount: '', method: 'upi', session_id: '', tendered: '', reference: '', collection_id: '' }}
                            >
                                {(d, set) => <DepositFields job={job} sessions={options.sessions} data={d} set={set} />}
                            </ServiceAction>
                        )}
                        {!terminal && can('service.deposits') && (
                            <ServiceAction
                                job={job}
                                action="deposit-release"
                                title="Release remaining earmarked credit"
                                defaults={{ deposit_id: '' }}
                            >
                                {(d, set) => (
                                    <ServiceSelect
                                        name="deposit_id"
                                        label="Remaining job deposit"
                                        data={d}
                                        set={set}
                                        options={(deposits?.data ?? []).map((v) => ({
                                            value: String(v.id),
                                            label: `Collection #${v.collection_id} · remaining ${v.remaining}`,
                                        }))}
                                    />
                                )}
                            </ServiceAction>
                        )}
                        {invoice ? (
                            <div className="bg-card rounded-xl border p-4">
                                <Link className="text-primary font-semibold" href={route('sales.show', { section: 'invoices', id: invoice.id })}>
                                    {invoice.reference}
                                </Link>
                                <p className="mt-2 text-sm">
                                    Charges {invoice.total} · allocated collections {invoice.collected_amount} · outstanding {invoice.outstanding}
                                </p>
                                <p className="text-muted-foreground mt-2 text-xs">
                                    Job parts were already issued. Generic POS returns are blocked; posted service invoice correction is not supported
                                    here.
                                </p>
                                {invoice.outstanding !== '0.00' && can('collections.create') && can('collections.view') && (
                                    <Button asChild variant="outline" className="mt-3">
                                        <Link href={route('sales.create', { section: 'collections' })}>Record remaining collection</Link>
                                    </Button>
                                )}
                            </div>
                        ) : (
                            !terminal &&
                            can('service.invoice') && (
                                <ServiceAction job={job} action="invoice" title="Post final approved service invoice">
                                    <p className="text-sm">
                                        Passing QC is required. Approved labour/services and actual net consumed parts are billed once; earmarked
                                        deposits allocate once.
                                    </p>
                                </ServiceAction>
                            )
                        )}
                        {can('refunds.post') && (
                            <Button asChild variant="outline" className="w-fit">
                                <Link href={route('sales.create', { section: 'refunds' })}>Record authorized manual refund</Link>
                            </Button>
                        )}
                    </section>
                )}
                <section className="grid gap-3">
                    <h2 className="text-lg font-semibold">Quality check, delivery and warranty</h2>
                    <p className="text-sm">
                        QC: {job.qc ? (job.qc.passed ? 'Passed' : 'Failed / incomplete') : 'Not recorded'}. {job.qc?.reason}
                    </p>
                    {!terminal && can('service.qc') && (
                        <ServiceAction
                            job={job}
                            action="qc"
                            title="Record quality check"
                            defaults={{ checklist: { functional: false, safety: false, accessories: false, cleanliness: false } }}
                        >
                            {(d, set) => (
                                <div className="grid gap-2">
                                    {['functional', 'safety', 'accessories', 'cleanliness'].map((k) => (
                                        <label className="flex gap-2 text-sm capitalize" key={k}>
                                            <input
                                                type="checkbox"
                                                checked={Boolean((d.checklist as Record<string, boolean>)[k])}
                                                onChange={(e) =>
                                                    set('checklist', { ...(d.checklist as Record<string, boolean>), [k]: e.target.checked })
                                                }
                                            />
                                            {k} check passed
                                        </label>
                                    ))}
                                </div>
                            )}
                        </ServiceAction>
                    )}
                    {!terminal && can('service.deliver') && (
                        <ServiceAction
                            job={job}
                            action="deliver"
                            title="Record delivery acknowledgement"
                            defaults={{ accessory_checklist: '', acknowledgement: '', warranty_days: '0', warranty_terms: '', credit_reason: '' }}
                        >
                            {(d, set) => (
                                <>
                                    <ServiceInput name="accessory_checklist" label="Delivery accessories checklist" data={d} set={set} />
                                    <ServiceInput name="acknowledgement" label="Customer acknowledgement name (staff-recorded)" data={d} set={set} />
                                    <ServiceInput name="warranty_days" label="Warranty duration in days" data={d} set={set} />
                                    <ServiceInput name="warranty_terms" label="Service warranty terms" data={d} set={set} />
                                    {can('service.deliver_credit') && (
                                        <ServiceInput name="credit_reason" label="Explicit unpaid-credit delivery reason" data={d} set={set} />
                                    )}
                                    <p className="text-muted-foreground text-xs">
                                        Ready status, passing QC, final invoice, released unused reservations and settled earmarks are required.
                                        Balance must be settled unless credit delivery is authorized.
                                    </p>
                                </>
                            )}
                        </ServiceAction>
                    )}
                    {job.delivery && (
                        <p className="text-sm">
                            Delivered to {job.delivery.acknowledged_by}. Accessories: {job.delivery.accessories}. Warranty starts {job.warranty_start}
                            , {job.warranty_days} days. {job.warranty_terms}
                        </p>
                    )}
                    {terminal && can('service.rework') && (
                        <ServiceAction job={job} action="rework" title="Create linked rework job" defaults={{ accessories: '', acknowledgement: '' }}>
                            {(d, set) => (
                                <>
                                    <ServiceInput name="accessories" label="Accessories received again" data={d} set={set} />
                                    <ServiceInput name="acknowledgement" label="New intake acknowledgement" data={d} set={set} />
                                    <p className="text-muted-foreground text-xs">
                                        The original remains terminal. Warranty labels grant no automatic free parts or charges.
                                    </p>
                                </>
                            )}
                        </ServiceAction>
                    )}
                    {!terminal && !invoice && can('service.cancel') && (
                        <ServiceAction job={job} action="cancel" title="Cancel and release unused commitments">
                            <p className="text-sm">
                                Consumed parts must first be settled through explicit unused returns. Reservations and remaining deposits release with
                                history; no automatic refund occurs.
                            </p>
                        </ServiceAction>
                    )}
                </section>
                <section className="grid gap-3">
                    {reworks.total > 0 && (
                        <>
                            <h2 className="text-lg font-semibold">Linked rework jobs</h2>
                            <RecordTable
                                records={reworks}
                                emptyMessage="No authorized linked jobs."
                                columns={[
                                    {
                                        title: 'Job',
                                        render: (j) => (
                                            <Link className="text-primary" href={route('service.show', j.id)}>
                                                {j.reference}
                                            </Link>
                                        ),
                                    },
                                    { title: 'Status', render: (j) => j.status },
                                    { title: 'Customer', render: (j) => j.customer },
                                ]}
                            />
                        </>
                    )}
                    <h2 className="text-lg font-semibold">Append-only job history</h2>
                    <RecordTable
                        records={events}
                        emptyMessage="No history records."
                        columns={[
                            { title: 'Action / audience', render: (e) => `${e.action} · ${e.visibility}` },
                            { title: 'Reason / note', render: (e) => <p className="max-w-md whitespace-pre-wrap">{e.reason}</p> },
                            {
                                title: 'Staff / recorded',
                                render: (e) => (
                                    <div>
                                        {e.actor_name}
                                        <p className="text-muted-foreground text-xs">{e.created_at}</p>
                                    </div>
                                ),
                            },
                        ]}
                    />
                </section>
            </div>
        </AppLayout>
    );
}
