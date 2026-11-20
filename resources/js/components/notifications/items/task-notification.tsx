import { Link } from '@inertiajs/react';
import { CheckCircle2, UserPlus } from 'lucide-react';

import { UserAvatar } from '@/components/nebula/user-avatar';
import { NotificationProps } from '../types';

export function TaskNotification({ notification }: NotificationProps) {
    const { event, title, project, project_color, actor, avatar, url } = notification.data as unknown as {
        event: 'assigned' | 'completed';
        title: string;
        project: string;
        project_color: string;
        actor: string | null;
        avatar: string | null;
        url: string;
    };

    const action = event === 'completed' ? t('notifications:task.completed') : t('notifications:task.assigned');

    return (
        <Link href={url} className="flex items-start gap-3">
            {actor ? (
                <UserAvatar user={{ name: actor, avatar: avatar ?? undefined }} className="size-8 shrink-0" />
            ) : (
                <div className="flex size-8 shrink-0 items-center justify-center rounded-full bg-muted">
                    {event === 'completed' ? (
                        <CheckCircle2 className="size-4 text-primary" />
                    ) : (
                        <UserPlus className="size-4 text-primary" />
                    )}
                </div>
            )}
            <div className="min-w-0 flex-1">
                <p className="text-sm leading-snug">
                    {actor && <span className="font-medium">{actor} </span>}
                    <span className="text-muted-foreground">{action}</span>
                </p>
                <p className="mt-0.5 truncate text-sm font-medium">{title}</p>
                <p className="mt-0.5 flex items-center gap-1.5 text-xs text-muted-foreground">
                    <span className="size-2 shrink-0 rounded-full" style={{ backgroundColor: project_color }} />
                    {project}
                </p>
            </div>
        </Link>
    );
}
