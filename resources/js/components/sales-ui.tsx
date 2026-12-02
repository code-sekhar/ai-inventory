import { RecordTable } from '@/components/platform-table';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { SalePage, SaleRecord } from '@/types/sales';
import { Link } from '@inertiajs/react';
import { useState } from 'react';
export function SaleTable({ records, section }: { records: SalePage; section: string }) {
    return (
        <RecordTable
            records={records}
            emptyMessage="No records in your authorized branch context."
            columns={[
                {
                    title: 'Record',
                    render: (r: SaleRecord) => (
                        <Link
                            className="text-primary font-semibold hover:underline"
                            href={
                                section === 'carts'
                                    ? route('pos.index', { cart_id: r.id })
                                    : route('sales.show', { section: ['receivables', 'reports'].includes(section) ? 'invoices' : section, id: r.id })
                            }
                        >
                            {r.reference ?? r.name ?? `#${r.id}`}
                        </Link>
                    ),
                },
                {
                    title: 'Customer / cashier',
                    render: (r: SaleRecord) =>
                        r.customer_snapshot?.name ?? r.cashier_name ?? r.code ?? (r.customer_id ? `Customer #${r.customer_id}` : 'Walk-in / —'),
                },
                { title: 'Status', render: (r: SaleRecord) => r.state ?? (r.is_active ? 'Active' : 'Inactive') },
                { title: 'Total / amount', render: (r: SaleRecord) => r.total ?? r.amount ?? r.expected_cash ?? '—' },
                { title: 'Outstanding / credit', render: (r: SaleRecord) => r.outstanding ?? r.unallocated_amount ?? r.variance ?? '—' },
            ]}
        />
    );
}
export async function salesJson(url: string, data?: unknown) {
    const token = decodeURIComponent(
        document.cookie
            .split('; ')
            .find((s) => s.startsWith('XSRF-TOKEN='))
            ?.split('=')
            .slice(1)
            .join('=') ?? '',
    );
    const r = await fetch(url, {
        method: data ? 'POST' : 'GET',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', ...(data ? { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token } : {}) },
        ...(data ? { body: JSON.stringify(data) } : {}),
    });
    const json = await r.json();
    if (!r.ok) {
        throw new Error(
            Object.values(json.errors ?? { error: json.message ?? 'Unable to load records.' })
                .flat()
                .join(' '),
        );
    }
    return json;
}
export function SaleLookup({
    resource,
    value,
    onSelect,
    extra = {},
    emptyLabel = 'None / walk-in',
}: {
    resource: string;
    value: string;
    onSelect: (r: SaleRecord | null) => void;
    extra?: Record<string, string>;
    emptyLabel?: string;
}) {
    const [search, setSearch] = useState('');
    const [items, setItems] = useState<SaleRecord[]>([]);
    const [error, setError] = useState('');
    const [loading, setLoading] = useState(false);
    return (
        <div className="grid gap-2">
            <div className="flex gap-2">
                <Input
                    aria-label={`Search ${resource}`}
                    placeholder={`Search ${resource}…`}
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                />
                <Button
                    type="button"
                    variant="outline"
                    disabled={loading}
                    onClick={async () => {
                        setLoading(true);
                        setError('');
                        try {
                            setItems(await salesJson(route('pos.search', { resource, search, ...extra })));
                        } catch (e) {
                            setError(String(e));
                        } finally {
                            setLoading(false);
                        }
                    }}
                >
                    {loading ? 'Loading…' : 'Find'}
                </Button>
            </div>
            <select
                aria-label={`Select ${resource}`}
                className="bg-card min-w-0 rounded border p-2"
                value={value}
                onChange={(e) => onSelect(items.find((i) => String(i.id) === e.target.value) ?? null)}
            >
                <option value="">{emptyLabel}</option>
                {value && !items.some((i) => String(i.id) === value) && <option value={value}>Selected #{value}</option>}
                {items.map((i) => (
                    <option key={i.id} value={i.id}>
                        {i.reference ?? `${i.code} · ${i.name}`}
                        {i.outstanding ? ` · unpaid ${i.outstanding}` : ''}
                    </option>
                ))}
            </select>
            {value && (
                <Button type="button" size="sm" variant="ghost" onClick={() => onSelect(null)}>
                    Clear selection #{value}
                </Button>
            )}
            {error && (
                <p role="alert" className="text-destructive text-sm">
                    {error}
                </p>
            )}
        </div>
    );
}
