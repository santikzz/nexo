import { Link } from '@inertiajs/react';
import { formatDistanceToNow } from 'date-fns';
import { CalendarClock } from 'lucide-react';

import { NotificationProps } from '../types';

export function EventReminderNotification({ notification }: NotificationProps) {
    const { title, starts_at, url } = notification.data as unknown as {
        title: string;
        starts_at: string;
        minutes_before: number;
        url: string;
    };

    const startsAt = new Date(starts_at);
    const when = formatDistanceToNow(startsAt, { addSuffix: true });

    return (
        <Link href={url} className="flex items-start gap-3">
            <div className="flex size-8 shrink-0 items-center justify-center rounded-full bg-muted">
                <CalendarClock className="size-4 text-primary" />
            </div>
            <div className="min-w-0 flex-1">
                <p className="text-sm leading-snug">{t('calendar:reminder_notification', { title, when })}</p>
                <p className="mt-0.5 text-xs text-muted-foreground">{startsAt.toLocaleString()}</p>
            </div>
        </Link>
    );
}
