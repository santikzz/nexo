import { Button } from '@/components/ui/button';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import { AppNotification } from '@/types';
import { Check, X } from 'lucide-react';
import { resolveNotificationComponent } from './registry';

interface Props {
    notification: AppNotification;
    onMarkRead?: (id: string) => void;
    onDelete?: (id: string) => void;
}

export function NotificationItem({ notification, onMarkRead, onDelete }: Props) {
    const Component = resolveNotificationComponent(notification.data.component);
    const isUnread = !notification.read_at;

    return (
        <div
            className="group relative flex items-start gap-3 px-4 py-3 transition-colors hover:bg-muted"
            onClick={() => isUnread && onMarkRead?.(notification.id)}
        >
            <div className="min-w-0 flex-1">
                <Component notification={notification} />
                <p className="mt-1 text-[11px] text-muted-foreground">{notification.created_at_ago}</p>
            </div>

            {isUnread && (
                <span className="mt-1.5 size-2 shrink-0 rounded-full bg-primary group-hover:opacity-0" />
            )}

            {(onMarkRead || onDelete) && (
                <div className="absolute right-3 top-2.5 hidden items-center gap-0.5 group-hover:flex">
                    {isUnread && onMarkRead && (
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className="size-7 text-muted-foreground hover:text-foreground"
                                    onClick={(e) => {
                                        e.stopPropagation();
                                        onMarkRead(notification.id);
                                    }}
                                >
                                    <Check className="size-3.5" />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>{t('notifications:mark_read')}</TooltipContent>
                        </Tooltip>
                    )}
                    {onDelete && (
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className="size-7 text-muted-foreground hover:text-destructive"
                                    onClick={(e) => {
                                        e.stopPropagation();
                                        onDelete(notification.id);
                                    }}
                                >
                                    <X className="size-3.5" />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>{t('notifications:delete')}</TooltipContent>
                        </Tooltip>
                    )}
                </div>
            )}
        </div>
    );
}
