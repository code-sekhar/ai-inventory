import { PageRecords, PlatformFilters, RecordTable } from '@/components/platform-table';
import { Badge } from '@/components/ui/badge';
import { PageHeading } from '@/components/workspace-ui';
import PlatformLayout from '@/layouts/platform-layout';
import { Head, Link } from '@inertiajs/react';

export type PlatformCompany = {
    id: number;
    name: string;
    currency: string;
    timezone: string;
    created_at: string;
    foundation_status: string;
    branches_count: number;
    active_branches_count: number;
    memberships_count: number;
};
export type PlatformAccount = { id: number; name: string; email: string; email_verified: boolean; platform_admin: boolean; created_at: string };
export type PlatformAudit = {
    id: number;
    target_user_id: number | null;
    target_name: string;
    target_email: string;
    event: string;
    source: string;
    operator: string;
    reason: string;
    before_access: boolean;
    after_access: boolean;
    created_at: string;
};
const configs = {
    companies: {
        title: 'Companies',
        description: 'Company foundations across this installation. Open a record to review its setup.',
        search: 'Search companies…',
    },
    users: {
        title: 'Accounts',
        description: 'Essential account identity and access information. Access changes use the CLI.',
        search: 'Search names or emails…',
    },
    audit: {
        title: 'Platform audit history',
        description: 'Confirmed platform-access changes, separate from company audit histories.',
        search: 'Search target email, operator or event…',
    },
};
export default function PlatformIndex({
    section,
    records,
    filters,
}: {
    section: keyof typeof configs;
    records: PageRecords<PlatformCompany> | PageRecords<PlatformAccount> | PageRecords<PlatformAudit>;
    filters: PlatformFilters;
}) {
    const config = configs[section];
    const search = { url: route(`platform.${section}`), filters, label: config.search };
    return (
        <PlatformLayout breadcrumbs={[{ title: config.title, href: search.url }]}>
            <Head title={config.title} />
            <PageHeading eyebrow="Platform administration" title={config.title} description={config.description} />
            {section === 'companies' ? (
                <RecordTable
                    records={records as PageRecords<PlatformCompany>}
                    search={search}
                    emptyMessage="Companies appear after their Owners complete onboarding."
                    columns={[
                        {
                            title: 'Company',
                            render: (row) => (
                                <Link href={route('platform.companies.show', row.id)} className="text-primary font-semibold hover:underline">
                                    {row.name}
                                    <span className="text-muted-foreground mt-1 block text-xs font-normal">Company #{row.id}</span>
                                </Link>
                            ),
                        },
                        { title: 'Foundation status', render: (row) => <Badge variant="secondary">{row.foundation_status}</Badge> },
                        { title: 'Branches', render: (row) => row.branches_count },
                        { title: 'Memberships', render: (row) => row.memberships_count },
                        {
                            title: 'Created',
                            render: (row) => <span className="text-muted-foreground text-xs">{new Date(row.created_at).toLocaleDateString()}</span>,
                        },
                    ]}
                />
            ) : section === 'users' ? (
                <RecordTable
                    records={records as PageRecords<PlatformAccount>}
                    search={search}
                    emptyMessage="Accounts appear when people register."
                    columns={[
                        {
                            title: 'Account',
                            render: (row) => (
                                <div>
                                    <p className="font-semibold">{row.name}</p>
                                    <p className="text-muted-foreground mt-1 text-xs">Account #{row.id}</p>
                                </div>
                            ),
                        },
                        { title: 'Email', render: (row) => row.email },
                        {
                            title: 'Email verification',
                            render: (row) => <Badge variant="secondary">{row.email_verified ? 'Verified' : 'Unverified'}</Badge>,
                        },
                        {
                            title: 'Platform access',
                            render: (row) => <Badge variant="secondary">{row.platform_admin ? 'Administrator' : 'Standard account'}</Badge>,
                        },
                        {
                            title: 'Registered',
                            render: (row) => <span className="text-muted-foreground text-xs">{new Date(row.created_at).toLocaleDateString()}</span>,
                        },
                    ]}
                />
            ) : (
                <RecordTable
                    records={records as PageRecords<PlatformAudit>}
                    search={search}
                    emptyMessage="Confirmed CLI grants and revocations will appear here."
                    columns={[
                        {
                            title: 'Access change',
                            render: (row) => (
                                <div>
                                    <p className="font-semibold">{row.after_access ? 'Granted' : 'Revoked'}</p>
                                    <p className="text-muted-foreground mt-1 text-xs">
                                        {row.before_access ? 'Administrator' : 'Standard'} → {row.after_access ? 'Administrator' : 'Standard'}
                                    </p>
                                </div>
                            ),
                        },
                        {
                            title: 'Target account',
                            render: (row) => (
                                <div>
                                    {row.target_name}
                                    <p className="text-muted-foreground mt-1 text-xs">{row.target_email}</p>
                                </div>
                            ),
                        },
                        {
                            title: 'Operator / source',
                            render: (row) => (
                                <div>
                                    {row.operator}
                                    <p className="text-muted-foreground mt-1 text-xs">{row.source} · declared CLI identity</p>
                                </div>
                            ),
                        },
                        { title: 'Reason', render: (row) => <p className="max-w-xs text-xs break-words">{row.reason}</p> },
                        {
                            title: 'When',
                            render: (row) => <span className="text-muted-foreground text-xs">{new Date(row.created_at).toLocaleString()}</span>,
                        },
                    ]}
                />
            )}
            {section === 'companies' && (
                <p className="text-muted-foreground text-xs">
                    Foundation ready means at least one active branch and one membership. This is not a subscription or suspension status.
                </p>
            )}
        </PlatformLayout>
    );
}
