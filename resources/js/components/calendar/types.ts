export type CalendarView = 'month' | 'week' | 'day' | 'agenda';

// one concrete occurrence as returned by /dashboard/calendar/events.
// recurring events appear once per expanded instance; event_starts_at
// keeps the series' own start so edits target the parent event.
export interface EventInstance {
    uuid: string;
    title: string;
    description: string | null;
    starts_at: string;
    ends_at: string;
    is_all_day: boolean;
    timezone: string;
    color: string | null;
    rrule: string | null;
    reminders: number[];
    is_recurring: boolean;
    is_synced: boolean;
    event_starts_at: string;
    event_ends_at: string;
}

export interface GoogleConnection {
    email: string | null;
    status: 'active' | 'revoked';
    last_synced_at: string | null;
}

export const EVENT_COLORS = ['blue', 'green', 'red', 'amber', 'purple', 'pink', 'teal'] as const;
export type EventColor = (typeof EVENT_COLORS)[number];
