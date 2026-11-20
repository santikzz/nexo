import { format } from 'date-fns';
import { useMemo, useState } from 'react';

import { AgendaView } from '@/components/calendar/agenda-view';
import { CalendarHeader } from '@/components/calendar/calendar-header';
import { MonthView } from '@/components/calendar/month-view';
import type { CalendarView, EventInstance } from '@/components/calendar/types';
import { eventEnd, eventStart, viewRange } from '@/components/calendar/utils';

import type { Task } from './types';

const VIEWS: CalendarView[] = ['month', 'agenda'];

// priority drives the accent color so the calendar reads consistently with the
// priority badges shown everywhere else in the task views
const PRIORITY_COLOR: Record<string, string> = {
    low: 'teal',
    medium: 'blue',
    high: 'amber',
    urgent: 'red',
};

// all-day boundaries must be bare 'YYYY-MM-DD' dates (see calendar/utils.ts
// eventStart/eventEnd) — task dates are always full ISO datetimes, so strip
// the time component down to the local calendar day for all-day tasks.
function toDateBoundary(iso: string, isAllDay: boolean): string {
    return isAllDay ? format(new Date(iso), 'yyyy-MM-dd') : iso;
}

function toEventInstance(task: Task): EventInstance {
    const starts = toDateBoundary(task.planned_starts_at!, task.is_all_day);
    const ends = task.planned_ends_at ? toDateBoundary(task.planned_ends_at, task.is_all_day) : starts;

    return {
        uuid: task.uuid,
        title: task.title,
        description: null,
        starts_at: starts,
        ends_at: ends,
        is_all_day: task.is_all_day,
        timezone: '',
        color: PRIORITY_COLOR[task.priority] ?? 'blue',
        rrule: null,
        reminders: [],
        is_recurring: false,
        is_synced: false,
        event_starts_at: starts,
        event_ends_at: ends,
    };
}

interface Props {
    tasks: Task[];
    onTaskClick: (task: Task) => void;
    onDayClick?: (day: Date) => void;
}

export function TaskCalendarView({ tasks, onTaskClick, onDayClick }: Props) {
    const [view, setView] = useState<CalendarView>('month');
    const [date, setDate] = useState(() => new Date());

    const { start, end } = useMemo(() => viewRange(view, date), [view, date]);

    const scheduled = useMemo(() => tasks.filter((task) => task.planned_starts_at), [tasks]);
    const events = useMemo(() => scheduled.map(toEventInstance), [scheduled]);

    const agendaEvents = useMemo(
        () => events.filter((event) => eventStart(event) <= end && eventEnd(event) >= start),
        [events, start, end],
    );

    const handleEventClick = (event: EventInstance) => {
        const task = scheduled.find((t) => t.uuid === event.uuid);
        if (task) onTaskClick(task);
    };

    return (
        <div className="flex h-[calc(100vh-16rem)] min-h-[32rem] flex-col gap-3">
            <CalendarHeader
                view={view}
                date={date}
                onViewChange={setView}
                onDateChange={setDate}
                onCreate={onDayClick ? () => onDayClick(date) : undefined}
                views={VIEWS}
                createLabel={t('tasks:create')}
            />

            <div className="min-h-0 flex-1 overflow-y-auto">
                {view === 'month' && <MonthView date={date} events={events} onEventClick={handleEventClick} onDayClick={onDayClick} />}
                {view === 'agenda' && <AgendaView events={agendaEvents} onEventClick={handleEventClick} />}
            </div>
        </div>
    );
}
