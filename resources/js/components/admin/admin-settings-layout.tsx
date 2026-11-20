import { cn, hasPermission } from '@/lib/utils';
import type { SharedData, User } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { type PropsWithChildren } from 'react';
import { Separator } from '@/components/ui/separator';
import { Button } from '@/components/ui/button';
import { Clock, FolderKanban, Receipt, ScrollText, SettingsIcon, ShieldCheck, TagIcon, UsersIcon, type LucideIcon } from 'lucide-react';

interface Tab {
    key: string;
    label: string;
    icon: LucideIcon;
    permission: string; // admin.* permission that opens the tab
}

interface Group {
    label: string;
    tabs: Tab[];
}

// one entry per administration module. a new module (door access, memberships)
// is one more tab here plus its admin.* permission.
export const ADMIN_GROUPS: Group[] = [
    {
        label: 'admin:group_people',
        tabs: [
            { key: 'users', label: 'admin:tabs.users', icon: UsersIcon, permission: 'admin.users' },
            { key: 'roles', label: 'admin:tabs.roles', icon: ShieldCheck, permission: 'admin.roles' },
            { key: 'audit', label: 'admin:tabs.audit', icon: ScrollText, permission: 'admin.audit' },
        ],
    },
    {
        label: 'admin:group_work',
        tabs: [
            { key: 'projects', label: 'admin:tabs.projects', icon: FolderKanban, permission: 'admin.projects' },
            { key: 'timesheets', label: 'admin:tabs.timesheets', icon: Clock, permission: 'admin.timesheets' },
            { key: 'invoices', label: 'admin:tabs.invoices', icon: Receipt, permission: 'admin.invoices' },
            { key: 'tags', label: 'admin:tabs.tags', icon: TagIcon, permission: 'admin.tags' },
        ],
    },
    {
        label: 'admin:group_organization',
        tabs: [
            { key: 'general', label: 'admin:tabs.general', icon: SettingsIcon, permission: 'admin.settings' },
        ],
    },
];

// the first module the user may open; null when they hold no admin.* permission
export function firstAdminTabHref(user: User): string | null {
    const tab = ADMIN_GROUPS.flatMap((group) => group.tabs).find((item) => hasPermission(user, item.permission));
    return tab ? `/dashboard/admin/${tab.key}` : null;
}

// breadcrumb root shared by every administration page
export const adminBreadcrumb = () => ({ title: t('admin:title'), href: '/dashboard/admin' });

interface Props extends PropsWithChildren {
    activeTab: string;
}

export function AdminSettingsLayout({ activeTab, children }: Props) {
    const { auth } = usePage<SharedData>().props;
    const groups = ADMIN_GROUPS.map((group) => ({ ...group, tabs: group.tabs.filter((tab) => hasPermission(auth.user, tab.permission)) })).filter(
        (group) => group.tabs.length > 0,
    );

    return (
        <div className="px-4 py-6">
            <div className="mb-6">
                <h1 className="text-xl font-semibold tracking-tight">{t('admin:title')}</h1>
                <p className="text-sm text-muted-foreground">{t('admin:description')}</p>
            </div>

            <div className="flex flex-col lg:flex-row lg:space-x-12">
                <aside className="w-full shrink-0 lg:w-48">
                    <nav aria-label={t('admin:title')} className="flex flex-col gap-4">
                        {groups.map((group) => (
                            <div key={group.label} className="space-y-1">
                                <p className="px-2.5 text-xs font-medium text-muted-foreground">{t(group.label)}</p>
                                {group.tabs.map((tab) => (
                                    <Button
                                        key={tab.key}
                                        size="sm"
                                        variant="ghost"
                                        asChild
                                        className={cn(
                                            'w-full justify-start',
                                            activeTab === tab.key && 'bg-accent font-semibold text-primary hover:bg-accent hover:text-primary',
                                        )}
                                    >
                                        <Link href={`/dashboard/admin/${tab.key}`} aria-current={activeTab === tab.key ? 'page' : undefined}>
                                            <tab.icon className="size-4" />
                                            {t(tab.label)}
                                        </Link>
                                    </Button>
                                ))}
                            </div>
                        ))}
                    </nav>
                </aside>

                <Separator className="my-6 lg:hidden" />

                <div className="min-w-0 flex-1">{children}</div>
            </div>
        </div>
    );
}
