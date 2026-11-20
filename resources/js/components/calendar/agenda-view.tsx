import { format, isToday } from 'date-fns';

import { cn } from '@/lib/utils';

import type { EventInstance } from './types';
import { eventDotClass, eventStart } from './utils';

interface Props {
    events: EventInstance[];
    onEventClick: (event: EventInstance) => void;
}

export function AgendaView({ events, onEventClick }: Props) {
    if (events.length === 0) {
        return (
            <div className="flex h-40 items-center justify-center rounded-lg border text-sm text-muted-foreground">
                {t('calendar:empty')}
            </div>
        );
    }

    const byDay = events.reduce<Record<string, EventInstance[]>>((groups, event) => {
        const key = format(eventStart(event), 'yyyy-MM-dd');
        (groups[key] ??= []).push(event);
        return groups;
    }, {});

    return (
        <div className="space-y-4">
            {Object.entries(byDay).map(([key, dayEvents]) => {
                const day = new Date(`${key}T00:00:00`);

                return (
                    <div key={key} className="rounded-lg border">
                        <div className={cn('border-b px-3 py-2 text-sm font-medium', isToday(day) && 'text-primary')}>
                            {format(day, 'EEEE, PPP')}
                        </div>
                        <div className="divide-y">
                            {dayEvents.map((event, i) => (
                                <button
                                    key={`${event.uuid}-${event.starts_at}-${i}`}
                                    type="button"
                                    onClick={() => onEventClick(event)}
                                    className="flex w-full items-center gap-3 px-3 py-2 text-left text-sm hover:bg-muted"
                                >
                                    <span className={cn('size-2 shrink-0 rounded-full', eventDotClass(event.color))} />
                                    <span className="w-28 shrink-0 text-xs text-muted-foreground">
                                        {event.is_all_day
                                            ? t('calendar:all_day')
                                            : `${format(new Date(event.starts_at), 'HH:mm')} – ${format(new Date(event.ends_at), 'HH:mm')}`}
                                    </span>
                                    <span className="truncate font-medium">{event.title}</span>
                                </button>
                            ))}
                        </div>
                    </div>
                );
            })}
        </div>
    );
}
