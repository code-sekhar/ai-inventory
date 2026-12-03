import { Button } from '@/components/ui/button';
import { Editor, PageHeading, RecordForm } from '@/components/workspace-ui';
import AppLayout from '@/layouts/app-layout';
import { SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, CheckCircle2, Circle, Compass } from 'lucide-react';
import { useEffect, useState } from 'react';

type Overview = {
    metrics: { label: string; value: string | number; href: string; hint: string }[];
    setup: { label: string; done: boolean; href: string | null; help: string; optional: boolean }[];
    actions: { label: string; href: string }[];
    today: string;
    timezone: string;
    currency: string;
};
export default function Dashboard({ overview }: { overview: Overview | null }) {
    const { auth, workspace } = usePage<SharedData>().props;
    const skipKey = `circuitpos-cash-setup-${auth.user.id}-${workspace.company?.id}`;
    const [skipCash, setSkipCash] = useState(false);
    useEffect(() => {
        try {
            setSkipCash(localStorage.getItem(skipKey) === 'skipped');
        } catch {
            setSkipCash(false);
        }
    }, [skipKey]);
    const toggleCash = () => {
        const next = !skipCash;
        setSkipCash(next);
        try {
            localStorage.setItem(skipKey, next ? 'skipped' : 'resume');
        } catch {
            /* The checklist remains usable without browser storage. */
        }
    };
    return (
        <AppLayout breadcrumbs={[{ title: 'Overview', href: route('dashboard') }]}>
            <Head title="Overview" />
            <div className="flex min-w-0 flex-col gap-6 p-4 md:p-7">
                <PageHeading
                    title={overview ? `Hello, ${auth.user.name.split(' ')[0]}` : 'Welcome to CircuitPOS'}
                    description={
                        overview
                            ? `${workspace.company?.name} · ${overview.today} · ${overview.timezone}. Your selected branch context applies below.`
                            : 'Choose a workspace or create your business to get started.'
                    }
                    action={
                        <div className="flex flex-wrap gap-2">
                            {overview && (
                                <Editor section="companies" title="Create a company" trigger={<Button variant="outline">New company</Button>} />
                            )}
                            <Button asChild variant="outline">
                                <Link href={route('getting-started')}>
                                    <Compass className="size-4" />
                                    Getting started
                                </Link>
                            </Button>
                        </div>
                    }
                />
                {!overview ? (
                    <div className="grid gap-6 lg:grid-cols-2">
                        <section className="bg-card rounded-xl border p-6">
                            <h2 className="text-xl font-semibold">{workspace.companies.length ? 'Choose your company' : 'Your first workspace'}</h2>
                            <p className="text-muted-foreground my-4 text-sm">
                                {workspace.companies.length
                                    ? 'Continue where your team works. Your company access stays separate.'
                                    : 'Create a company with your own account as Owner. Your main branch and location are created for you; no stock or invoices are created.'}
                            </p>
                            {workspace.companies.map((c) => (
                                <Button
                                    key={c.id}
                                    variant="outline"
                                    className="mb-3 w-full justify-between"
                                    onClick={() => router.post(route('context.switch'), { company_id: c.id, branch_id: null })}
                                >
                                    {c.name}
                                    <ArrowRight className="size-4" />
                                </Button>
                            ))}
                            {auth.can_access_platform && (
                                <Button asChild>
                                    <Link href={route('platform.dashboard')}>Open platform console</Link>
                                </Button>
                            )}
                        </section>
                        <section className="bg-card rounded-xl border p-6">
                            <h2 className="mb-5 font-semibold">{workspace.companies.length ? 'Create another company' : 'Create your company'}</h2>
                            <RecordForm section="companies" />
                        </section>
                    </div>
                ) : (
                    <>
                        <div className="flex flex-wrap gap-3">
                            {overview.actions.map((a) => (
                                <Button key={a.label} asChild variant={a.label === 'Open POS' ? 'default' : 'outline'}>
                                    <Link href={a.href}>{a.label}</Link>
                                </Button>
                            ))}
                        </div>
                        {!!overview.setup.length && (
                            <section className="bg-card rounded-xl border p-5 md:p-6">
                                <h2 className="text-lg font-semibold">Your setup, at your pace</h2>
                                <p className="text-muted-foreground mt-1 text-sm">
                                    Progress comes from your saved records. Optional steps can be left for later; return here whenever you need them.
                                </p>
                                <div className="mt-5 grid gap-3 md:grid-cols-2">
                                    {overview.setup.map((s) => (
                                        <div key={s.label} className="flex items-start gap-3 rounded-lg border p-4">
                                            {s.done ? (
                                                <CheckCircle2 aria-label="Complete" className="mt-1 size-5 shrink-0 text-emerald-600" />
                                            ) : (
                                                <Circle
                                                    aria-label={s.optional ? 'Optional' : 'To do'}
                                                    className="text-muted-foreground mt-1 size-5 shrink-0"
                                                />
                                            )}
                                            <div className="min-w-0">
                                                <p className="text-sm font-semibold">
                                                    {s.label} {s.optional && <span className="text-muted-foreground font-normal">· Optional</span>}
                                                </p>
                                                <p className="text-muted-foreground mt-1 text-xs leading-relaxed">{s.help}</p>
                                                {s.optional && !s.done && (
                                                    <button type="button" onClick={toggleCash} className="text-primary mt-2 mr-3 text-sm underline">
                                                        {skipCash ? 'Resume cash setup' : 'Skip cash setup for now'}
                                                    </button>
                                                )}
                                                {s.optional && skipCash && !s.done && (
                                                    <p className="text-muted-foreground text-xs">
                                                        Skipped for now. This does not mark the step complete.
                                                    </p>
                                                )}
                                                {s.href && (!s.optional || !skipCash || s.done) && (
                                                    <Link
                                                        href={s.href}
                                                        className="text-primary mt-2 inline-flex text-sm font-medium underline-offset-4 hover:underline"
                                                    >
                                                        {s.done ? 'Review' : 'Continue'}
                                                        <ArrowRight className="ml-1 size-4" />
                                                    </Link>
                                                )}
                                                {!s.href && !s.done && (
                                                    <p className="text-muted-foreground mt-2 text-xs">
                                                        Ask your company Owner to complete this step.
                                                    </p>
                                                )}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </section>
                        )}
                        <section>
                            <div className="mb-4">
                                <h2 className="text-lg font-semibold">Today and what needs attention</h2>
                                <p className="text-muted-foreground text-sm">
                                    Financial amounts are {overview.currency}. Sales, collections and customer dues are separate.
                                </p>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                                {overview.metrics.map((m) => (
                                    <Link
                                        key={m.label}
                                        href={m.href}
                                        className="bg-card focus-visible:ring-ring rounded-xl border p-5 transition hover:border-orange-400 focus-visible:ring-2"
                                    >
                                        <p className="text-muted-foreground text-sm">{m.label}</p>
                                        <p className="my-3 text-3xl font-semibold tabular-nums">{m.value}</p>
                                        <p className="text-muted-foreground text-xs leading-relaxed">{m.hint}</p>
                                    </Link>
                                ))}
                            </div>
                            {!overview.metrics.length && (
                                <p className="bg-card rounded-xl border p-6 text-sm">
                                    Your workspace is ready. Use the actions permitted by your role, or ask your Owner for access.
                                </p>
                            )}
                        </section>
                        <p className="text-muted-foreground text-xs">
                            Starting a new shop? Add a product or service first. Enter opening stock for existing stock, or receive purchased goods
                            through Purchasing. Service-only businesses do not need stock or cash registers unless they use them.
                        </p>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
