import { Errors } from '@/components/inventory-ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Field, PageHeading } from '@/components/workspace-ui';
import AppLayout from '@/layouts/app-layout';
import { DocumentData } from '@/types/inventory';
import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
export default function DocumentDetails({ document }: { document: DocumentData }) {
    const [postOpen, setPostOpen] = useState(false);
    const [reverseOpen, setReverseOpen] = useState(false);
    const [key] = useState(() => crypto.randomUUID());
    const posting = useForm({});
    const reversal = useForm({ reason: '', request_key: key });
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Stock documents', href: route('inventory.index', { section: 'documents' }) },
                { title: document.reference, href: route('inventory.documents.show', document.id) },
            ]}
        >
            <Head title={document.reference} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-7">
                <PageHeading
                    eyebrow="Inventory document"
                    title={document.reference}
                    description={`${document.kind === 'negative' ? 'Negative adjustment' : document.kind === 'positive' ? 'Positive adjustment' : document.kind === 'opening' ? 'Opening stock' : document.kind === 'purchase' ? 'Purchase receipt' : 'Reversal'} · ${document.location} · ${document.effective_date}`}
                    action={
                        <div className="flex flex-wrap gap-2">
                            {document.can_post && (
                                <Dialog open={postOpen} onOpenChange={setPostOpen}>
                                    <DialogTrigger asChild>
                                        <Button>Confirm stock update</Button>
                                    </DialogTrigger>
                                    <DialogContent>
                                        <DialogHeader>
                                            <DialogTitle>Confirm this stock update?</DialogTitle>
                                            <DialogDescription>
                                                Posting updates physical stock and the ledger atomically. Posted documents are corrected through
                                                linked reversals.
                                            </DialogDescription>
                                        </DialogHeader>
                                        <p className="text-sm font-semibold">
                                            {document.reference} · {document.location}
                                        </p>
                                        <ul className="max-h-48 overflow-y-auto text-sm">
                                            {document.lines.map((line) => (
                                                <li key={line.id} className="border-b py-2">
                                                    {line.name} · {line.quantity}
                                                </li>
                                            ))}
                                        </ul>
                                        <Errors errors={posting.errors} />
                                        <Button
                                            disabled={posting.processing}
                                            onClick={() =>
                                                posting.post(route('inventory.documents.post', document.id), { onSuccess: () => setPostOpen(false) })
                                            }
                                        >
                                            {posting.processing ? 'Posting…' : 'Confirm posting'}
                                        </Button>
                                    </DialogContent>
                                </Dialog>
                            )}
                            {document.can_reverse && (
                                <Dialog open={reverseOpen} onOpenChange={setReverseOpen}>
                                    <DialogTrigger asChild>
                                        <Button variant="outline">Reverse document</Button>
                                    </DialogTrigger>
                                    <DialogContent>
                                        <DialogHeader>
                                            <DialogTitle>Reverse this posted document?</DialogTitle>
                                            <DialogDescription>
                                                Only the latest unreversed movements can be reversed. Later dependent documents must be reversed
                                                first. The complete document reverses atomically.
                                            </DialogDescription>
                                        </DialogHeader>
                                        <form
                                            className="grid gap-4"
                                            onSubmit={(e) => {
                                                e.preventDefault();
                                                reversal.post(route('inventory.documents.reverse', document.id), {
                                                    onSuccess: () => setReverseOpen(false),
                                                });
                                            }}
                                        >
                                            <Field name="reason" label="Reversal reason" error={reversal.errors.reason}>
                                                <textarea
                                                    id="reason"
                                                    required
                                                    maxLength={1000}
                                                    className="bg-card min-h-24 rounded-md border p-3 text-sm"
                                                    value={reversal.data.reason}
                                                    onChange={(e) => reversal.setData('reason', e.target.value)}
                                                />
                                            </Field>
                                            <Errors errors={reversal.errors} />
                                            <Button type="submit" disabled={reversal.processing}>
                                                {reversal.processing ? 'Reversing…' : 'Confirm reversal'}
                                            </Button>
                                        </form>
                                    </DialogContent>
                                </Dialog>
                            )}
                        </div>
                    }
                />
                <div className="bg-card flex flex-wrap items-center gap-3 rounded-xl border p-5">
                    <Badge variant="secondary">{document.reversed_at ? 'Reversed' : document.state}</Badge>
                    <p className="text-sm">
                        Recorded by {document.actor_name}
                        {document.created_at ? ` · ${new Date(document.created_at).toLocaleString()}` : ''}
                    </p>
                    {document.posted_by_name && <p className="text-muted-foreground text-sm">Posted by {document.posted_by_name}</p>}
                    {document.reversal_of_id && (
                        <Link className="text-primary text-sm underline" href={route('inventory.documents.show', document.reversal_of_id)}>
                            Original document
                        </Link>
                    )}
                    {document.reversal_id && (
                        <Link className="text-primary text-sm underline" href={route('inventory.documents.show', document.reversal_id)}>
                            Compensating reversal
                        </Link>
                    )}
                </div>
                {document.purchase_order_id && (
                    <Link
                        className="text-primary text-sm underline"
                        href={route('purchasing.show', { section: 'orders', id: document.purchase_order_id })}
                    >
                        Source purchase order
                    </Link>
                )}
                <section className="bg-card rounded-xl border p-5">
                    <h2 className="text-muted-foreground text-xs font-semibold">REASON</h2>
                    <p className="mt-2 text-sm whitespace-pre-wrap">{document.reason}</p>
                </section>
                <div className="bg-card overflow-hidden rounded-xl border">
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[660px] text-left text-sm">
                            <thead className="bg-muted/60 text-muted-foreground border-b text-xs">
                                <tr>
                                    <th className="px-5 py-3">Product / serials</th>
                                    <th className="px-5 py-3">Document quantity</th>
                                    <th className="px-5 py-3">On-hand before → after</th>
                                    {document.lines.some((line) => 'value_change' in line) && (
                                        <th className="px-5 py-3">Value change / actual unit cost</th>
                                    )}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {document.lines.map((line) => (
                                    <tr key={line.id}>
                                        <td className="px-5 py-4">
                                            <p className="font-semibold">{line.name}</p>
                                            <p className="text-muted-foreground mt-1 text-xs">{line.sku}</p>
                                            {line.serials.length > 0 && (
                                                <details className="mt-2 text-xs">
                                                    <summary className="text-primary cursor-pointer">{line.serials.length} serial identities</summary>
                                                    <ul className="mt-2 grid gap-1">
                                                        {line.serials.map((serial) => (
                                                            <li key={serial.number}>
                                                                {serial.number}
                                                                {serial.cost !== undefined ? ` · Receipt cost ${serial.cost}` : ''}
                                                            </li>
                                                        ))}
                                                    </ul>
                                                </details>
                                            )}
                                            {line.restore_reversed_serials && (
                                                <p className="text-muted-foreground mt-2 text-xs">Explicit reversed-receipt correction</p>
                                            )}
                                        </td>
                                        <td className="px-5 py-4 font-mono text-xs">{line.quantity}</td>
                                        <td className="px-5 py-4 font-mono text-xs">
                                            {line.before_quantity ?? 'Not posted'} → {line.after_quantity ?? 'Not posted'}
                                        </td>
                                        {'value_change' in line && (
                                            <td className="px-5 py-4 font-mono text-xs">
                                                {line.value_change ?? 'Calculated at posting'}
                                                {line.unit_cost !== null && line.unit_cost !== undefined && (
                                                    <p className="text-muted-foreground mt-1">Unit: {line.unit_cost}</p>
                                                )}
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
                {document.value_change !== undefined && (
                    <div className="bg-card rounded-xl border p-5">
                        <p className="text-muted-foreground text-xs">Server-calculated net inventory value change</p>
                        <p className="mt-2 font-mono text-xl font-semibold">{document.value_change}</p>
                        <p className="text-muted-foreground mt-1 text-xs">
                            Currency display: {document.display_value_change}; exact valuation is retained to 8 decimals.
                        </p>
                    </div>
                )}
                <p className="text-muted-foreground text-xs">
                    {document.state === 'draft'
                        ? 'No stock has moved. Draft input is retained for review; incorrect drafts may be abandoned and recreated.'
                        : 'Posted lines and ledger entries are immutable. Reversals append compensating history.'}
                </p>
            </div>
        </AppLayout>
    );
}
