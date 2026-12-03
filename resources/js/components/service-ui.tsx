import { Errors } from '@/components/inventory-ui';
import { salesJson } from '@/components/sales-ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Field } from '@/components/workspace-ui';
import { EstimateLine, Job } from '@/types/service';
import { FormDataConvertible } from '@inertiajs/core';
import { useForm } from '@inertiajs/react';
import { createContext, ReactNode, useContext, useState } from 'react';
const ServiceFormContext = createContext<{ prefix: string; errors: Partial<Record<string, string>> }>({ prefix: 'service', errors: {} });
export type ServiceData = Record<string, FormDataConvertible>;
export function ServiceAction({
    job,
    action,
    title,
    defaults = {},
    children,
}: {
    job: Job;
    action: string;
    title: string;
    defaults?: ServiceData;
    children?: ReactNode | ((data: ServiceData, set: (key: string, value: FormDataConvertible) => void) => ReactNode);
}) {
    const f = useForm<ServiceData>({ request_key: crypto.randomUUID(), version: job.version, reason: '', ...defaults });
    f.transform((d) => ({
        ...d,
        version: job.version,
        ...(action === 'estimate'
            ? {
                  lines: (d.lines as EstimateLine[]).map((l) => ({
                      product_id: l.product_id,
                      kind: l.kind,
                      quantity: l.quantity,
                      unit_price: l.unit_price ?? '0',
                  })),
              }
            : {}),
    }));
    return (
        <details className="bg-card rounded-xl border p-4">
            <summary className="cursor-pointer font-semibold">{title}</summary>
            <form
                className="mt-4 grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (window.confirm(`${title}? This action is recorded in job history.`)) {
                        f.post(route('service.action', { id: job.id, action }), {
                            preserveScroll: true,
                            onSuccess: () => f.setData('request_key', crypto.randomUUID()),
                        });
                    }
                }}
            >
                <ServiceFormContext.Provider value={{ prefix: action, errors: f.errors }}>
                    <Errors errors={f.errors} />
                    {typeof children === 'function' ? children(f.data, (k, v) => f.setData(k, v)) : children}
                    <Field
                        name={`${action}-reason`}
                        label={['note', 'diagnosis'].includes(action) ? 'Note / diagnosis' : 'Reason / record'}
                        error={f.errors.reason}
                    >
                        <textarea
                            id={`${action}-reason`}
                            required
                            maxLength={2000}
                            className="bg-card min-h-20 w-full rounded border p-3 text-sm"
                            value={String(f.data.reason)}
                            onChange={(e) => f.setData('reason', e.target.value)}
                        />
                    </Field>
                    <Button className="w-fit" disabled={f.processing}>
                        {f.processing ? 'Recording…' : title}
                    </Button>
                </ServiceFormContext.Provider>
            </form>
        </details>
    );
}
export function ServiceInput({
    name,
    label,
    data,
    set,
    type = 'text',
}: {
    name: string;
    label: string;
    data: ServiceData;
    set: (k: string, v: FormDataConvertible) => void;
    type?: string;
}) {
    const context = useContext(ServiceFormContext);
    const fieldId = `${context.prefix}-${name}`;
    return (
        <Field name={fieldId} label={label} error={context.errors[name]}>
            <Input id={fieldId} type={type} value={String(data[name] ?? '')} onChange={(e) => set(name, e.target.value)} />
        </Field>
    );
}
export function ServiceSelect({
    name,
    label,
    data,
    set,
    options,
}: {
    name: string;
    label: string;
    data: ServiceData;
    set: (k: string, v: FormDataConvertible) => void;
    options: { value: string; label: string }[];
}) {
    const context = useContext(ServiceFormContext);
    const fieldId = `${context.prefix}-${name}`;
    return (
        <Field name={fieldId} label={label} error={context.errors[name]}>
            <select
                id={fieldId}
                className="bg-card max-w-full rounded border p-2"
                value={String(data[name] ?? '')}
                onChange={(e) => set(name, e.target.value)}
            >
                <option value="">Select…</option>
                {options.map((o) => (
                    <option key={o.value} value={o.value}>
                        {o.label}
                    </option>
                ))}
            </select>
        </Field>
    );
}
export function EstimateEditor({ job, lines, onChange }: { job: Job; lines: EstimateLine[]; onChange: (l: EstimateLine[]) => void }) {
    const [search, setSearch] = useState('');
    const [results, setResults] = useState<{ id: number; name: string; sku: string; type: string; selling_price: string }[]>([]);
    const [error, setError] = useState('');
    const [loading, setLoading] = useState(false);
    return (
        <div className="grid gap-3">
            <div className="flex gap-2">
                <Input
                    aria-label="Search estimate products"
                    placeholder="Search catalog parts or services…"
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
                            setResults(await salesJson(route('service.products', { job_id: job.id, search })));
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
            {error && (
                <p role="alert" className="text-destructive text-sm">
                    {error}
                </p>
            )}
            {results.map((p) => (
                <Button
                    key={p.id}
                    type="button"
                    variant="outline"
                    className="h-auto justify-start text-left whitespace-normal"
                    onClick={() => {
                        if (!lines.some((l) => l.product_id === p.id)) {
                            onChange([
                                ...lines,
                                {
                                    product_id: p.id,
                                    name: p.name,
                                    kind: p.type === 'service' ? 'labour' : 'part',
                                    quantity: '1',
                                    unit_price: p.selling_price,
                                },
                            ]);
                        }
                    }}
                >
                    {p.sku} · {p.name} · {p.type}
                </Button>
            ))}
            {!lines.length && (
                <p className="text-muted-foreground text-sm">
                    Add approved-scope candidates from the catalog. Customer-supplied parts are intake notes, never shop stock.
                </p>
            )}
            {lines.map((line, index) => (
                <div key={line.product_id} className="grid gap-2 rounded border p-3">
                    <div className="flex justify-between gap-3">
                        <p className="font-medium">{line.name ?? `Catalog item ${line.product_id}`}</p>
                        <Button variant="ghost" type="button" onClick={() => onChange(lines.filter((_, i) => i !== index))}>
                            Remove
                        </Button>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-3">
                        <select
                            aria-label={`Charge type ${index + 1}`}
                            className="bg-card rounded border p-2"
                            value={line.kind}
                            onChange={(e) => onChange(lines.map((l, i) => (i === index ? { ...l, kind: e.target.value } : l)))}
                        >
                            {line.kind === 'part' ? (
                                <option value="part">Shop part</option>
                            ) : (
                                <>
                                    <option value="labour">Labour</option>
                                    <option value="service">Service charge</option>
                                </>
                            )}
                        </select>
                        <Input
                            aria-label={`Estimate quantity ${index + 1}`}
                            placeholder="Quantity"
                            value={line.quantity}
                            onChange={(e) => onChange(lines.map((l, i) => (i === index ? { ...l, quantity: e.target.value } : l)))}
                        />
                        <Input
                            aria-label={`Estimate price ${index + 1}`}
                            placeholder="Unit price"
                            value={line.unit_price ?? ''}
                            onChange={(e) => onChange(lines.map((l, i) => (i === index ? { ...l, unit_price: e.target.value } : l)))}
                        />
                    </div>
                </div>
            ))}
        </div>
    );
}
export function SerialReservationPicker({
    job,
    productId,
    value,
    onChange,
}: {
    job: Job;
    productId: string;
    value: number[];
    onChange: (ids: number[]) => void;
}) {
    const [serials, setSerials] = useState<{ id: number; number: string }[]>([]);
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [last, setLast] = useState(1);
    const [error, setError] = useState('');
    const [loading, setLoading] = useState(false);
    const load = async (next = 1) => {
        setLoading(true);
        setError('');
        try {
            const r = await salesJson(route('service.serials', { id: productId, job_id: job.id, search, page: next }));
            setSerials(r.data);
            setPage(r.current_page);
            setLast(r.last_page);
        } catch (e) {
            setError(String(e));
        } finally {
            setLoading(false);
        }
    };
    return (
        <div className="grid gap-2">
            <div className="flex gap-2">
                <Input
                    aria-label="Search reservable serials"
                    placeholder="Serial number…"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                />
                <Button type="button" variant="outline" disabled={!productId || loading} onClick={() => void load()}>
                    Find serials
                </Button>
            </div>
            {serials.map((s) => (
                <label key={s.id} className="flex gap-2 text-sm">
                    <input
                        type="checkbox"
                        checked={value.includes(s.id)}
                        onChange={(e) => onChange(e.target.checked ? [...value, s.id] : value.filter((id) => id !== s.id))}
                    />
                    {s.number}
                </label>
            ))}
            <p className="text-muted-foreground text-xs">Selected {value.length}; explicit whole-unit identity required.</p>
            <div className="flex gap-2">
                <Button type="button" variant="outline" disabled={loading || page <= 1} onClick={() => void load(page - 1)}>
                    Previous
                </Button>
                <Button type="button" variant="outline" disabled={loading || page >= last} onClick={() => void load(page + 1)}>
                    Next
                </Button>
            </div>
            {error && (
                <p role="alert" className="text-destructive text-sm">
                    {error}
                </p>
            )}
        </div>
    );
}
export function DepositFields({
    job,
    sessions,
    data,
    set,
}: {
    job: Job;
    sessions: { id: number; branch_id: number; cashier_name: string }[];
    data: ServiceData;
    set: (k: string, v: FormDataConvertible) => void;
}) {
    const [credits, setCredits] = useState<{ id: number; reference: string; method: string; unallocated_amount: string }[]>([]);
    const [search, setSearch] = useState('');
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    return (
        <>
            <ServiceInput name="amount" label="Amount to earmark" data={data} set={set} />
            <div className="grid gap-2">
                <div className="flex gap-2">
                    <Input
                        aria-label="Search existing customer credits"
                        placeholder="Existing collection reference…"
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
                                const r = await salesJson(route('service.credits', { job_id: job.id, search }));
                                setCredits(r.data);
                            } catch (e) {
                                setError(String(e));
                            } finally {
                                setLoading(false);
                            }
                        }}
                    >
                        {loading ? 'Loading…' : 'Find credits'}
                    </Button>
                </div>
                <select
                    aria-label="Existing collection or new deposit"
                    className="bg-card rounded border p-2"
                    value={String(data.collection_id ?? '')}
                    onChange={(e) => set('collection_id', e.target.value)}
                >
                    <option value="">Record a new manual collection</option>
                    {credits.map((c) => (
                        <option key={c.id} value={c.id}>
                            {c.reference} · {c.method} · unallocated {c.unallocated_amount}
                        </option>
                    ))}
                </select>
                {error && (
                    <p role="alert" className="text-destructive text-sm">
                        {error}
                    </p>
                )}
            </div>
            {!data.collection_id && (
                <>
                    <ServiceSelect
                        name="method"
                        label="Manual method"
                        data={data}
                        set={set}
                        options={['upi', 'card', 'cash', 'bank', 'other'].map((s) => ({ value: s, label: s.toUpperCase() }))}
                    />
                    {data.method === 'cash' && (
                        <>
                            <ServiceSelect
                                name="session_id"
                                label="Authorized open register"
                                data={data}
                                set={set}
                                options={sessions
                                    .filter((s) => s.branch_id === job.branch_id)
                                    .map((s) => ({ value: String(s.id), label: `${s.cashier_name} · session ${s.id}` }))}
                            />
                            <ServiceInput name="tendered" label="Cash tendered (blank = recorded amount)" data={data} set={set} />
                        </>
                    )}
                    <ServiceInput name="reference" label="Manual reference" data={data} set={set} />
                </>
            )}
            <p className="text-muted-foreground text-xs">
                An existing advance is not collected again. Earmarked credit cannot also fund another invoice, job or refund. No provider verification
                or external transfer.
            </p>
        </>
    );
}
