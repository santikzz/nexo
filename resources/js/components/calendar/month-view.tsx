import { eachDayOfInterval, format, isSameDay, isSameMonth, isToday } from 'date-fns';

import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { cn } from '@/lib/utils';

import { EventBlock } from './event-block';
import type { EventInstance } from './types';
import { eventsForDay, viewRange } from './utils';

const MAX_VISIBLE = 3;

interface Props {
    date: Date;
    events: EventInstance[];
    onEventClick: (event: EventInstance) => void;
    onDayClick?: (day: Date) => void;
}

export function MonthView({ date, events, onEventClick, onDayClick }: Props) {
    const { start, end } = viewRange('month', date);
    const days = eachDayOfInterval({ start, end });
    const weekdays = days.slice(0, 7);

    return (
        <div className="flex h-full flex-col overflow-hidden rounded-lg border">
            <div className="grid grid-cols-7 border-b bg-muted">
                {weekdays.map((day) => (
                    <div key={day.toISOString()} className="px-2 py-1.5 text-center text-xs font-medium text-muted-foreground">
                        {format(day, 'EEE')}
                    </div>
                ))}
            </div>
            <div className="grid flex-1 auto-rows-fr grid-cols-7">
                {days.map((day) => {
                    const dayEvents = eventsForDay(events, day);
                    const hidden = dayEvents.length - MAX_VISIBLE;

                    return (
                        <div
                            key={day.toISOString()}
                            onClick={() => onDayClick?.(day)}
                            className={cn(
                                'flex min-h-24 cursor-pointer flex-col gap-0.5 border-r border-b p-1 last:border-r-0 hover:bg-muted',
                                !isSameMonth(day, date) && 'bg-muted text-muted-foreground',
                            )}
                        >
                            <span
                                className={cn(
                                    'mb-0.5 flex size-6 items-center justify-center rounded-full text-xs',
                                    isToday(day) && 'bg-primary font-semibold text-primary-foreground',
                                )}
                            >
                                {format(day, 'd')}
                            </span>
                            {dayEvents.slice(0, MAX_VISIBLE).map((event, i) => (
                                <EventBlock key={`${event.uuid}-${event.starts_at}-${i}`} event={event} onClick={onEventClick} />
                            ))}
                            {hidden > 0 && (
                                <Popover>
                                    <PopoverTrigger asChild>
                                        <button
                                            type="button"
                                            onClick={(e) => e.stopPropagation()}
                                            className="rounded px-1.5 text-left text-xs text-muted-foreground hover:bg-muted"
                                        >
                                            {t('calendar:more', { count: hidden })}
                                        </button>
                                    </PopoverTrigger>
                                    <PopoverContent className="w-64 space-y-1 p-2" onClick={(e) => e.stopPropagation()}>
                                        <p className="px-1 text-xs font-medium text-muted-foreground">{format(day, 'PPP')}</p>
                                        {dayEvents.map((event, i) => (
                                            <EventBlock key={`${event.uuid}-${event.starts_at}-${i}`} event={event} onClick={onEventClick} />
                                        ))}
                                    </PopoverContent>
                                </Popover>
                            )}
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
