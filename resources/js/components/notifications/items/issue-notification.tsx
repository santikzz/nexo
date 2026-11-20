import { UserAvatar } from '@/components/nebula/user-avatar';
import { Link } from '@inertiajs/react';
import { NotificationProps } from '../types';

export function IssueNotification({ notification }: NotificationProps) {
    const { title, project, description, created_by, avatar, url } = notification.data as unknown as {
        title: string;
        project: string;
        description: string | null;
        created_by: string;
        avatar: string | null;
        url: string;
    };

    return (
        <Link href={url} className="flex items-start gap-3">
            <UserAvatar user={{ name: created_by, avatar: avatar ?? undefined }} className="size-8 shrink-0" />
            <div className="min-w-0 flex-1">
                <p className="text-sm leading-snug">
                    <span className="font-medium">{created_by}</span>{' '}
                    <span className="text-muted-foreground">{t('notifications:issue.reported_in')}</span>{' '}
                    <span className="font-medium">{project}</span>
                </p>
                <p className="mt-0.5 truncate text-sm font-medium">{title}</p>
                {description && <p className="mt-0.5 line-clamp-2 text-xs text-muted-foreground">{description}</p>}
            </div>
        </Link>
    );
}
