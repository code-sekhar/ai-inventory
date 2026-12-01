import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
    can_access_platform: boolean;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
}

export interface SharedData {
    workspace: {
        company: { id: number; name: string; currency: string; timezone: string } | null;
        branch: { id: number; name: string } | null;
        companies: { id: number; name: string }[];
        branches: { id: number; name: string }[];
        permissions: string[];
        roles: string[];
    };
    flash: { success?: string; error?: string };
    errors: Record<string, string>;
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}
