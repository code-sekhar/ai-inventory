import { Button } from '@/components/ui/button';
import { Head, Link } from '@inertiajs/react';
type Invoice = {
    reference: string;
    date: string;
    company: { name: string; address?: string; phone?: string };
    branch: { name: string; address?: string };
    customer: { name: string; address?: string; phone?: string } | null;
    seller: string;
    currency: string;
    items: {
        name: string;
        sku: string;
        unit_code: string;
        quantity: string;
        unit_price: string;
        gross: string;
        line_discount: string;
        order_discount: string;
        net: string;
        serials: string[];
    }[];
    gross: string;
    line_discount: string;
    order_discount: string;
    total: string;
    payments: { method: string; amount: string; tendered: string; change_amount: string; reference: string }[];
    balance_at_issue: string;
    notes?: string;
};
export default function PrintInvoice({ invoice: i, thermal }: { invoice: Invoice; thermal: boolean }) {
    return (
        <>
            <Head title={i.reference} />
            <style>{`@media print {@page {size:${thermal ? '80mm 200mm' : 'A4'};margin:${thermal ? '3mm' : '15mm'};} .print-controls {display:none!important;} body{background:white!important;color:black!important;} .print-document{border:0!important;box-shadow:none!important;margin:0!important;padding:0!important;width:100%!important;max-width:none!important;font-variant-ligatures:none;} tr,.receipt-item,.print-summary{break-inside:avoid;} }`}</style>
            <div className="print-controls mx-auto flex max-w-4xl flex-wrap gap-3 p-4">
                <Button onClick={() => window.print()}>Print {thermal ? 'thermal receipt' : 'A4 invoice'}</Button>
                <Button asChild variant="outline">
                    <Link href={route('sales.index', { section: 'invoices' })}>Back to invoices</Link>
                </Button>
                <p className="text-muted-foreground text-xs">
                    Original issue snapshot; later payments and credits are shown in the live invoice history.
                </p>
            </div>
            <article
                className={`print-document mx-auto my-5 border bg-white p-5 text-black shadow-sm ${thermal ? 'w-[80mm] max-w-full text-[11px]' : 'max-w-4xl text-sm'}`}
            >
                <header className="border-b pb-4">
                    <h1 className={thermal ? 'text-lg font-bold' : 'text-2xl font-bold'}>{i.company.name}</h1>
                    <p>{i.company.address}</p>
                    <p>{i.company.phone}</p>
                    <p>
                        {i.branch.name} · {i.branch.address}
                    </p>
                    <h2 className="mt-4 font-semibold">
                        {thermal ? 'Sales receipt' : 'Sales invoice'} · {i.reference}
                    </h2>
                    <p>
                        {i.date} · Seller: {i.seller}
                    </p>
                    <p className="mt-2 font-semibold">Tax-exclusive · No tax/GST compliance claim</p>
                </header>
                <div className="my-4">
                    <p>Customer: {i.customer?.name ?? 'Walk-in'}</p>
                    <p>{i.customer?.address}</p>
                    <p>{i.customer?.phone}</p>
                </div>
                {thermal ? (
                    <div className="grid gap-3">
                        {i.items.map((l, index) => (
                            <section key={index} className="receipt-item border-b pb-2">
                                <p className="font-semibold">{l.name}</p>
                                <p>
                                    {l.quantity} {l.unit_code} × {l.unit_price}
                                </p>
                                <p>
                                    Line discount {l.line_discount} · order allocation {l.order_discount}
                                </p>
                                <p className="text-right font-semibold">{l.net}</p>
                                {l.serials.map((s) => (
                                    <p key={s}>Serial: {s}</p>
                                ))}
                            </section>
                        ))}
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-xs">
                            <thead>
                                <tr className="border-b">
                                    {['Item', 'Quantity', 'Unit price', 'Line discount', 'Order discount', 'Net'].map((t) => (
                                        <th className="p-2" key={t}>
                                            {t}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {i.items.map((l, n) => (
                                    <tr key={n} className="border-b">
                                        <td className="p-2">
                                            {l.name}
                                            <p>{l.sku}</p>
                                            {l.serials.map((s) => (
                                                <p key={s}>Serial: {s}</p>
                                            ))}
                                        </td>
                                        <td>
                                            {l.quantity} {l.unit_code}
                                        </td>
                                        <td>{l.unit_price}</td>
                                        <td>{l.line_discount}</td>
                                        <td>{l.order_discount}</td>
                                        <td>{l.net}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <div className="print-summary mt-4 grid gap-1 text-right">
                    <p>Gross: {i.gross}</p>
                    <p>Line discounts: {i.line_discount}</p>
                    <p>Order discount: {i.order_discount}</p>
                    <p className="text-lg font-bold">
                        Total {i.currency} {i.total}
                    </p>
                </div>
                <section className="print-summary mt-4 border-t pt-3">
                    <h3 className="font-semibold">Manual payment records</h3>
                    {i.payments.map((p, n) => (
                        <div key={n} className="mt-2">
                            <p>
                                {p.method.toUpperCase()}: applied {p.amount}
                            </p>
                            {p.method === 'cash' && (
                                <p>
                                    Cash tendered {p.tendered} · change returned {p.change_amount}
                                </p>
                            )}
                            <p>Reference: {p.reference}</p>
                        </div>
                    ))}
                    <p className="mt-3 font-semibold">Outstanding at issue: {i.balance_at_issue}</p>
                    <p>No external payment provider verification.</p>
                </section>
                {i.notes && <p className="mt-4">{i.notes}</p>}
            </article>
        </>
    );
}
