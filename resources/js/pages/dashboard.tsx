import { Button } from '@/components/ui/button';
import { Editor, PageHeading, RecordForm } from '@/components/workspace-ui';
import AppLayout from '@/layouts/app-layout';
import { SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, Building2, CheckCircle2, Clock3, MapPin, Package2, Plus, ShieldCheck, Users } from 'lucide-react';

type Stats = { branches: number; locations: number; members: number | null; invitations: number | null };
type Activity = { id: number; event: string; subject: string; actor?: { name: string }; created_at: string };
export default function Dashboard({ stats, activity }: { stats: Stats | null; activity: Activity[] }) {
    const { auth, workspace } = usePage<SharedData>().props;
    const can = (permission: string) => workspace.permissions.includes(permission);
    const cards = stats
        ? [
              { title: 'Accessible branches', value: stats.branches, icon: Building2, color: 'bg-orange-500/10 text-orange-600' },
              { title: 'Stock locations', value: stats.locations, icon: MapPin, color: 'bg-blue-500/10 text-blue-600' },
              ...(stats.members === null
                  ? []
                  : [{ title: 'Team members', value: stats.members, icon: Users, color: 'bg-emerald-500/10 text-emerald-600' }]),
              ...(stats.invitations === null
                  ? []
                  : [{ title: 'Pending invitations', value: stats.invitations, icon: Clock3, color: 'bg-violet-500/10 text-violet-600' }]),
          ]
        : [];
    const quickLinks = [
        {
            title: 'Organise your branches',
            description: 'Stores, counters and repair centres',
            section: 'branches',
            permission: 'branches.manage',
            icon: Building2,
        },
        {
            title: 'Set up stock locations',
            description: 'Structure where your inventory belongs',
            section: 'locations',
            permission: 'locations.manage',
            icon: MapPin,
        },
        {
            title: 'Bring your team together',
            description: 'Invite staff and assign access',
            section: 'invitations',
            permission: 'invitations.manage',
            icon: Users,
        },
        {
            title: 'Review company access',
            description: 'Roles and delegable permissions',
            section: 'roles',
            permission: 'roles.manage',
            icon: ShieldCheck,
        },
    ].filter((item) => can(item.permission));
    return (
        <AppLayout breadcrumbs={[{ title: 'Overview', href: route('dashboard') }]}>
            <Head title="Overview" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-7">
                <PageHeading
                    title="Business overview"
                    description={`Welcome back, ${auth.user.name.split(' ')[0]}. Here’s where your workspace stands.`}
                    action={
                        stats ? (
                            <Editor
                                section="companies"
                                title="Create a company"
                                trigger={
                                    <Button variant="outline">
                                        <Plus className="size-4" />
                                        New company
                                    </Button>
                                }
                            />
                        ) : undefined
                    }
                />
                {!stats ? (
                    <div className="bg-card grid gap-8 rounded-xl border p-6 lg:grid-cols-2 lg:p-10">
                        <div>
                            <span className="bg-primary/10 text-primary inline-flex rounded-md px-3 py-1 text-xs font-semibold">
                                LET’S GET STARTED
                            </span>
                            <h2 className="mt-5 max-w-sm text-3xl leading-tight font-bold">A workspace built around your business.</h2>
                            <p className="text-muted-foreground mt-4 max-w-md text-sm leading-7">
                                Create your company to set up branches, organise stock locations and give your team the right access. Already part of
                                a company? Select it in the header, or accept your email invitation.
                            </p>
                            <div className="text-muted-foreground mt-7 flex items-center gap-2 text-xs">
                                <ShieldCheck className="text-primary size-4" />
                                Your existing account stays with you across companies.
                            </div>
                        </div>
                        <div className="bg-background rounded-xl border p-6">
                            <h2 className="mb-5 font-semibold">
                                {workspace.companies.length ? 'Create another company' : 'Create your first company'}
                            </h2>
                            <RecordForm section="companies" />
                        </div>
                    </div>
                ) : (
                    <>
                        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                            {cards.map((card) => (
                                <div key={card.title} className="bg-card flex items-center gap-4 rounded-xl border p-5 shadow-sm">
                                    <div className={`flex size-12 items-center justify-center rounded-xl ${card.color}`}>
                                        <card.icon className="size-6" />
                                    </div>
                                    <div>
                                        <p className="text-2xl font-bold tracking-tight">{card.value}</p>
                                        <p className="text-muted-foreground mt-1 text-xs">{card.title}</p>
                                    </div>
                                </div>
                            ))}
                        </div>
                        <div className="relative overflow-hidden rounded-xl bg-[#17233b] p-7 text-white">
                            <div className="absolute -top-16 right-6 size-56 rounded-full border-[35px] border-white/5" />
                            <div className="relative flex flex-wrap items-center justify-between gap-5">
                                <div>
                                    <span className="text-[10px] font-semibold tracking-widest text-orange-300 uppercase">
                                        Your workspace is ready
                                    </span>
                                    <h2 className="mt-2 text-xl font-semibold">{workspace.company?.name}, connected.</h2>
                                    <p className="mt-2 max-w-lg text-sm leading-relaxed text-slate-300">
                                        Build a reliable foundation with organised locations and clear team access.
                                    </p>
                                </div>
                                {can('company.manage') && (
                                    <Link
                                        href={route('workspace.index', { section: 'company' })}
                                        className="flex items-center gap-2 rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-[#17233b]"
                                    >
                                        Company settings
                                        <ArrowRight className="size-4" />
                                    </Link>
                                )}
                            </div>
                        </div>
                        <div className="grid gap-6 xl:grid-cols-[1.2fr_1fr]">
                            <div className="bg-card rounded-xl border shadow-sm">
                                <div className="border-b p-5">
                                    <h2 className="font-semibold">Workspace essentials</h2>
                                    <p className="text-muted-foreground mt-1 text-xs">Keep your business organised from day one.</p>
                                </div>
                                <div className="grid gap-1 p-3">
                                    {quickLinks.length ? (
                                        quickLinks.map((item) => (
                                            <Link
                                                key={item.section}
                                                href={route('workspace.index', { section: item.section })}
                                                className="hover:bg-muted flex items-center gap-4 rounded-lg p-4 transition-colors"
                                            >
                                                <div className="text-primary rounded-lg border p-2.5">
                                                    <item.icon className="size-5" />
                                                </div>
                                                <div className="flex-1">
                                                    <h3 className="text-sm font-semibold">{item.title}</h3>
                                                    <p className="text-muted-foreground mt-1 text-xs">{item.description}</p>
                                                </div>
                                                <ArrowRight className="text-muted-foreground size-4" />
                                            </Link>
                                        ))
                                    ) : (
                                        <div className="text-muted-foreground p-6 text-sm">
                                            Your workspace access is set. Contact a company administrator for changes.
                                        </div>
                                    )}
                                </div>
                            </div>
                            <div className="bg-card rounded-xl border shadow-sm">
                                <div className="flex items-center justify-between border-b p-5">
                                    <div>
                                        <h2 className="font-semibold">Recent activity</h2>
                                        <p className="text-muted-foreground mt-1 text-xs">Sensitive foundation changes</p>
                                    </div>
                                    {can('audit.view') && (
                                        <Link className="text-primary text-xs font-medium" href={route('workspace.index', { section: 'audit' })}>
                                            View all
                                        </Link>
                                    )}
                                </div>
                                <div className="divide-y px-5">
                                    {activity.length ? (
                                        activity.map((event) => (
                                            <div key={event.id} className="flex gap-3 py-4">
                                                <CheckCircle2 className="mt-1 size-4 shrink-0 text-emerald-600" />
                                                <div className="min-w-0 flex-1">
                                                    <p className="text-xs font-semibold capitalize">{event.event.replaceAll('.', ' ')}</p>
                                                    <p className="text-muted-foreground mt-1 truncate text-xs">{event.subject}</p>
                                                    <p className="text-muted-foreground mt-1 text-[10px]">
                                                        {event.actor?.name ?? 'Former member'} · {new Date(event.created_at).toLocaleString()}
                                                    </p>
                                                </div>
                                            </div>
                                        ))
                                    ) : (
                                        <div className="flex flex-col items-center gap-3 py-14 text-center">
                                            <Clock3 className="text-muted-foreground/50 size-7" />
                                            <p className="text-muted-foreground text-sm">
                                                {can('audit.view')
                                                    ? 'No changes recorded yet.'
                                                    : 'Activity is available to authorised administrators.'}
                                            </p>
                                        </div>
                                    )}
                                </div>
                            </div>
                        </div>
                        <div className="bg-card flex flex-wrap items-center gap-4 rounded-xl border border-dashed p-5">
                            <div className="bg-muted rounded-lg p-3">
                                <Package2 className="text-muted-foreground size-6" />
                            </div>
                            <div>
                                <h2 className="text-sm font-semibold">Catalog and inventory are available</h2>
                                <p className="text-muted-foreground mt-1 text-xs leading-relaxed">
                                    Manage catalog, purchasing, inventory and sales from the navigation. Service jobs remain a future module. This
                                    dashboard shows foundation data; operational reports are available in their dedicated screens.
                                </p>
                            </div>
                        </div>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
