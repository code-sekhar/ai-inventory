import { Breadcrumbs } from '@/components/breadcrumbs';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { Building2, MapPin } from 'lucide-react';

export function AppSidebarHeader({ breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItem[] }) {
    const { workspace, errors } = usePage<SharedData>().props;
    const switchWorkspace = (companyId: number, branchId?: string) =>
        router.post(route('context.switch'), { company_id: companyId, branch_id: branchId || null });
    return (
        <header className="bg-card flex min-h-20 shrink-0 flex-wrap items-center justify-between gap-3 border-b px-4 py-3 md:px-7">
            <div className="flex min-w-0 items-center gap-3">
                <SidebarTrigger />
                <div className="hidden sm:block">
                    <Breadcrumbs breadcrumbs={breadcrumbs} />
                </div>
            </div>
            <div className="flex flex-wrap items-center gap-2 text-sm">
                <Building2 className="text-primary size-4" />
                <select
                    aria-label="Active company"
                    className="bg-card max-w-40 rounded-md border p-2 text-xs sm:max-w-52"
                    value={workspace.company?.id ?? ''}
                    onChange={(e) => switchWorkspace(Number(e.target.value))}
                >
                    <option value="" disabled>
                        Select company
                    </option>
                    {workspace.companies.map((company) => (
                        <option key={company.id} value={company.id}>
                            {company.name}
                        </option>
                    ))}
                </select>
                {workspace.company && (
                    <>
                        <MapPin className="text-muted-foreground hidden size-4 md:block" />
                        <select
                            aria-label="Active branch"
                            className="bg-card max-w-36 rounded-md border p-2 text-xs"
                            value={workspace.branch?.id ?? ''}
                            onChange={(e) => switchWorkspace(workspace.company!.id, e.target.value)}
                        >
                            <option value="">All allowed branches</option>
                            {workspace.branches.map((branch) => (
                                <option key={branch.id} value={branch.id}>
                                    {branch.name}
                                </option>
                            ))}
                        </select>
                    </>
                )}
            </div>
            {(errors.company_id || errors.branch_id) && (
                <p role="alert" className="text-destructive w-full text-xs">
                    {errors.company_id ?? errors.branch_id}
                </p>
            )}
        </header>
    );
}
