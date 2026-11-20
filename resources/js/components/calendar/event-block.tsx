import { format } from 'date-fns';
import { CloudCheck, Repeat } from 'lucide-react';

import { cn } from '@/lib/utils';

import type { EventInstance } from './types';
import { eventAccentClass } from './utils';

interface Props {
    event: EventInstance;
    onClick: (event: EventInstance) => void;
    // compact chips in the month grid, full blocks in time views
    variant?: 'chip' | 'block';
    className?: string;
}

export function EventBlock({ event, onClick, variant = 'chip', className }: Props) {
    const time = event.is_all_day ? t('calendar:all_day') : format(new Date(event.starts_at), 'HH:mm');
    const accent = eventAccentClass(event.color);

    if (variant === 'block') {
        return (
            <button
                type="button"
                onClick={(e) => {
                    e.stopPropagation();
                    onClick(event);
                }}
                className={cn(
                    'group relative flex h-full w-full min-w-0 flex-col items-start gap-0.5 overflow-hidden rounded-md border bg-card py-1 pr-2 pl-2.5 text-left text-xs shadow-sm transition-colors hover:bg-accent',
                    className,
                )}
            >
                <span className={cn('absolute inset-y-1 left-0 w-1 rounded-full', accent)} />
                <span className="w-full truncate font-medium text-foreground">{event.title}</span>
                <span className="flex w-full shrink-0 items-center gap-1 text-[10px] text-muted-foreground">
                    {time}
                    {event.is_recurring && <Repeat className="size-3" />}
                    {event.is_synced && <CloudCheck className="size-3" />}
                </span>
            </button>
        );
    }

    return (
        <button
            type="button"
            onClick={(e) => {
                e.stopPropagation();
                onClick(event);
            }}
            className={cn(
                'flex h-6 w-full min-w-0 items-center gap-1.5 overflow-hidden rounded-md px-1.5 text-left text-xs transition-colors hover:bg-accent',
                className,
            )}
        >
            <span className={cn('size-1.5 shrink-0 rounded-full', accent)} />
            <span className="truncate font-medium text-foreground">{event.title}</span>
            <span className="ml-auto flex shrink-0 items-center gap-1 text-muted-foreground">
                {event.is_recurring && <Repeat className="size-3" />}
                {event.is_synced && <CloudCheck className="size-3" />}
                <span className="tabular-nums">{time}</span>
            </span>
        </button>
    );
}
