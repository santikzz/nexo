import {
    addDays,
    addMonths,
    addWeeks,
    endOfDay,
    endOfMonth,
    endOfWeek,
    startOfDay,
    startOfMonth,
    startOfWeek,
} from 'date-fns';

import type { CalendarView, EventInstance } from './types';

// visible date range for a view, padded so the month grid's leading/trailing
// days from adjacent months still get their events.
export function viewRange(view: CalendarView, date: Date): { start: Date; end: Date } {
    switch (view) {
        case 'month':
            return {
                start: startOfWeek(startOfMonth(date), { weekStartsOn: 1 }),
                end: endOfWeek(endOfMonth(date), { weekStartsOn: 1 }),
            };
        case 'week':
            return {
                start: startOfWeek(date, { weekStartsOn: 1 }),
                end: endOfWeek(date, { weekStartsOn: 1 }),
            };
        case 'day':
            return { start: startOfDay(date), end: endOfDay(date) };
        case 'agenda':
            return { start: startOfDay(date), end: endOfDay(addDays(date, 30)) };
    }
}

export function shiftDate(view: CalendarView, date: Date, delta: 1 | -1): Date {
    switch (view) {
        case 'month':
            return addMonths(date, delta);
        case 'week':
            return addWeeks(date, delta);
        case 'day':
            return addDays(date, delta);
        case 'agenda':
            return addDays(date, delta * 30);
    }
}

// all-day boundaries arrive as plain 'YYYY-MM-DD' dates; parse them as local
// midnight so the event lands on the same calendar day in every timezone.
// timed events keep their absolute instant.
export function eventStart(event: EventInstance): Date {
    return event.is_all_day ? startOfDay(new Date(`${event.starts_at}T00:00:00`)) : new Date(event.starts_at);
}

export function eventEnd(event: EventInstance): Date {
    return event.is_all_day ? endOfDay(new Date(`${event.ends_at}T00:00:00`)) : new Date(event.ends_at);
}

// events overlapping a given day, all-day/multi-day ones first
export function eventsForDay(events: EventInstance[], day: Date): EventInstance[] {
    const dayStart = startOfDay(day).getTime();
    const dayEnd = endOfDay(day).getTime();

    return events
        .filter((event) => {
            const start = eventStart(event).getTime();
            const end = eventEnd(event).getTime();
            return start <= dayEnd && end >= dayStart;
        })
        .sort((a, b) => {
            if (a.is_all_day !== b.is_all_day) return a.is_all_day ? -1 : 1;
            return new Date(a.starts_at).getTime() - new Date(b.starts_at).getTime();
        });
}

// color drives only the accent (left bar / dot); the chip body stays on neutral
// shadcn tokens so events read as part of the app, not a rainbow.
const ACCENT_CLASSES: Record<string, string> = {
    blue: 'bg-blue-500',
    green: 'bg-emerald-500',
    red: 'bg-rose-500',
    amber: 'bg-amber-500',
    purple: 'bg-violet-500',
    pink: 'bg-pink-500',
    teal: 'bg-teal-500',
};

export function eventAccentClass(color: string | null): string {
    return ACCENT_CLASSES[color ?? 'blue'] ?? ACCENT_CLASSES.blue;
}

export const eventDotClass = eventAccentClass;
