import { Link } from '@inertiajs/react';
import { format } from 'date-fns';
import { CalendarClock } from 'lucide-react';

import { NotificationProps } from '../types';

export function LinkedInExpiringNotification({ notification }: NotificationProps) {
    const { project, account, expires_at, url } = notification.data as unknown as {
        project: string | null;
        account: string | null;
        expires_at: string | null;
        url: string;
    };

    return (
        <Link href={url} className="flex items-start gap-3">
            <CalendarClock className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
            <div className="min-w-0 flex-1">
                <p className="text-sm leading-snug">
                    <span className="font-medium">{t('notifications:linkedin_expiring', { name: account ?? 'LinkedIn' })}</span>
                    {project && <span className="text-muted-foreground"> · {project}</span>}
                </p>
                {expires_at && (
                    <p className="mt-0.5 text-xs text-muted-foreground">
                        {t('notifications:linkedin_expiring_date', { date: format(new Date(expires_at), 'dd/MM/yyyy') })}
                    </p>
                )}
            </div>
        </Link>
    );
}
