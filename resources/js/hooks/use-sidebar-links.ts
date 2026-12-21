import { ADMIN_GROUPS } from '@/components/admin/admin-settings-layout';
import { hasPermission } from '@/lib/utils';
import type { SharedData, SidebarPreference, User } from '@/types';
import { router, usePage } from '@inertiajs/react';
import {
    CalendarDays,
    ClipboardList,
    Clock,
    FileText,
    LayoutGrid,
    ListTodo,
    MessageSquareWarning,
    Sparkles,
    UserIcon,
    Vault,
    type LucideIcon,
} from 'lucide-react';

export type DestinationGroup = 'work' | 'personal' | 'admin';

export interface Destination {
    key: string;
    label: string; // translation key
    href: string;
    icon: LucideIcon;
    group: DestinationGroup;
    permission?: string;
    pinned?: boolean; // in the sidebar until the person hides it
    exact?: boolean; // active only on its own url, not on the pages below it
    count?: string; // key in navCounts
}

// the order of the list is the default order of the sidebar
export const WORK_DESTINATIONS: Destination[] = [
    { key: 'dashboard', label: 'dashboard:dashboard', href: '/dashboard', icon: LayoutGrid, group: 'work', pinned: true, exact: true },
    { key: 'issues', label: 'dashboard:issues', href: '/dashboard/issues', icon: MessageSquareWarning, group: 'work', pinned: true, count: 'issues' },
    { key: 'documents', label: 'dashboard:documents', href: '/dashboard/documents', icon: FileText, group: 'work', permission: 'documents.use', pinned: true },
    { key: 'calendar', label: 'dashboard:calendar', href: '/dashboard/calendar', icon: CalendarDays, group: 'work', permission: 'calendar.use', pinned: true },
    { key: 'prompts', label: 'dashboard:prompts', href: '/dashboard/prompts', icon: Sparkles, group: 'work', permission: 'prompts.use', pinned: true },
    { key: 'forms', label: 'dashboard:forms', href: '/dashboard/forms', icon: ClipboardList, group: 'work', permission: 'forms.use', pinned: true },
    { key: 'vault', label: 'dashboard:vault', href: '/dashboard/vault', icon: Vault, group: 'work', permission: 'vault.use', pinned: true },
    { key: 'timesheet', label: 'timesheet:my_hours', href: '/dashboard/timesheet', icon: Clock, group: 'work', permission: 'timesheet.view' },
    { key: 'todo', label: 'dashboard:todo', href: '/dashboard/todo', icon: ListTodo, group: 'work', permission: 'todo.use' },
];

const PERSONAL_DESTINATIONS: Destination[] = [
    { key: 'account', label: 'settings:personal.title', href: '/settings/profile', icon: UserIcon, group: 'personal' },
];

const ADMIN_DESTINATIONS: Destination[] = ADMIN_GROUPS.flatMap((group) =>
    group.tabs.map((tab) => ({
        key: `admin.${tab.key}`,
        label: tab.label,
        href: `/dashboard/admin/${tab.key}`,
        icon: tab.icon,
        group: 'admin' as const,
        permission: tab.permission,
    })),
);

const DESTINATIONS = [...WORK_DESTINATIONS, ...PERSONAL_DESTINATIONS, ...ADMIN_DESTINATIONS];

export const DESTINATION_GROUPS: { group: DestinationGroup; label: string }[] = [
    { group: 'work', label: 'dashboard:nav_work' },
    { group: 'personal', label: 'dashboard:nav_personal' },
    { group: 'admin', label: 'admin:title' },
];

// a link is only shown to a person who may open it. pinning a link never grants access:
// the route and its policy still decide.
export function canOpen(user: User, target: { permission?: string }): boolean {
    return !target.permission || hasPermission(user, target.permission);
}

export function groupDestinations(destinations: Destination[]) {
    return DESTINATION_GROUPS.map((group) => ({ ...group, items: destinations.filter((item) => item.group === group.group) })).filter(
        (group) => group.items.length > 0,
    );
}

// the sidebar of one person: the links they keep in it, in their order, and the rest. a link the person never moved or hid follows its default, so a new
// pinned link shows up at the end of a customized sidebar.
export function useSidebarLinks() {
    const { user } = usePage<SharedData>().props.auth;
    const hidden = user.preferences?.sidebar?.hidden ?? [];
    const order = user.preferences?.sidebar?.order ?? [];

    const isPinned = (item: Destination) => !hidden.includes(item.key) && (item.pinned === true || order.includes(item.key));
    const rank = (item: Destination) => {
        const index = order.indexOf(item.key);
        return index === -1 ? order.length + DESTINATIONS.indexOf(item) : index;
    };

    const available = DESTINATIONS.filter((item) => canOpen(user, item));
    const pinned = available.filter(isPinned).sort((a, b) => rank(a) - rank(b));
    const unpinned = available.filter((item) => !isPinned(item));
    const keys = pinned.map((item) => item.key);

    // the sidebar and the settings page change at once; the server answer replaces the
    // optimistic props, or rolls them back when it refuses. only auth reloads, so the
    // page under the sidebar keeps its data.
    const save = (next: SidebarPreference) =>
        router
            .optimistic<SharedData>((props) => ({
                auth: { ...props.auth, user: { ...props.auth.user, preferences: { ...props.auth.user.preferences, sidebar: next } } },
            }))
            .patch('/dashboard/preferences', { key: 'sidebar', value: next }, { preserveScroll: true, preserveState: true, only: ['auth'] });

    const move = (key: string, step: -1 | 1) => {
        const from = keys.indexOf(key);
        const to = from + step;
        if (from === -1 || to < 0 || to >= keys.length) return;

        const next = [...keys];
        [next[from], next[to]] = [next[to], next[from]];
        save({ hidden, order: next });
    };

    return {
        all: available,
        pinned,
        unpinned,
        customized: hidden.length > 0 || order.length > 0,
        hide: (key: string) => save({ hidden: [...hidden.filter((item) => item !== key), key], order: keys.filter((item) => item !== key) }),
        pin: (key: string) => save({ hidden: hidden.filter((item) => item !== key), order: [...keys.filter((item) => item !== key), key] }),
        move,
        reset: () => save({ hidden: [], order: [] }),
    };
}
