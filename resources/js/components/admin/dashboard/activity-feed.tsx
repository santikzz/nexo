import { Link } from '@inertiajs/react';
import { Activity } from 'lucide-react';

import { NotificationItem } from '@/components/notifications/notification-item';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import type { AppNotification } from '@/types';

export function ActivityFeed({ activity }: { activity: AppNotification[] }) {
    return (
        <Card className="gap-0 p-0">
            <CardHeader className="flex flex-row items-center justify-between border-b p-5">
                <div className="space-y-1.5">
                    <CardTitle>{t('home:activity')}</CardTitle>
                    <CardDescription>{t('home:activity_hint')}</CardDescription>
                </div>
                <Link href="/dashboard/notifications" className="text-sm text-muted-foreground hover:text-foreground">
                    {t('common:view_all')}
                </Link>
            </CardHeader>
            <CardContent className="p-0">
                {activity.length === 0 ? (
                    <div className="flex h-32 flex-col items-center justify-center gap-2 text-sm text-muted-foreground">
                        <Activity className="size-7 opacity-40" />
                        {t('home:no_activity')}
                    </div>
                ) : (
                    <div className="divide-y">
                        {activity.map((notification) => (
                            <NotificationItem key={notification.id} notification={notification} />
                        ))}
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
