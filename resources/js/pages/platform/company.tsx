import { PageRecords, RecordTable } from '@/components/platform-table';
import { Badge } from '@/components/ui/badge';
import { PageHeading } from '@/components/workspace-ui';
import PlatformLayout from '@/layouts/platform-layout';
import { Head } from '@inertiajs/react';
import { PlatformCompany } from './index';

type BranchSummary = { id: number; name: string; code: string; is_active: boolean };
export default function PlatformCompanyDetails({ company, branches }: { company: PlatformCompany; branches: PageRecords<BranchSummary> }) {
    return (
        <PlatformLayout
            breadcrumbs={[
                { title: 'Companies', href: route('platform.companies') },
                { title: company.name, href: route('platform.companies.show', company.id) },
            ]}
        >
            <Head title={`${company.name} · Platform`} />
            <PageHeading
                eyebrow="Company foundation"
                title={company.name}
                description={`Company #${company.id} · Created ${new Date(company.created_at).toLocaleDateString()}`}
            />
            <div className="grid gap-4 md:grid-cols-3">
                {[
                    ['Foundation status', company.foundation_status],
                    ['Branches', `${company.active_branches_count} active / ${company.branches_count} total`],
                    ['Company memberships', company.memberships_count],
                ].map(([label, value]) => (
                    <div key={label} className="bg-card rounded-xl border p-5">
                        <h2 className="text-muted-foreground text-xs">{label}</h2>
                        <p className="mt-3 text-lg font-semibold">{value}</p>
                    </div>
                ))}
            </div>
            <div className="bg-card flex flex-wrap gap-6 rounded-xl border p-5 text-sm">
                <div>
                    <span className="text-muted-foreground">Currency</span>
                    <p className="mt-1 font-semibold">{company.currency}</p>
                </div>
                <div>
                    <span className="text-muted-foreground">Timezone</span>
                    <p className="mt-1 font-semibold">{company.timezone}</p>
                </div>
            </div>
            <div>
                <h2 className="mb-3 font-semibold">Branches</h2>
                <RecordTable
                    records={branches}
                    emptyMessage="The company has not created any branches."
                    columns={[
                        { title: 'Branch', render: (row) => <span className="font-semibold">{row.name}</span> },
                        { title: 'Code', render: (row) => row.code },
                        { title: 'Status', render: (row) => <Badge variant="secondary">{row.is_active ? 'Active' : 'Inactive'}</Badge> },
                    ]}
                />
            </div>
            <p className="text-muted-foreground text-xs">
                This is a read-only foundation summary. Customer records, financial information, repair data and files are outside this console.
            </p>
        </PlatformLayout>
    );
}
