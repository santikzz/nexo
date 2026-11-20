import { Link, usePage } from '@inertiajs/react';
import { ListTodo, Search } from 'lucide-react';
import { useEffect, useState } from 'react';

import { Breadcrumbs } from '@/components/breadcrumbs';
import { HeaderUser } from '@/components/header-user';
import { NotificationBell } from '@/components/notifications/notification-bell';
import { Button } from '@/components/ui/button';
import { TimerWidget } from '@/components/tasks/timer-widget';
import { ThemeToggle } from '@/components/theme-toggle';
import { Kbd } from '@/components/ui/kbd';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { hasPermission, isMac } from '@/lib/utils';
import { type BreadcrumbItem as BreadcrumbItemType, type SharedData } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    // resolve on the client after mount to keep SSR markup stable (no hydration mismatch)
    const [mac, setMac] = useState(false);
    useEffect(() => setMac(isMac()), []);
    const { auth } = usePage<SharedData>().props;

    return (
        <header className="flex h-14 shrink-0 items-center gap-2 border-b border-border bg-background px-4 md:px-6 transition-[width,height] ease-linear md:px-4">
            <div className="flex min-w-0 items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                <div className="hidden min-w-0 md:block">
                    <Breadcrumbs breadcrumbs={breadcrumbs} />
                </div>
            </div>
            <div className="flex flex-1 justify-center px-2">
                <button
                    type="button"
                    onClick={() => window.dispatchEvent(new Event('command-palette:open'))}
                    className="flex h-8 w-full max-w-md items-center gap-2 rounded-md border border-transparent bg-muted px-3 text-sm text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:border-primary focus-visible:bg-background focus-visible:outline-none"
                >
                    <Search className="size-4 shrink-0" />
                    <span className="truncate">{t('command:search')}</span>
                    <Kbd className="ml-auto hidden sm:inline-flex">{mac ? '⌘K' : 'Ctrl+K'}</Kbd>
                </button>
            </div>
            <div className="flex shrink-0 items-center gap-2">
                <TimerWidget />
                {hasPermission(auth.user, 'todo.use') && (
                    <Button variant="ghost" asChild className="h-9 w-9" title={t('dashboard:todo')}>
                        <Link href="/dashboard/todo">
                            <ListTodo className="h-4 w-4" />
                        </Link>
                    </Button>
                )}
                <NotificationBell />
                <ThemeToggle />
                <HeaderUser />
            </div>
        </header>
    );
}
