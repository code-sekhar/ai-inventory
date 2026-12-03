import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { ArrowDownUp, Boxes, Building2, LayoutDashboard, List, Mail, MapPin, Package, ScrollText, Settings2, ShieldCheck, Users } from 'lucide-react';
import AppLogo from './app-logo';

export function AppSidebar() {
    const { workspace, auth } = usePage<SharedData>().props;
    const can = (permission: string) => workspace.permissions.includes(permission);
    const items: NavItem[] = [
        ...(!workspace.company || can('dashboard.view') ? [{ title: 'Overview', url: route('dashboard'), icon: LayoutDashboard }] : []),
        ...(
            [
                ['Service jobs', 'service.jobs.view', route('service.index'), Package],
                ['Service reports', 'service.reports', route('service.reports'), ScrollText],
                ['Point of sale', 'pos.use', route('pos.index'), LayoutDashboard],
                ...(
                    [
                        'customers',
                        'invoices',
                        'collections',
                        'returns',
                        'refunds',
                        'registers',
                        'sessions',
                        'carts',
                        'receivables',
                        'reports',
                    ] as const
                ).map(
                    (section) =>
                        [
                            {
                                customers: 'Customers',
                                invoices: 'Sales invoices',
                                collections: 'Customer collections',
                                returns: 'Return credits',
                                refunds: 'Manual refunds',
                                registers: 'Cash registers',
                                sessions: 'Register sessions',
                                carts: 'Held carts',
                                receivables: 'Unpaid invoices',
                                reports: 'Sales reports',
                            }[section],
                            {
                                customers: 'customers.view',
                                invoices: 'sales.view',
                                collections: 'collections.view',
                                returns: 'returns.view',
                                refunds: 'refunds.view',
                                registers: 'registers.view',
                                sessions: 'registers.view',
                                carts: 'pos.use',
                                receivables: 'receivables.view',
                                reports: 'sales.reports',
                            }[section],
                            route('sales.index', { section }),
                            ScrollText,
                        ] as const,
                ),
                ['Products', 'products.view', route('products.index'), Package],
                ['Categories', 'catalog.categories.manage', route('catalog.index', { section: 'categories' }), List],
                ['Brands', 'catalog.brands.manage', route('catalog.index', { section: 'brands' }), List],
                ['Units', 'catalog.units.manage', route('catalog.index', { section: 'units' }), List],
                ['Stock overview', 'inventory.view', route('inventory.index', { section: 'overview' }), Boxes],
                ['Stock documents', 'inventory.view', route('inventory.index', { section: 'documents' }), ArrowDownUp],
                ['Stock ledger', 'inventory.ledger.view', route('inventory.index', { section: 'ledger' }), ScrollText],
                ['Serial identities', 'inventory.view', route('inventory.index', { section: 'serials' }), Package],
                ['Low-stock report', 'inventory.view', route('inventory.index', { section: 'low-stock' }), Boxes],
                ['Suppliers', 'suppliers.view', route('purchasing.index', { section: 'suppliers' }), Users],
                ['Purchase orders', 'purchases.view', route('purchasing.index', { section: 'orders' }), Package],
                ['Goods receipts', 'inventory.view', route('purchasing.index', { section: 'receipts' }), Boxes],
                ['Supplier bills', 'supplier-bills.view', route('purchasing.index', { section: 'bills' }), ScrollText],
                ['Supplier payments', 'supplier-payments.view', route('purchasing.index', { section: 'payments' }), ArrowDownUp],
                ['Unpaid supplier bills', 'payables.view', route('purchasing.index', { section: 'payables' }), ScrollText],
            ] as const
        )
            .filter((item) => can(item[1]) && (item[1] !== 'payables.view' || (can('supplier-bills.view') && can('supplier-payments.view'))))
            .map(([title, , url, icon]) => ({ title, url, icon })),
        ...(
            [
                ['Branches', 'branches', 'branches.manage', Building2],
                ['Stock locations', 'locations', 'locations.manage', MapPin],
                ['Team members', 'members', 'members.manage', Users],
                ['Invitations', 'invitations', 'invitations.manage', Mail],
                ['Roles & permissions', 'roles', 'roles.manage', ShieldCheck],
                ['Company settings', 'company', 'company.manage', Settings2],
                ['Audit log', 'audit', 'audit.view', ScrollText],
            ] as const
        )
            .filter((item) => can(item[2]))
            .map(([title, section, , icon]) => ({ title, url: route('workspace.index', { section }), icon })),
    ];
    return (
        <Sidebar collapsible="icon" variant="sidebar">
            <SidebarHeader className="h-20 justify-center border-b px-4">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={route('dashboard')}>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>
            <SidebarContent className="gap-6 pt-6">
                {[
                    ['Overview', ['Overview']],
                    [
                        'Sell / POS',
                        [
                            'Point of sale',
                            'Sales invoices',
                            'Customer collections',
                            'Return credits',
                            'Manual refunds',
                            'Register sessions',
                            'Held carts',
                        ],
                    ],
                    [
                        'Products & Stock',
                        ['Products', 'Stock overview', 'Stock documents', 'Stock ledger', 'Serial identities', 'Categories', 'Brands', 'Units'],
                    ],
                    ['Purchasing', ['Suppliers', 'Purchase orders', 'Goods receipts', 'Supplier bills', 'Supplier payments']],
                    ['Service & Repairs', ['Service jobs']],
                    ['Customers', ['Customers']],
                    ['Reports', ['Sales reports', 'Unpaid invoices', 'Low-stock report', 'Unpaid supplier bills', 'Service reports']],
                    [
                        'Team & Settings',
                        [
                            'Cash registers',
                            'Branches',
                            'Stock locations',
                            'Team members',
                            'Invitations',
                            'Roles & permissions',
                            'Company settings',
                            'Audit log',
                        ],
                    ],
                ].map(([label, names]) => {
                    const group = (names as string[]).flatMap((name) => items.filter((item) => item.title === name));
                    return group.length ? <NavMain key={String(label)} label={String(label)} items={group} /> : null;
                })}
                <NavMain label="Help" items={[{ title: 'Getting started', url: route('getting-started'), icon: List }]} />
            </SidebarContent>
            <SidebarFooter className="border-t p-3">
                {auth.can_access_platform && (
                    <SidebarMenu>
                        <SidebarMenuItem>
                            <SidebarMenuButton asChild>
                                <Link href={route('platform.dashboard')}>
                                    <ShieldCheck />
                                    <span>Platform console</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                )}
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
