import { AppContent } from '@/components/app-content';
import AppLogo from '@/components/app-logo';
import { AppShell } from '@/components/app-shell';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarTrigger,
} from '@/components/ui/sidebar';
import { BreadcrumbItem } from '@/types';
import { Link } from '@inertiajs/react';
import { ArrowLeft, Building2, LayoutDashboard, ScrollText, ShieldCheck, Users } from 'lucide-react';
import { ReactNode } from 'react';

export default function PlatformLayout({ children, breadcrumbs = [] }: { children: ReactNode; breadcrumbs?: BreadcrumbItem[] }) {
    const items = [
        { title: 'Overview', url: route('platform.dashboard'), icon: LayoutDashboard },
        { title: 'Companies', url: route('platform.companies'), icon: Building2 },
        { title: 'Accounts', url: route('platform.users'), icon: Users },
        { title: 'Platform audit', url: route('platform.audit'), icon: ScrollText },
    ];
    return (
        <AppShell variant="sidebar">
            <Sidebar collapsible="icon" variant="sidebar">
                <SidebarHeader className="h-20 justify-center border-b px-4">
                    <SidebarMenu>
                        <SidebarMenuItem>
                            <SidebarMenuButton size="lg" asChild>
                                <Link href={route('platform.dashboard')}>
                                    <AppLogo />
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                </SidebarHeader>
                <SidebarContent className="gap-6 pt-6">
                    <NavMain items={items} label="PLATFORM" />
                    <div className="bg-accent/40 mx-4 rounded-xl border border-dashed p-4 group-data-[collapsible=icon]:hidden">
                        <ShieldCheck className="text-primary mb-3 size-5" />
                        <p className="text-xs font-semibold">Installation overview</p>
                        <p className="text-muted-foreground mt-2 text-xs leading-relaxed">
                            Read-only foundation data across this installation. Access changes are made through the server CLI.
                        </p>
                    </div>
                </SidebarContent>
                <SidebarFooter className="border-t p-3">
                    <SidebarMenu>
                        <SidebarMenuItem>
                            <SidebarMenuButton asChild>
                                <Link href={route('dashboard', { workspace: 'start' })}>
                                    <ArrowLeft />
                                    <span>Company workspace</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                    <NavUser />
                </SidebarFooter>
            </Sidebar>
            <AppContent variant="sidebar" className="min-w-0">
                <header className="bg-card flex min-h-20 flex-wrap items-center justify-between gap-3 border-b px-4 py-3 md:px-7">
                    <div className="flex min-w-0 items-center gap-3">
                        <SidebarTrigger />
                        <Breadcrumbs breadcrumbs={[{ title: 'Platform', href: route('platform.dashboard') }, ...breadcrumbs]} />
                    </div>
                    <span className="bg-primary/10 text-primary inline-flex items-center gap-2 rounded-md px-3 py-1.5 text-xs font-medium">
                        <ShieldCheck className="size-4" />
                        Platform administration
                    </span>
                </header>
                <div className="flex flex-1 flex-col gap-6 p-4 md:p-7">{children}</div>
            </AppContent>
        </AppShell>
    );
}
