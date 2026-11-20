import { AdminLayout } from '@/components/admin/admin-layout';
import { NotificationItem } from '@/components/notifications/notification-item';
import { Button } from '@/components/ui/button';
import { useNotifications } from '@/hooks/use-notifications';
import { AppNotification } from '@/types';
import { Link, router } from '@inertiajs/react';
import { CheckCheck, Inbox } from 'lucide-react';

interface Props {
    notifications: {
        data: AppNotification[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}

export default function Notifications({ notifications }: Props) {
    const { unread, markRead, markAllRead, remove } = useNotifications();

    const reload = () => router.reload({ only: ['notifications'] });

    const handleMarkRead = async (id: string) => {
        await markRead(id);
        reload();
    };

    const handleDelete = async (id: string) => {
        await remove(id);
        reload();
    };

    const handleMarkAllRead = async () => {
        await markAllRead();
        reload();
    };

    return (
        <AdminLayout title={t('notifications:title')} breadcrumbs={[{ title: t('notifications:title'), href: '/dashboard/notifications' }]}>
            <div className="mx-auto w-full max-w-2xl px-4 py-6">
                <div className="mb-4 flex items-center justify-between">
                    <h1 className="text-xl font-semibold">{t('notifications:title')}</h1>
                    {unread > 0 && (
                        <Button variant="outline" size="sm" onClick={handleMarkAllRead} className="gap-1.5">
                            <CheckCheck className="size-3.5" />
                            {t('notifications:mark_all_read')}
                        </Button>
                    )}
                </div>

                {notifications.data.length === 0 ? (
                    <div className="flex flex-col items-center gap-2 rounded-xl border py-16 text-center">
                        <Inbox className="size-8 text-muted-foreground/50" />
                        <p className="text-sm font-medium">{t('notifications:empty')}</p>
                        <p className="text-xs text-muted-foreground">{t('notifications:empty_hint')}</p>
                    </div>
                ) : (
                    <div className="divide-y rounded-xl border">
                        {notifications.data.map((n) => (
                            <NotificationItem key={n.id} notification={n} onMarkRead={handleMarkRead} onDelete={handleDelete} />
                        ))}
                    </div>
                )}

                {(notifications.prev_page_url || notifications.next_page_url) && (
                    <div className="mt-4 flex justify-between">
                        <Button variant="outline" size="sm" asChild disabled={!notifications.prev_page_url}>
                            <Link href={notifications.prev_page_url ?? '#'} preserveScroll>
                                {t('common:previous')}
                            </Link>
                        </Button>
                        <Button variant="outline" size="sm" asChild disabled={!notifications.next_page_url}>
                            <Link href={notifications.next_page_url ?? '#'} preserveScroll>
                                {t('common:next')}
                            </Link>
                        </Button>
                    </div>
                )}
            </div>
        </AdminLayout>
    );
}
