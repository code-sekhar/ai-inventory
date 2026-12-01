import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    ConfirmAction,
    DataTable,
    Editor,
    Filters,
    FoundationRecord,
    Option,
    PageHeading,
    PaginatedRecords,
    RecordForm,
} from '@/components/workspace-ui';
import AppLayout from '@/layouts/app-layout';
import { Head } from '@inertiajs/react';
import { Plus, ShieldCheck } from 'lucide-react';

const sections: Record<string, { title: string; description: string; action?: string }> = {
    branches: { title: 'Branches', description: 'Organise your stores and repair centres.', action: 'Add branch' },
    locations: { title: 'Stock locations', description: 'Give every shelf, stockroom and service area a home.', action: 'Add location' },
    members: { title: 'Team members', description: 'Manage company roles and the branches each person can access.' },
    invitations: { title: 'Invitations', description: 'Invite staff securely. Each invitation expires after seven days.', action: 'Invite member' },
    roles: { title: 'Roles & permissions', description: 'Keep the right people in control of the right tasks.', action: 'Create role' },
    company: { title: 'Company settings', description: 'Manage the business details used across your workspace.' },
    audit: { title: 'Audit log', description: 'A traceable history of sensitive changes in this company.' },
};
function status(record: FoundationRecord) {
    if (record.accepted_at) return 'Accepted';
    if (record.revoked_at) return 'Revoked';
    if (record.expires_at && new Date(record.expires_at) < new Date()) return 'Expired';
    return 'Pending';
}
export default function WorkspaceIndex({
    section,
    records,
    filters,
    company,
    branches,
    roles,
    permissionGroups,
    builtInRoles,
    mailReady,
}: {
    section: string;
    records: PaginatedRecords | null;
    filters: Filters;
    company: FoundationRecord;
    branches: Option[];
    roles: Option[];
    permissionGroups: Record<string, string[]>;
    builtInRoles: string[];
    mailReady: boolean;
}) {
    const config = sections[section];
    const editorProps = { section, branches, roles, permissionGroups };
    const actions = (record: FoundationRecord) => {
        if (record.can_manage === false) return <span className="text-muted-foreground text-xs">Restricted authority</span>;
        const builtIn = section === 'roles' && builtInRoles.includes(record.name ?? '');
        return (
            <div className="flex items-center justify-end gap-1">
                <Editor
                    {...editorProps}
                    record={record}
                    readOnly={builtIn}
                    title={builtIn ? record.name! : `Edit ${section === 'members' ? 'membership' : record.name}`}
                    trigger={
                        <Button size="sm" variant="outline">
                            {builtIn ? 'View access' : 'Edit'}
                        </Button>
                    }
                />
                {!builtIn && (
                    <ConfirmAction
                        label={section === 'members' ? 'Remove' : 'Delete'}
                        url={route(`${section}.destroy`, record.id)}
                        description={`Confirm ${section === 'members' ? 'removing access for' : 'deleting'} ${record.name ?? record.email}. This will be recorded in the audit log.`}
                    />
                )}
            </div>
        );
    };
    const columns =
        section === 'audit'
            ? [
                  { title: 'Event', render: (row: FoundationRecord) => <span className="font-medium">{row.event?.replaceAll('.', ' · ')}</span> },
                  { title: 'Subject', render: (row: FoundationRecord) => row.subject },
                  { title: 'By', render: (row: FoundationRecord) => row.actor?.name ?? 'Former member' },
                  {
                      title: 'When / details',
                      render: (row: FoundationRecord) => (
                          <div className="text-xs">
                              <span>{new Date(row.created_at!).toLocaleString()}</span>
                              <details className="mt-2">
                                  <summary className="text-primary cursor-pointer">View recorded changes</summary>
                                  <pre className="bg-muted mt-2 max-w-sm overflow-auto rounded p-3 text-[10px]">
                                      {JSON.stringify(row.changes, null, 2)}
                                  </pre>
                              </details>
                          </div>
                      ),
                  },
              ]
            : section === 'invitations'
              ? [
                    { title: 'Email address', render: (row: FoundationRecord) => <span className="font-medium">{row.email}</span> },
                    { title: 'Status', render: (row: FoundationRecord) => <Badge variant="secondary">{status(row)}</Badge> },
                    {
                        title: 'Expires',
                        render: (row: FoundationRecord) => (
                            <span className="text-muted-foreground text-xs">{new Date(row.expires_at!).toLocaleDateString()}</span>
                        ),
                    },
                    {
                        title: 'Actions',
                        render: (row: FoundationRecord) =>
                            status(row) === 'Expired' || status(row) === 'Revoked' ? (
                                <Editor
                                    {...editorProps}
                                    record={row}
                                    title="Resend invitation"
                                    trigger={
                                        <Button variant="outline" size="sm">
                                            Resend
                                        </Button>
                                    }
                                />
                            ) : status(row) === 'Pending' ? (
                                <ConfirmAction
                                    label="Revoke"
                                    url={route('invitations.revoke', row.id)}
                                    description={`The invitation sent to ${row.email} will stop working.`}
                                />
                            ) : (
                                <span className="text-muted-foreground text-xs">No action needed</span>
                            ),
                    },
                ]
              : [
                    {
                        title: section === 'members' ? 'Member' : 'Name',
                        render: (row: FoundationRecord) => (
                            <div className="flex items-center gap-3">
                                <div className="bg-primary/10 text-primary flex size-9 shrink-0 items-center justify-center rounded-lg text-sm font-semibold">
                                    {row.name?.slice(0, 2).toUpperCase()}
                                </div>
                                <div>
                                    <p className="font-semibold">{row.name}</p>
                                    <p className="text-muted-foreground mt-0.5 text-xs">
                                        {row.email ??
                                            row.code ??
                                            (builtInRoles.includes(row.name ?? '') ? 'Built-in company role' : 'Custom company role')}
                                    </p>
                                </div>
                            </div>
                        ),
                    },
                    {
                        title: section === 'members' ? 'Roles' : section === 'roles' ? 'Access' : 'Details',
                        render: (row: FoundationRecord) =>
                            section === 'members' ? (
                                <div className="flex max-w-64 flex-wrap gap-1">
                                    {row.roles?.map((role) => (
                                        <Badge key={role.id} variant="secondary">
                                            {role.name}
                                        </Badge>
                                    ))}
                                </div>
                            ) : section === 'roles' ? (
                                <span className="text-muted-foreground text-xs">{row.permissions?.length} permissions</span>
                            ) : (
                                <span className="text-muted-foreground text-xs">{row.branch?.name ?? row.address ?? 'No address added'}</span>
                            ),
                    },
                    {
                        title: section === 'members' ? 'Branch access' : 'Status',
                        render: (row: FoundationRecord) =>
                            section === 'members' ? (
                                <span className="text-muted-foreground text-xs">
                                    {row.roles?.some((role) => role.name === 'Owner') ? 'All branches' : `${row.branch_ids?.length ?? 0} assigned`}
                                </span>
                            ) : section === 'roles' ? (
                                <ShieldCheck className="size-4 text-emerald-600" />
                            ) : (
                                <Badge
                                    variant="secondary"
                                    className={row.is_active ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : ''}
                                >
                                    {row.is_active ? 'Active' : 'Inactive'}
                                </Badge>
                            ),
                    },
                    { title: 'Actions', render: actions },
                ];
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Workspace', href: route('dashboard') },
                { title: config.title, href: route('workspace.index', { section }) },
            ]}
        >
            <Head title={config.title} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-7">
                <PageHeading
                    {...config}
                    action={
                        config.action && (
                            <Editor
                                {...editorProps}
                                title={config.action}
                                trigger={
                                    <Button>
                                        <Plus className="size-4" />
                                        {config.action}
                                    </Button>
                                }
                            />
                        )
                    }
                />
                {section === 'invitations' && !mailReady && (
                    <div role="status" className="rounded-lg border border-amber-500/30 bg-amber-500/10 p-4 text-sm">
                        Email delivery needs setup. Configure SMTP or another private mail transport on the server before sending invitations.
                        Invitation links are never sent to a log mailer.
                    </div>
                )}
                {section === 'company' ? (
                    <div className="grid gap-6 lg:grid-cols-[1fr_300px]">
                        <div className="bg-card rounded-xl border p-6 shadow-sm">
                            <h2 className="mb-6 font-semibold">Business information</h2>
                            <RecordForm section="company" record={company} />
                        </div>
                        <aside className="bg-card h-fit rounded-xl border p-6">
                            <ShieldCheck className="text-primary mb-3 size-7" />
                            <h2 className="font-semibold">Company-wide settings</h2>
                            <p className="text-muted-foreground mt-2 text-sm leading-relaxed">
                                These details apply to this company only. Currency and timezone will be used by future sales, stock and reporting
                                workflows.
                            </p>
                        </aside>
                    </div>
                ) : (
                    records && <DataTable section={section} records={records} filters={filters} columns={columns} />
                )}
                {section === 'members' && (
                    <p className="text-muted-foreground text-xs">
                        Add staff through Invitations. Removing a membership does not delete their personal account.
                    </p>
                )}
            </div>
        </AppLayout>
    );
}
