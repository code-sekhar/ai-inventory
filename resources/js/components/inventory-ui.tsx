import { RecordTable } from '@/components/platform-table';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { SharedData } from '@/types';
import { StockFilters, StockPage, StockRow } from '@/types/inventory';
import { Link, useForm, usePage } from '@inertiajs/react';

export function Errors({ errors }: { errors: Record<string, string | undefined> }) {
    const messages = Object.entries(errors).filter(([, message]) => message);
    return messages.length ? (
        <div role="alert" className="border-destructive/30 bg-destructive/5 text-destructive grid gap-1 rounded-lg border p-3 text-sm">
            {messages.map(([field, message]) => (
                <p key={field}>{message}</p>
            ))}
        </div>
    ) : null;
}
export function StockFilterBar({
    filters,
    url,
    locations = [],
    statuses = [],
    productTypes = false,
    kinds = false,
}: {
    filters: StockFilters;
    url: string;
    locations?: { id: number; name: string }[];
    statuses?: string[];
    productTypes?: boolean;
    kinds?: boolean;
}) {
    const form = useForm(filters);
    return (
        <form
            className="bg-card flex flex-wrap items-center gap-3 rounded-xl border p-4"
            onSubmit={(event) => {
                event.preventDefault();
                form.get(url, { preserveScroll: true, preserveState: true });
            }}
        >
            <Input
                aria-label="Search records"
                className="min-w-40 flex-1 md:max-w-sm"
                placeholder="Search records…"
                value={form.data.search}
                maxLength={160}
                onChange={(e) => form.setData('search', e.target.value)}
            />
            {locations.length > 0 && (
                <select
                    aria-label="Filter location"
                    className="bg-card h-9 max-w-52 rounded-md border px-2 text-xs"
                    value={form.data.location_id}
                    onChange={(e) => form.setData('location_id', e.target.value)}
                >
                    <option value="">All allowed locations</option>
                    {locations.map((l) => (
                        <option key={l.id} value={l.id}>
                            {l.name}
                        </option>
                    ))}
                </select>
            )}
            {statuses.length > 0 && (
                <select
                    aria-label="Filter status"
                    className="bg-card h-9 rounded-md border px-2 text-xs"
                    value={form.data.status}
                    onChange={(e) => form.setData('status', e.target.value)}
                >
                    <option value="">All statuses</option>
                    {statuses.map((status) => (
                        <option key={status} value={status}>
                            {status.replaceAll('_', ' ')}
                        </option>
                    ))}
                </select>
            )}
            {productTypes && (
                <select
                    aria-label="Product type"
                    className="bg-card h-9 rounded-md border px-2 text-xs"
                    value={form.data.type}
                    onChange={(e) => form.setData('type', e.target.value)}
                >
                    <option value="">All product types</option>
                    <option value="stock">Stock</option>
                    <option value="serial">Serial-tracked</option>
                    <option value="service">Non-stock service</option>
                </select>
            )}
            {kinds && (
                <select
                    aria-label="Document type"
                    className="bg-card h-9 rounded-md border px-2 text-xs"
                    value={form.data.kind}
                    onChange={(e) => form.setData('kind', e.target.value)}
                >
                    <option value="">All document types</option>
                    {['opening', 'positive', 'negative', 'purchase', 'sale', 'sale_return', 'service_issue', 'service_return', 'reversal'].map(
                        (kind) => (
                            <option key={kind} value={kind}>
                                {kind}
                            </option>
                        ),
                    )}
                </select>
            )}
            <select
                aria-label="Sort records"
                className="bg-card h-9 rounded-md border px-2 text-xs"
                value={form.data.sort}
                onChange={(e) => form.setData('sort', e.target.value)}
            >
                <option value="newest">Newest first</option>
                <option value="oldest">Oldest first</option>
                {productTypes && (
                    <>
                        <option value="name">Name</option>
                        <option value="sku">SKU</option>
                    </>
                )}
            </select>
            <Button variant="outline" type="submit" disabled={form.processing}>
                {form.processing ? 'Loading…' : 'Apply'}
            </Button>
            <Errors errors={form.errors} />
        </form>
    );
}
export function StockTable({ records, section }: { records: StockPage; section: string }) {
    const { workspace } = usePage<SharedData>().props;
    const can = (p: string) => workspace.permissions.includes(p);
    const valuation = can('products.view_cost') && can('inventory.view_valuation');
    const productName = (row: StockRow) => (
        <div>
            {can('products.view') && row.product_id ? (
                <Link className="text-primary font-semibold hover:underline" href={route('products.show', row.product_id)}>
                    {row.name}
                </Link>
            ) : (
                <p className="font-semibold">{row.name}</p>
            )}
            <p className="text-muted-foreground mt-1 text-xs">{row.sku}</p>
        </div>
    );
    const columns =
        section === 'documents'
            ? [
                  {
                      title: 'Document',
                      render: (row: StockRow) => (
                          <Link className="text-primary font-medium hover:underline" href={route('inventory.documents.show', row.id)}>
                              {row.reference}
                          </Link>
                      ),
                  },
                  {
                      title: 'Type / status',
                      render: (row: StockRow) => (
                          <div className="grid gap-1">
                              <span className="capitalize">
                                  {row.kind} {row.kind === 'positive' || row.kind === 'negative' ? 'adjustment' : ''}
                              </span>
                              <Badge variant="secondary">{row.reversed_at ? 'Reversed' : row.state}</Badge>
                          </div>
                      ),
                  },
                  { title: 'Location', render: (row: StockRow) => row.location },
                  { title: 'Effective date', render: (row: StockRow) => row.effective_date },
                  { title: 'Recorded by', render: (row: StockRow) => row.actor_name },
              ]
            : section === 'serials'
              ? [
                    {
                        title: 'Serial',
                        render: (row: StockRow) =>
                            can('inventory.ledger.view') ? (
                                <Link className="text-primary font-medium hover:underline" href={route('inventory.serials.show', row.id)}>
                                    {row.number}
                                </Link>
                            ) : (
                                <span className="font-medium">{row.number}</span>
                            ),
                    },
                    { title: 'Product', render: productName },
                    { title: 'Location', render: (row: StockRow) => row.location },
                    {
                        title: 'State',
                        render: (row: StockRow) => (
                            <Badge variant="secondary">{row.receipt_reversed ? 'Receipt reversed' : row.state?.replaceAll('_', ' ')}</Badge>
                        ),
                    },
                    ...(valuation ? [{ title: 'Actual receipt cost', render: (row: StockRow) => row.receipt_cost }] : []),
                ]
              : section === 'ledger'
                ? [
                      {
                          title: 'Source / product',
                          render: (row: StockRow) => (
                              <div>
                                  <Link className="text-primary text-xs hover:underline" href={route('inventory.documents.show', row.document_id)}>
                                      {row.reference}
                                  </Link>
                                  <div className="mt-2">{productName(row)}</div>
                              </div>
                          ),
                      },
                      {
                          title: 'Location / serial',
                          render: (row: StockRow) => (
                              <div>
                                  {row.location}
                                  <p className="text-muted-foreground mt-1 text-xs">{row.serial ?? '—'}</p>
                              </div>
                          ),
                      },
                      { title: 'Quantity change', render: (row: StockRow) => <span className="font-mono text-xs">{row.quantity_delta}</span> },
                      { title: 'Resulting on-hand', render: (row: StockRow) => <span className="font-mono text-xs">{row.resulting_quantity}</span> },
                      ...(valuation
                          ? [
                                {
                                    title: 'Value change / result',
                                    render: (row: StockRow) => (
                                        <div className="font-mono text-xs">
                                            {row.value_delta}
                                            <p className="text-muted-foreground mt-1">→ {row.resulting_value}</p>
                                        </div>
                                    ),
                                },
                            ]
                          : []),
                      {
                          title: 'Recorded',
                          render: (row: StockRow) => (
                              <div className="text-xs">
                                  {row.created_at && new Date(row.created_at).toLocaleString()}
                                  <p className="text-muted-foreground mt-1">{row.actor_name}</p>
                                  {row.reverses_entry_id && <p className="mt-1">Reverses entry #{row.reverses_entry_id}</p>}
                              </div>
                          ),
                      },
                  ]
                : [
                      { title: 'Product', render: productName },
                      {
                          title: 'Branch / location',
                          render: (row: StockRow) => (
                              <div>
                                  {row.location}
                                  <p className="text-muted-foreground mt-1 text-xs">{row.branch}</p>
                              </div>
                          ),
                      },
                      { title: 'Physical on-hand', render: (row: StockRow) => <span className="font-mono text-xs">{row.quantity}</span> },
                      {
                          title: 'Reserved / available',
                          render: (row: StockRow) => (
                              <span className="font-mono text-xs">
                                  {row.reserved ?? '0.000000'} / {row.available ?? row.quantity}
                              </span>
                          ),
                      },
                      {
                          title: 'Low-stock threshold',
                          render: (row: StockRow) => (
                              <div className="grid gap-1">
                                  <span className="font-mono text-xs">{row.low_stock_threshold}</span>
                                  {row.low_stock && (
                                      <Badge className="w-fit bg-amber-500/10 text-amber-700 dark:text-amber-300" variant="secondary">
                                          Low stock
                                      </Badge>
                                  )}
                              </div>
                          ),
                      },
                      ...(valuation
                          ? [
                                {
                                    title: 'Inventory value / average',
                                    render: (row: StockRow) => (
                                        <div className="font-mono text-xs">
                                            {row.value}
                                            <p className="text-muted-foreground mt-1">
                                                {row.type === 'serial' ? 'Actual cost per serial' : `Avg: ${row.average_cost}`}
                                            </p>
                                        </div>
                                    ),
                                },
                            ]
                          : []),
                  ];
    return (
        <RecordTable
            records={records}
            columns={columns}
            emptyMessage={
                section === 'ledger'
                    ? 'Posted stock movements will appear here.'
                    : section === 'documents'
                      ? 'Create an opening-stock or adjustment draft to begin.'
                      : section === 'serials'
                        ? 'Serial identities appear after a serial receipt is posted.'
                        : 'No stock products match the allowed locations and filters.'
            }
        />
    );
}
