import { UserAvatar } from '@/components/nebula/user-avatar';
import { Link } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { NotificationProps } from '../types';

export function IssueCommentNotification({ notification }: NotificationProps) {
    const { title, ref, project, excerpt, is_internal, author, avatar, url } = notification.data as unknown as {
        title: string;
        ref: string;
        project: string;
        excerpt: string | null;
        is_internal: boolean;
        author: string | null;
        avatar: string | null;
        url: string;
    };

    return (
        <Link href={url} className="flex items-start gap-3">
            <UserAvatar user={{ name: author ?? '?', avatar: avatar ?? undefined }} className="size-8 shrink-0" />
            <div className="min-w-0 flex-1">
                <p className="text-sm leading-snug">
                    <span className="font-medium">{author ?? '-'}</span>{' '}
                    <span className="text-muted-foreground">
                        {is_internal ? t('notifications:issue.noted_on') : t('notifications:issue.replied_on')}
                    </span>{' '}
                    <span className="font-medium">#{ref}</span> <span className="text-muted-foreground">· {project}</span>
                </p>
                <p className="mt-0.5 flex items-center gap-1 truncate text-sm font-medium">
                    {is_internal && <Lock className="size-3 shrink-0 text-muted-foreground" />}
                    {title}
                </p>
                {excerpt && <p className="mt-0.5 line-clamp-2 text-xs text-muted-foreground">{excerpt}</p>}
            </div>
        </Link>
    );
}
