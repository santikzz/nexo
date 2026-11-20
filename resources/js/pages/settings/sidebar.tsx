import { ChevronDown, ChevronUp, RotateCcw } from 'lucide-react';
import { type PropsWithChildren } from 'react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Switch } from '@/components/ui/switch';
import { groupDestinations, useSidebarLinks, type Destination } from '@/hooks/use-sidebar-links';
import SettingsLayout, { settingsBreadcrumb } from '@/layouts/settings/layout';
import { type BreadcrumbItem } from '@/types';

// every change saves at once, like the other personal settings
export default function SidebarSettings() {
    const { pinned, unpinned, customized, hide, pin, move, reset } = useSidebarLinks();

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        settingsBreadcrumb(),
        { title: t('settings:personal.sidebar'), href: '/settings/sidebar' },
    ];

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('settings:personal.sidebar')}>
            <SettingsLayout>
                <Card>
                    <CardHeader className="flex flex-row items-start justify-between gap-4">
                        <div className="space-y-1.5">
                            <CardTitle>{t('settings:sidebar.shown_title')}</CardTitle>
                            <CardDescription>{t('settings:sidebar.shown_description')}</CardDescription>
                        </div>
                        <Button variant="outline" size="sm" onClick={reset} disabled={!customized}>
                            <RotateCcw className="size-4" />
                            {t('settings:sidebar.reset')}
                        </Button>
                    </CardHeader>
                    <CardContent>
                        {pinned.length === 0 ? (
                            <EmptyList>{t('settings:sidebar.empty_shown')}</EmptyList>
                        ) : (
                            <ul className="divide-y rounded-md border">
                                {pinned.map((item, index) => {
                                    const name = t(item.label);
                                    return (
                                        <LinkRow key={item.key} item={item} shown onToggle={() => hide(item.key)}>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                disabled={index === 0}
                                                onClick={() => move(item.key, -1)}
                                                aria-label={t('settings:sidebar.move_up', { name })}
                                                title={t('settings:sidebar.move_up', { name })}
                                            >
                                                <ChevronUp className="size-4" />
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                disabled={index === pinned.length - 1}
                                                onClick={() => move(item.key, 1)}
                                                aria-label={t('settings:sidebar.move_down', { name })}
                                                title={t('settings:sidebar.move_down', { name })}
                                            >
                                                <ChevronDown className="size-4" />
                                            </Button>
                                        </LinkRow>
                                    );
                                })}
                            </ul>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('settings:sidebar.more_title')}</CardTitle>
                        <CardDescription>{t('settings:sidebar.more_description')}</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {unpinned.length === 0 && <EmptyList>{t('settings:sidebar.empty_more')}</EmptyList>}
                        {groupDestinations(unpinned).map((group) => (
                            <section key={group.group} className="space-y-2">
                                <h3 className="text-xs font-medium text-muted-foreground">{t(group.label)}</h3>
                                <ul className="divide-y rounded-md border">
                                    {group.items.map((item) => (
                                        <LinkRow key={item.key} item={item} shown={false} onToggle={() => pin(item.key)} />
                                    ))}
                                </ul>
                            </section>
                        ))}
                    </CardContent>
                </Card>
            </SettingsLayout>
        </AdminLayout>
    );
}

interface LinkRowProps extends PropsWithChildren {
    item: Destination;
    shown: boolean;
    onToggle: () => void;
}

// the switch says whether the link sits in the sidebar; turned off, it waits in "more"
function LinkRow({ item, shown, onToggle, children }: LinkRowProps) {
    const id = `sidebar-link-${item.key}`;

    return (
        <li className="flex items-center gap-3 px-3 py-1.5">
            <item.icon className="size-4 shrink-0 text-muted-foreground" aria-hidden />
            <label htmlFor={id} className="min-w-0 flex-1 cursor-pointer truncate py-1.5 text-sm font-medium">
                {t(item.label)}
            </label>
            {children && <div className="flex items-center">{children}</div>}
            <Switch id={id} checked={shown} onCheckedChange={onToggle} />
        </li>
    );
}

function EmptyList({ children }: PropsWithChildren) {
    return <p className="rounded-md border border-dashed px-3 py-6 text-center text-sm text-muted-foreground">{children}</p>;
}
