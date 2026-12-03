import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SharedData } from '@/types';
import { Link, useForm, usePage } from '@inertiajs/react';
import { ArrowDownUp, ChevronLeft, ChevronRight, LoaderCircle, Search, TriangleAlert } from 'lucide-react';
import { cloneElement, FormEvent, isValidElement, ReactElement, ReactNode, useState } from 'react';

export type Option = { id: number; name: string; permissions?: { name: string }[] };
export type FoundationRecord = {
    id: number;
    can_manage?: boolean;
    name?: string;
    email?: string;
    code?: string;
    phone?: string;
    address?: string;
    currency?: string;
    timezone?: string;
    is_active?: boolean;
    branch_id?: number;
    branch?: Option;
    roles?: Option[];
    role_ids?: number[];
    branch_ids?: number[];
    permissions?: { name: string }[];
    event?: string;
    subject?: string;
    actor?: { name: string } | null;
    changes?: Record<string, unknown>;
    created_at?: string;
    expires_at?: string;
    accepted_at?: string | null;
    revoked_at?: string | null;
};
export type PaginatedRecords = {
    data: FoundationRecord[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
};
export type Filters = { search: string; status: string; sort: string };

type RecordFormData = {
    name: string;
    email: string;
    phone: string;
    address: string;
    code: string;
    currency: string;
    timezone: string;
    is_active: boolean;
    branch_id: string;
    role_ids: number[];
    branch_ids: number[];
    permissions: string[];
};

export function PageHeading({
    title,
    description,
    action,
    eyebrow = 'Workspace management',
}: {
    title: string;
    description: string;
    action?: ReactNode;
    eyebrow?: string;
}) {
    return (
        <div className="flex flex-wrap items-start justify-between gap-4">
            <div className="max-w-full min-w-0">
                <p className="text-muted-foreground mb-1 text-[10px] font-semibold tracking-[0.18em] uppercase">{eyebrow}</p>
                <h1 className="text-2xl font-bold tracking-tight [overflow-wrap:anywhere]">{title}</h1>
                <p className="text-muted-foreground mt-1 text-sm">{description}</p>
            </div>
            {action}
        </div>
    );
}

export function Field({ label, name, error, children }: { label: string; name: string; error?: string; children: ReactNode }) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={name}>{label}</Label>
            {isValidElement(children) && (children.props as { id?: string }).id === name
                ? cloneElement(children as ReactElement<Record<string, unknown>>, {
                      'aria-invalid': !!error,
                      'aria-describedby': error ? `${name}-error` : undefined,
                  })
                : children}
            <InputError id={`${name}-error`} role="alert" message={error} />
        </div>
    );
}

export function RecordForm({
    section,
    record,
    branches = [],
    roles = [],
    permissionGroups = {},
    readOnly = false,
    onSuccess,
}: {
    section: string;
    record?: FoundationRecord;
    branches?: Option[];
    roles?: Option[];
    permissionGroups?: Record<string, string[]>;
    readOnly?: boolean;
    onSuccess?: () => void;
}) {
    const { workspace } = usePage<SharedData>().props;
    const form = useForm<RecordFormData>({
        name: record?.name ?? '',
        email: record?.email ?? '',
        phone: record?.phone ?? '',
        address: record?.address ?? '',
        code: record?.code ?? '',
        currency: record?.currency ?? 'INR',
        timezone: record?.timezone ?? 'Asia/Kolkata',
        is_active: record?.is_active ?? true,
        branch_id: String(record?.branch_id ?? branches[0]?.id ?? ''),
        role_ids: record?.role_ids ?? [],
        branch_ids: record?.branch_ids ?? [],
        permissions: record?.permissions?.map((permission) => permission.name) ?? [],
    });
    const isCompany = section === 'company' || section === 'companies';
    function submit(event: FormEvent) {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess };
        if (section === 'company') form.put(route('company.update'), options);
        else if (section === 'companies') form.post(route('company.store'), options);
        else if (section === 'invitations') form.post(route('invitations.store'), options);
        else if (record) form.put(route(`${section}.update`, record.id), options);
        else form.post(route(`${section}.store`), options);
    }
    const toggle = (key: 'role_ids' | 'branch_ids', id: number) =>
        form.setData(key, form.data[key].includes(id) ? form.data[key].filter((value) => value !== id) : [...form.data[key], id]);
    const input = (key: 'name' | 'email' | 'phone' | 'address' | 'code' | 'timezone', label: string, required = false) => (
        <Field name={key} label={label} error={form.errors[key]}>
            <Input
                id={key}
                value={form.data[key]}
                type={key === 'email' ? 'email' : 'text'}
                required={required}
                maxLength={key === 'address' ? 500 : key === 'code' ? 24 : key === 'name' ? 160 : key === 'phone' ? 40 : 255}
                aria-invalid={!!form.errors[key]}
                aria-describedby={form.errors[key] ? `${key}-error` : undefined}
                onChange={(event) => form.setData(key, event.target.value)}
            />
        </Field>
    );
    return (
        <form onSubmit={submit} className="grid gap-5">
            <fieldset disabled={form.processing || readOnly} className="grid gap-5 disabled:opacity-75">
                {!['members', 'invitations'].includes(section) && input('name', isCompany ? 'Business name' : 'Name', true)}
                {(isCompany || section === 'invitations') &&
                    input('email', section === 'invitations' ? 'Invitation email address' : 'Business email', section === 'invitations')}
                {['branches', 'locations'].includes(section) && input('code', 'Unique code', true)}
                {(isCompany || section === 'branches') && (
                    <div className="grid gap-5 sm:grid-cols-2">
                        {input('phone', 'Phone')}
                        {input('address', 'Address')}
                    </div>
                )}
                {isCompany && (
                    <div className="grid gap-5 sm:grid-cols-2">
                        <Field name="currency" label="Currency" error={form.errors.currency}>
                            <select
                                id="currency"
                                className="bg-card h-10 rounded-md border px-3 text-sm"
                                value={form.data.currency}
                                onChange={(event) => form.setData('currency', event.target.value)}
                            >
                                {['INR', 'USD', 'EUR', 'GBP', 'AED'].map((currency) => (
                                    <option key={currency}>{currency}</option>
                                ))}
                            </select>
                        </Field>
                        {input('timezone', 'IANA timezone', true)}
                    </div>
                )}
                {section === 'locations' && (
                    <Field name="branch_id" label="Branch" error={form.errors.branch_id}>
                        <select
                            required
                            id="branch_id"
                            className="bg-card h-10 rounded-md border px-3 text-sm"
                            value={form.data.branch_id}
                            onChange={(event) => form.setData('branch_id', event.target.value)}
                        >
                            <option value="">Select branch</option>
                            {branches.map((branch) => (
                                <option key={branch.id} value={branch.id}>
                                    {branch.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                )}
                {['branches', 'locations'].includes(section) && (
                    <div>
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.is_active}
                                onChange={(event) => form.setData('is_active', event.target.checked)}
                            />
                            Active
                        </label>
                        <InputError message={form.errors.is_active} />
                    </div>
                )}
                {['members', 'invitations'].includes(section) && (
                    <>
                        {record?.email && (
                            <p className="text-muted-foreground text-sm">
                                {record.name} · {record.email}
                            </p>
                        )}
                        <fieldset className="grid gap-3">
                            <legend className="mb-3 text-sm font-semibold">Company roles</legend>
                            <p className="text-muted-foreground text-xs">
                                Multiple roles combine permissions. You can delegate only your own authority.
                            </p>
                            {roles.map((role) => {
                                const allowed =
                                    (role.name !== 'Owner' || workspace.roles.includes('Owner')) &&
                                    (role.permissions ?? []).every((permission) => workspace.permissions.includes(permission.name));
                                return (
                                    <label key={role.id} className="flex items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            disabled={!allowed}
                                            checked={form.data.role_ids.includes(role.id)}
                                            onChange={() => toggle('role_ids', role.id)}
                                        />
                                        {role.name}
                                        {!allowed && <span className="text-muted-foreground text-xs">Restricted</span>}
                                    </label>
                                );
                            })}
                            <InputError message={form.errors.role_ids} />
                        </fieldset>
                        <fieldset className="grid gap-3">
                            <legend className="mb-3 text-sm font-semibold">Branch access</legend>
                            <p className="text-muted-foreground text-xs">Owners can access every branch. Other members need explicit access.</p>
                            {branches.map((branch) => (
                                <label key={branch.id} className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={form.data.branch_ids.includes(branch.id)}
                                        onChange={() => toggle('branch_ids', branch.id)}
                                    />
                                    {branch.name}
                                </label>
                            ))}
                            <InputError message={form.errors.branch_ids} />
                        </fieldset>
                    </>
                )}
                {section === 'roles' && (
                    <fieldset className="grid gap-4">
                        <legend className="mb-3 text-sm font-semibold">Permissions</legend>
                        <p className="text-muted-foreground text-xs">
                            Permissions for future modules are reserved here; those modules are not available yet.
                        </p>
                        {Object.entries(permissionGroups).map(([group, permissions]) => (
                            <div key={group} className="rounded-lg border p-3">
                                <p className="text-muted-foreground mb-3 text-xs font-semibold">{group}</p>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    {permissions.map((permission) => (
                                        <label key={permission} className="flex items-start gap-2 text-xs">
                                            <input
                                                type="checkbox"
                                                disabled={!workspace.permissions.includes(permission)}
                                                checked={form.data.permissions.includes(permission)}
                                                onChange={() =>
                                                    form.setData(
                                                        'permissions',
                                                        form.data.permissions.includes(permission)
                                                            ? form.data.permissions.filter((value) => value !== permission)
                                                            : [...form.data.permissions, permission],
                                                    )
                                                }
                                            />
                                            <span>{permission}</span>
                                        </label>
                                    ))}
                                </div>
                            </div>
                        ))}
                        <InputError message={form.errors.permissions} />
                    </fieldset>
                )}
            </fieldset>
            {Object.keys(form.errors).some((key) => key.includes('.')) && (
                <div role="alert" className="border-destructive/30 text-destructive rounded border p-3 text-sm">
                    {Object.entries(form.errors)
                        .filter(([key]) => key.includes('.'))
                        .map(([key, message]) => (
                            <p key={key}>{message}</p>
                        ))}
                </div>
            )}
            {!readOnly && (
                <div className="flex justify-end border-t pt-4">
                    <Button disabled={form.processing} type="submit">
                        {form.processing && <LoaderCircle className="size-4 animate-spin" />}
                        {section === 'invitations' ? 'Send invitation' : section === 'companies' ? 'Create company' : 'Save changes'}
                    </Button>
                </div>
            )}
        </form>
    );
}

export function Editor({ title, trigger, ...props }: Parameters<typeof RecordForm>[0] & { title: string; trigger: ReactNode }) {
    const [open, setOpen] = useState(false);
    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>
                        {props.readOnly
                            ? 'Built-in roles are protected. Create a custom role to adapt access.'
                            : 'Changes apply only within this company.'}
                    </DialogDescription>
                </DialogHeader>
                {open && <RecordForm {...props} onSuccess={() => setOpen(false)} />}
            </DialogContent>
        </Dialog>
    );
}

export function ConfirmAction({ url, label, description }: { url: string; label: string; description: string }) {
    const [open, setOpen] = useState(false);
    const form = useForm({});
    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button size="sm" variant="ghost" className="text-destructive">
                    {label}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{label}?</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <div className="bg-destructive/10 flex items-center gap-2 rounded-lg p-3 text-sm">
                    <TriangleAlert className="size-4 shrink-0" />
                    This action changes company access or records.
                </div>
                {Object.entries(form.errors).map(([key, message]) => (
                    <InputError key={key} message={message as string} />
                ))}
                <div className="flex justify-end gap-2">
                    <Button variant="outline" onClick={() => setOpen(false)}>
                        Cancel
                    </Button>
                    <Button
                        variant="destructive"
                        disabled={form.processing}
                        onClick={() => form.delete(url, { preserveScroll: true, onSuccess: () => setOpen(false) })}
                    >
                        {form.processing ? 'Working…' : label}
                    </Button>
                </div>
            </DialogContent>
        </Dialog>
    );
}

export function DataTable({
    records,
    filters,
    section,
    columns,
}: {
    records: PaginatedRecords;
    filters: Filters;
    section: string;
    columns: { title: string; render: (row: FoundationRecord) => ReactNode }[];
}) {
    const form = useForm(filters);
    return (
        <div className="bg-card overflow-hidden rounded-xl border shadow-sm">
            <form
                className="flex flex-wrap items-center justify-between gap-3 border-b p-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.get(route('workspace.index', { section }), { preserveState: true });
                }}
            >
                <div className="flex w-full items-center gap-2 sm:w-auto">
                    <div className="relative flex-1">
                        <Search className="text-muted-foreground absolute top-3 left-3 size-4" />
                        <Input
                            aria-label="Search records"
                            placeholder="Search records…"
                            className="pl-9"
                            value={form.data.search}
                            onChange={(event) => form.setData('search', event.target.value)}
                        />
                    </div>
                    <Button type="submit" variant="outline" disabled={form.processing}>
                        {form.processing ? 'Searching…' : 'Search'}
                    </Button>
                </div>
                <div className="flex items-center gap-2">
                    {['branches', 'locations'].includes(section) && (
                        <select
                            aria-label="Status filter"
                            className="bg-card h-9 rounded-md border px-2 text-xs"
                            value={form.data.status}
                            onChange={(event) => form.setData('status', event.target.value)}
                        >
                            <option value="">All statuses</option>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    )}
                    <ArrowDownUp className="text-muted-foreground size-4" />
                    <select
                        aria-label="Sort records"
                        className="bg-card h-9 rounded-md border px-2 text-xs"
                        value={form.data.sort}
                        onChange={(event) => form.setData('sort', event.target.value)}
                    >
                        <option value="newest">Newest first</option>
                        <option value="oldest">Oldest first</option>
                    </select>
                    <Button type="submit" variant="outline" size="sm">
                        Apply
                    </Button>
                </div>
            </form>
            <div className="overflow-x-auto">
                <table className="w-full min-w-[620px] text-left text-sm">
                    <thead className="bg-muted/60 text-muted-foreground border-b text-xs">
                        <tr>
                            {columns.map((column) => (
                                <th key={column.title} scope="col" className="px-5 py-3 font-semibold">
                                    {column.title}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {records.data.map((record) => (
                            <tr key={record.id} className="hover:bg-muted/40 transition-colors">
                                {columns.map((column) => (
                                    <td key={column.title} className="px-5 py-4">
                                        {column.render(record)}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {records.data.length === 0 && (
                <div className="px-6 py-16 text-center">
                    <Search className="text-muted-foreground/50 mx-auto mb-4 size-8" />
                    <h3 className="font-semibold">{filters.search || filters.status ? 'No matching records' : 'Nothing here yet'}</h3>
                    <p className="text-muted-foreground mt-2 text-sm">
                        {filters.search || filters.status
                            ? 'Change your search or filters and try again.'
                            : 'Use the action above to add your first record.'}
                    </p>
                </div>
            )}
            <div className="text-muted-foreground flex flex-wrap items-center justify-between gap-3 border-t px-5 py-4 text-xs">
                <span>{records.total ? `${records.from}–${records.to} of ${records.total} records` : '0 records'}</span>
                <div className="flex items-center gap-3">
                    {records.prev_page_url ? (
                        <Link aria-label="Previous page" href={records.prev_page_url} preserveScroll className="rounded border p-2">
                            <ChevronLeft className="size-4" />
                        </Link>
                    ) : (
                        <ChevronLeft className="size-4 opacity-30" />
                    )}
                    <span>
                        Page {records.current_page} of {records.last_page}
                    </span>
                    {records.next_page_url ? (
                        <Link aria-label="Next page" href={records.next_page_url} preserveScroll className="rounded border p-2">
                            <ChevronRight className="size-4" />
                        </Link>
                    ) : (
                        <ChevronRight className="size-4 opacity-30" />
                    )}
                </div>
            </div>
        </div>
    );
}
