import { differenceInMinutes, format, isToday, startOfDay } from 'date-fns';
import { useEffect, useRef } from 'react';

import { cn } from '@/lib/utils';

import { EventBlock } from './event-block';
import type { EventInstance } from './types';
import { eventsForDay } from './utils';

const HOUR_HEIGHT = 56;
const HOURS = Array.from({ length: 24 }, (_, i) => i);

interface Positioned {
    event: EventInstance;
    top: number;
    height: number;
    lane: number;
    lanes: number;
}

// assign overlapping events to side-by-side lanes within a day column
function layoutDay(events: EventInstance[], day: Date): Positioned[] {
    const dayStart = startOfDay(day);
    const timed = events.filter((e) => !e.is_all_day);

    const items = timed
        .map((event) => {
            const start = Math.max(0, differenceInMinutes(new Date(event.starts_at), dayStart));
            const end = Math.min(1440, differenceInMinutes(new Date(event.ends_at), dayStart));
            return { event, start, end: Math.max(end, start + 20) };
        })
        .sort((a, b) => a.start - b.start);

    const lanes: number[] = [];
    const positioned = items.map((item) => {
        let lane = lanes.findIndex((endsAt) => endsAt <= item.start);
        if (lane === -1) {
            lane = lanes.length;
            lanes.push(0);
        }
        lanes[lane] = item.end;
        return { ...item, lane };
    });

    return positioned.map(({ event, start, end, lane }) => ({
        event,
        top: (start / 60) * HOUR_HEIGHT,
        height: ((end - start) / 60) * HOUR_HEIGHT,
        lane,
        lanes: lanes.length,
    }));
}

interface Props {
    days: Date[];
    events: EventInstance[];
    onEventClick: (event: EventInstance) => void;
    onSlotClick: (date: Date) => void;
}

export function TimeGrid({ days, events, onEventClick, onSlotClick }: Props) {
    const scrollRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        // open scrolled to 7am so the working day is in view
        scrollRef.current?.scrollTo({ top: 7 * HOUR_HEIGHT });
    }, []);

    const allDayByDay = days.map((day) => eventsForDay(events, day).filter((e) => e.is_all_day));
    const hasAllDay = allDayByDay.some((list) => list.length > 0);

    return (
        <div className="flex h-full flex-col overflow-hidden rounded-lg border">
            <div className="grid border-b bg-muted" style={{ gridTemplateColumns: `4rem repeat(${days.length}, 1fr)` }}>
                <div />
                {days.map((day) => (
                    <div key={day.toISOString()} className="border-l px-2 py-1.5 text-center text-xs font-medium">
                        <span className="text-muted-foreground">{format(day, 'EEE')}</span>{' '}
                        <span
                            className={cn(
                                'inline-flex size-5 items-center justify-center rounded-full',
                                isToday(day) && 'bg-primary text-primary-foreground',
                            )}
                        >
                            {format(day, 'd')}
                        </span>
                    </div>
                ))}
            </div>

            {hasAllDay && (
                <div className="grid border-b" style={{ gridTemplateColumns: `4rem repeat(${days.length}, 1fr)` }}>
                    <div className="py-1 pr-2 text-right text-[10px] text-muted-foreground">{t('calendar:all_day')}</div>
                    {allDayByDay.map((list, i) => (
                        <div key={days[i].toISOString()} className="space-y-0.5 border-l p-0.5">
                            {list.map((event, j) => (
                                <EventBlock key={`${event.uuid}-${j}`} event={event} onClick={onEventClick} />
                            ))}
                        </div>
                    ))}
                </div>
            )}

            <div ref={scrollRef} className="flex-1 overflow-y-auto">
                <div className="grid" style={{ gridTemplateColumns: `4rem repeat(${days.length}, 1fr)` }}>
                    <div>
                        {HOURS.map((hour) => (
                            <div key={hour} className="relative border-b" style={{ height: HOUR_HEIGHT }}>
                                <span className="absolute -top-2 right-2 text-[10px] text-muted-foreground">
                                    {hour > 0 && `${String(hour).padStart(2, '0')}:00`}
                                </span>
                            </div>
                        ))}
                    </div>
                    {days.map((day) => (
                        <div key={day.toISOString()} className="relative border-l">
                            {HOURS.map((hour) => (
                                <div
                                    key={hour}
                                    className="border-b hover:bg-muted"
                                    style={{ height: HOUR_HEIGHT }}
                                    onClick={() => {
                                        const slot = startOfDay(day);
                                        slot.setHours(hour);
                                        onSlotClick(slot);
                                    }}
                                />
                            ))}
                            {layoutDay(eventsForDay(events, day), day).map(({ event, top, height, lane, lanes }, i) => (
                                <div
                                    key={`${event.uuid}-${event.starts_at}-${i}`}
                                    className="absolute px-px"
                                    style={{
                                        top,
                                        height,
                                        left: `${(lane / lanes) * 100}%`,
                                        width: `${100 / lanes}%`,
                                    }}
                                >
                                    <EventBlock event={event} onClick={onEventClick} variant="block" />
                                </div>
                            ))}
                        </div>
                    ))}
                </div>
            </div>
        </div>
    );
}
