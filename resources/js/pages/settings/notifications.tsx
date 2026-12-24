import { router, usePage } from '@inertiajs/react';
import { CircleCheck, Unlink } from 'lucide-react';
import { useEffect, useState } from 'react';
import { siTelegram } from 'simple-icons';

import { AdminLayout } from '@/components/admin/admin-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Switch } from '@/components/ui/switch';
import SettingsLayout, { settingsBreadcrumb } from '@/layouts/settings/layout';
import { type BreadcrumbItem, type SharedData } from '@/types';

// mirrors App\Notifications\BaseNotification::KINDS
const KINDS = ['tasks', 'issues', 'issue_comments', 'calendar', 'marketing', 'forms'] as const;

// null when the organization has no telegram bot
type TelegramState = { bot: string; connected: boolean } | null;

type KindKey = 'muted_notifications' | 'telegram_notifications';

// a list of kinds in users.preferences. each change saves at once and rolls back if the server refuses
function useKinds(key: KindKey, initial: unknown) {
    const [kinds, setKinds] = useState<string[]>(Array.isArray(initial) ? initial : []);

    const toggle = (kind: string, include: boolean) => {
        const previous = kinds;
        const next = include ? [...kinds, kind] : kinds.filter((item) => item !== kind);
        setKinds(next);
        router.patch('/dashboard/preferences', { key, value: next }, {
            preserveScroll: true,
            preserveState: true,
            onError: () => setKinds(previous),
        });
    };

    return [kinds, toggle] as const;
}

export default function NotificationSettings() {
    const { auth, telegram } = usePage<SharedData & { telegram: TelegramState }>().props;
    const [muted, toggleMuted] = useKinds('muted_notifications', auth.user.preferences?.muted_notifications);
    const [sent, toggleSent] = useKinds('telegram_notifications', auth.user.preferences?.telegram_notifications);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        settingsBreadcrumb(),
        { title: t('settings:personal.notifications'), href: '/settings/notifications' },
    ];

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('settings:personal.notifications')}>
            <SettingsLayout>
                {telegram && <TelegramCard telegram={telegram} />}

                <Card>
                    <CardHeader>
                        <CardTitle>{t('settings:notify.title')}</CardTitle>
                        <CardDescription>{t(telegram ? 'settings:notify.description_telegram' : 'settings:notify.description')}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <ul className="divide-y overflow-hidden rounded-md border">
                            {telegram && (
                                <li className="flex h-9 items-center gap-4 bg-muted px-3 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase" aria-hidden>
                                    <span className="flex-1">{t('settings:notify.kind')}</span>
                                    <span className="w-16 text-center">{t('settings:notify.in_app')}</span>
                                    <span className="w-16 text-center">{t('settings:notify.telegram')}</span>
                                </li>
                            )}
                            {KINDS.map((kind) => {
                                const id = `notify-${kind}`;
                                const label = t(`settings:notify.${kind}`);
                                return (
                                    <li key={kind} className="flex items-center gap-4 px-3 py-3">
                                        <label htmlFor={id} className="flex-1 cursor-pointer space-y-0.5">
                                            <span className="block text-sm font-medium">{label}</span>
                                            <span className="block text-xs text-muted-foreground">{t(`settings:notify.${kind}_hint`)}</span>
                                        </label>
                                        <span className={telegram ? 'flex w-16 justify-center' : 'flex'}>
                                            <Switch
                                                id={id}
                                                aria-label={telegram ? `${label}: ${t('settings:notify.in_app')}` : undefined}
                                                checked={!muted.includes(kind)}
                                                onCheckedChange={(on) => toggleMuted(kind, !on)}
                                            />
                                        </span>
                                        {telegram && (
                                            <span className="flex w-16 justify-center">
                                                <Switch
                                                    aria-label={`${label}: ${t('settings:notify.telegram')}`}
                                                    checked={sent.includes(kind)}
                                                    disabled={!telegram.connected}
                                                    onCheckedChange={(on) => toggleSent(kind, on)}
                                                />
                                            </span>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                        <p className="mt-3 text-xs text-muted-foreground">{t('settings:notify.always')}</p>
                    </CardContent>
                </Card>
            </SettingsLayout>
        </AdminLayout>
    );
}

function TelegramCard({ telegram }: { telegram: NonNullable<TelegramState> }) {
    const [waiting, setWaiting] = useState(false);
    const [disconnecting, setDisconnecting] = useState(false);

    // the chat is linked in telegram, in another tab: look again when the person comes back
    useEffect(() => {
        if (!waiting || telegram.connected) return;

        const refresh = () => router.reload({ only: ['telegram'] });
        window.addEventListener('focus', refresh);
        return () => window.removeEventListener('focus', refresh);
    }, [waiting, telegram.connected]);

    const disconnect = () =>
        router.delete('/settings/telegram', {
            preserveScroll: true,
            onStart: () => setDisconnecting(true),
            onFinish: () => setDisconnecting(false),
        });

    return (
        <Card>
            <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between sm:gap-4">
                <div className="space-y-1.5">
                    <CardTitle>{t('settings:telegram.title')}</CardTitle>
                    {telegram.connected ? (
                        <CardDescription className="flex items-center gap-1.5">
                            <CircleCheck className="size-4 shrink-0 text-success" aria-hidden />
                            {t('settings:telegram.connected', { bot: telegram.bot })}
                        </CardDescription>
                    ) : (
                        <CardDescription>
                            {t(waiting ? 'settings:telegram.waiting' : 'settings:telegram.description', { bot: telegram.bot })}
                        </CardDescription>
                    )}
                </div>
                {telegram.connected ? (
                    <Button variant="outline" size="sm" className="shrink-0 self-start" disabled={disconnecting} onClick={disconnect}>
                        <Unlink className="size-4" />
                        {t('settings:telegram.disconnect')}
                    </Button>
                ) : (
                    <Button variant="outline" size="sm" asChild className="shrink-0 self-start">
                        {/* a full page visit in a new tab: the server sends the browser on to the bot */}
                        <a href="/settings/telegram/connect" target="_blank" rel="noopener noreferrer" onClick={() => setWaiting(true)}>
                            <svg viewBox="0 0 24 24" className="size-4" fill="currentColor" aria-hidden>
                                <path d={siTelegram.path} />
                            </svg>
                            {t('settings:telegram.connect')}
                        </a>
                    </Button>
                )}
            </CardHeader>
        </Card>
    );
}
