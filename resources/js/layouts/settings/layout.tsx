import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { canOpen } from '@/hooks/use-sidebar-links';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Bell, Bot, KeyRound, Palette, PanelLeft, UserIcon, type LucideIcon } from 'lucide-react';
import { type PropsWithChildren } from 'react';

interface Tab {
    href: string;
    label: string;
    icon: LucideIcon;
    permission?: string;
}

// my account: what belongs to one person. the organization lives in the
// administration (components/admin/admin-settings-layout.tsx).
export const SETTINGS_TABS: Tab[] = [
    { href: '/settings/profile', label: 'settings:personal.profile', icon: UserIcon },
    { href: '/settings/security', label: 'settings:personal.security', icon: KeyRound },
    { href: '/settings/appearance', label: 'settings:personal.appearance', icon: Palette },
    { href: '/settings/notifications', label: 'settings:personal.notifications', icon: Bell },
    { href: '/settings/sidebar', label: 'settings:personal.sidebar', icon: PanelLeft },
    { href: '/settings/api-tokens', label: 'settings:personal.api', icon: Bot, permission: 'api.use' },
];

// breadcrumb root shared by every personal settings page
export const settingsBreadcrumb = () => ({ title: t('settings:personal.title'), href: '/settings/profile' });

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { url, props } = usePage<SharedData>();
    const path = url.split('?')[0];
    const tabs = SETTINGS_TABS.filter((tab) => canOpen(props.auth.user, tab));

    return (
        <div className="px-4 py-6">
            <div className="mb-6">
                <h1 className="text-xl font-semibold tracking-tight">{t('settings:personal.title')}</h1>
                <p className="text-sm text-muted-foreground">{t('settings:personal.description')}</p>
            </div>

            <div className="flex flex-col lg:flex-row lg:space-x-12">
                <aside className="w-full shrink-0 lg:w-48">
                    <nav aria-label={t('settings:personal.title')} className="flex flex-col space-y-1">
                        {tabs.map((tab) => {
                            const active = path === tab.href;
                            return (
                                <Button
                                    key={tab.href}
                                    size="sm"
                                    variant="ghost"
                                    asChild
                                    className={cn('w-full justify-start', active && 'bg-accent font-semibold text-primary hover:bg-accent hover:text-primary')}
                                >
                                    <Link href={tab.href} aria-current={active ? 'page' : undefined}>
                                        <tab.icon className="size-4" />
                                        {t(tab.label)}
                                    </Link>
                                </Button>
                            );
                        })}
                    </nav>
                </aside>

                <Separator className="my-6 lg:hidden" />

                <section className="min-w-0 flex-1 space-y-6">{children}</section>
            </div>
        </div>
    );
}
