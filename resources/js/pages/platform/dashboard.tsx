import { PageHeading } from '@/components/workspace-ui';
import PlatformLayout from '@/layouts/platform-layout';
import { Head, Link } from '@inertiajs/react';
import { ArrowRight, Building2, MapPin, ShieldCheck, Users } from 'lucide-react';
import { PlatformAudit } from './index';

export default function PlatformDashboard({
    stats,
    recentAudit,
}: {
    stats: { companies: number; users: number; branches: number; memberships: number; locations: number; platformAdmins: number };
    recentAudit: PlatformAudit[];
}) {
    const cards = [
        { title: 'Companies', value: stats.companies, icon: Building2, url: route('platform.companies') },
        { title: 'Registered accounts', value: stats.users, icon: Users, url: route('platform.users') },
        { title: 'Platform administrators', value: stats.platformAdmins, icon: ShieldCheck, url: route('platform.users') },
    ];
    return (
        <PlatformLayout>
            <Head title="Platform overview" />
            <PageHeading
                eyebrow="Platform administration"
                title="Installation overview"
                description="A factual view of companies, accounts and foundation setup."
            />
            <div className="grid gap-4 md:grid-cols-3">
                {cards.map((card) => (
                    <Link
                        href={card.url}
                        key={card.title}
                        className="bg-card hover:bg-accent/30 flex items-center gap-4 rounded-xl border p-6 shadow-sm transition-colors"
                    >
                        <div className="bg-primary/10 text-primary rounded-xl p-3">
                            <card.icon className="size-6" />
                        </div>
                        <div className="flex-1">
                            <p className="text-3xl font-bold">{card.value}</p>
                            <h2 className="text-muted-foreground mt-1 text-xs">{card.title}</h2>
                        </div>
                        <ArrowRight className="text-muted-foreground size-4" />
                    </Link>
                ))}
            </div>
            <div className="grid gap-6 lg:grid-cols-2">
                <section className="bg-card rounded-xl border p-6">
                    <h2 className="font-semibold">Company foundation</h2>
                    <p className="text-muted-foreground mt-1 text-xs">Recorded configuration across all companies.</p>
                    <dl className="mt-6 divide-y text-sm">
                        {[
                            ['Branches', stats.branches],
                            ['Stock locations', stats.locations],
                            ['Company memberships', stats.memberships],
                        ].map(([label, value]) => (
                            <div key={label} className="flex items-center justify-between py-4">
                                <dt className="text-muted-foreground flex items-center gap-3">
                                    <MapPin className="size-4" />
                                    {label}
                                </dt>
                                <dd className="text-lg font-semibold">{value}</dd>
                            </div>
                        ))}
                    </dl>
                    <Link href={route('platform.companies')} className="text-primary mt-4 inline-flex items-center gap-2 text-sm font-medium">
                        Browse company foundations
                        <ArrowRight className="size-4" />
                    </Link>
                </section>
                <section className="bg-card rounded-xl border">
                    <div className="flex items-center justify-between border-b p-6">
                        <h2 className="font-semibold">Recent access changes</h2>
                        <Link href={route('platform.audit')} className="text-primary text-xs">
                            View audit history
                        </Link>
                    </div>
                    <div className="divide-y px-6">
                        {recentAudit.length ? (
                            recentAudit.map((entry) => (
                                <div key={entry.id} className="flex gap-3 py-4">
                                    <ShieldCheck className="text-primary mt-1 size-4 shrink-0" />
                                    <div className="min-w-0">
                                        <p className="text-sm font-semibold">
                                            {entry.after_access ? 'Platform access granted' : 'Platform access revoked'}
                                        </p>
                                        <p className="text-muted-foreground mt-1 text-xs break-all">{entry.target_email}</p>
                                        <p className="text-muted-foreground mt-1 text-xs">{new Date(entry.created_at).toLocaleString()}</p>
                                    </div>
                                </div>
                            ))
                        ) : (
                            <p className="text-muted-foreground py-12 text-center text-sm">No platform access changes recorded yet.</p>
                        )}
                    </div>
                </section>
            </div>
            <div className="bg-card text-muted-foreground rounded-xl border border-dashed p-5 text-sm">
                This console covers installation metadata. Company workspaces retain their own membership and permission checks. Revenue,
                subscriptions and shop operations are not reported here.
            </div>
        </PlatformLayout>
    );
}
