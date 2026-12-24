import { Link } from '@inertiajs/react';
import { ClipboardCheck } from 'lucide-react';

import { NotificationProps } from '../types';

export function FormSubmittedNotification({ notification }: NotificationProps) {
    const { client, form, is_update, url } = notification.data as unknown as {
        client: string;
        form: string;
        is_update: boolean;
        url: string;
    };

    return (
        <Link href={url} className="flex items-start gap-3">
            <ClipboardCheck className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
            <div className="min-w-0 flex-1">
                <p className="text-sm leading-snug">
                    <span className="font-medium">{client}</span>{' '}
                    <span className="text-muted-foreground">{t(is_update ? 'notifications:form_updated' : 'notifications:form_submitted')}</span>
                </p>
                <p className="mt-0.5 truncate text-xs text-muted-foreground">{form}</p>
            </div>
        </Link>
    );
}
