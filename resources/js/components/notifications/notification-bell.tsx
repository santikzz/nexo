import { Button } from '@/components/ui/button';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { useNotifications } from '@/hooks/use-notifications';
import { Link } from '@inertiajs/react';
import { Bell, CheckCheck, Inbox } from 'lucide-react';
import { NotificationItem } from './notification-item';

export function NotificationBell() {
    const { unread, notifications, markRead, markAllRead, remove } = useNotifications();

    return (
        <Popover>
            <PopoverTrigger asChild>
                <Button variant="ghost" className="relative h-9 w-9">
                    <Bell className="h-4 w-4" />
                    {unread > 0 && (
                        <span className="absolute right-1 top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-primary px-1 text-[10px] font-semibold tabular-nums text-primary-foreground">
                            {unread > 99 ? '99+' : unread}
                        </span>
                    )}
                </Button>
            </PopoverTrigger>
            <PopoverContent align="end" className="w-[380px] p-0">
                <div className="flex items-center justify-between px-4 py-3">
                    <span className="text-sm font-semibold">{t('notifications:title')}</span>
                    {unread > 0 && (
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={markAllRead}
                            className="h-7 gap-1.5 px-2 text-xs text-muted-foreground hover:text-foreground"
                        >
                            <CheckCheck className="size-3.5" />
                            {t('notifications:mark_all_read')}
                        </Button>
                    )}
                </div>
                <div className="max-h-[400px] overflow-y-auto border-t">
                    {notifications.length === 0 ? (
                        <div className="flex flex-col items-center gap-2 px-4 py-12 text-center">
                            <Inbox className="size-8 text-muted-foreground/50" />
                            <p className="text-sm font-medium">{t('notifications:empty')}</p>
                            <p className="text-xs text-muted-foreground">{t('notifications:empty_hint')}</p>
                        </div>
                    ) : (
                        <div className="divide-y">
                            {notifications.map((n) => (
                                <NotificationItem
                                    key={n.id}
                                    notification={n}
                                    onMarkRead={markRead}
                                    onDelete={remove}
                                />
                            ))}
                        </div>
                    )}
                </div>
                <div className="border-t p-1">
                    <Button variant="ghost" size="sm" asChild className="w-full text-xs text-muted-foreground hover:text-foreground">
                        <Link href="/dashboard/notifications">{t('notifications:view_all')}</Link>
                    </Button>
                </div>
            </PopoverContent>
        </Popover>
    );
}
