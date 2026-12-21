import { Link } from '@inertiajs/react';
import { Megaphone } from 'lucide-react';

import { NotificationProps } from '../types';

export function SocialPublicationNotification({ notification }: NotificationProps) {
    const { event, project, caption, note, url } = notification.data as unknown as {
        event: string;
        project: string;
        caption: string | null;
        note: string | null;
        url: string;
    };

    return (
        <Link href={url} className="flex items-start gap-3">
            <Megaphone className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
            <div className="min-w-0 flex-1">
                <p className="text-sm leading-snug">
                    <span className="font-medium">{t(`notifications:publication.${event}`)}</span>{' '}
                    <span className="text-muted-foreground">· {project}</span>
                </p>
                {caption && <p className="mt-0.5 line-clamp-2 text-xs text-muted-foreground">{caption}</p>}
                {note && <p className="mt-0.5 line-clamp-2 text-xs text-destructive">{note}</p>}
            </div>
        </Link>
    );
}
