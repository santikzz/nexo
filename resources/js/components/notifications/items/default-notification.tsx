import { Bell } from 'lucide-react';
import { NotificationProps } from '../types';

// fallback renderer for any notification whose component slug is not registered.
export function DefaultNotification({ notification }: NotificationProps) {
    const { title, message } = notification.data as { title?: string; message?: string };

    return (
        <div className="flex items-start gap-3">
            <Bell className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
            <div className="min-w-0 flex-1">
                <p className="truncate text-sm font-medium">{title ?? t('notifications:title')}</p>
                {message && <p className="line-clamp-2 text-xs text-muted-foreground">{message}</p>}
            </div>
        </div>
    );
}
