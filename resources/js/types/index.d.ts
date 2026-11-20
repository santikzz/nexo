import { InertiaLinkProps } from '@inertiajs/react';
import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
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
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon | null;
    isActive?: boolean;
    permission?: string; // global permission required (auth.user.permissions)
    count?: number; // numeric badge; only shown when > 0
    attention?: boolean; // plain dot, no number
}

export interface NavProject {
    uuid: string;
    name: string;
    color: string;
    logo?: string | null;
    pendingTasks?: number;
    openIssues?: number;
    archived?: boolean;
    permissions?: string[]; // effective project permissions of the viewer
}

export interface SharedData {
    name: string;
    auth: Auth;
    navProjects: NavProject[];
    navCounts: Record<string, number>;
    unreadNotifications: number;
    sidebarOpen: boolean;
    flash: {
        success?: string;
        error?: string;
        result?: string;
    };
    [key: string]: unknown;
}

export interface AppNotification {
    id: string;
    data: {
        component: string;
        [key: string]: unknown;
    };
    read_at: string | null;
    created_at: string;
    created_at_ago: string;
}

export interface User {
    id: number;
    uuid: string;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    accepted_at?: string | null;
    last_active_at?: string | null;
    two_factor_enabled?: boolean;
    created_at: string;
    updated_at: string;

    permissions?: string[];
    roles?: string[];
    is_client?: boolean;
    preferences?: UserPreferences | null;
    [key: string]: unknown;
}

// a type, not an interface, so it passes as inertia request data
export type SidebarPreference = {
    hidden: string[]; // links the person took out of the sidebar
    order: string[]; // links the person put in the sidebar, in their order
};

export interface UserPreferences {
    kanban_collapsed?: string[];
    sidebar?: SidebarPreference;
    [key: string]: unknown;
}