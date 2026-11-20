import { Link } from '@inertiajs/react';
import { format, isToday, isTomorrow } from 'date-fns';
import { Repeat } from 'lucide-react';
import { useMemo, useState } from 'react';

import { eventDotClass } from '@/components/calendar/utils';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

export interface UpcomingEvent {
    uuid: string;
    title: string;
    starts_at: string;
    ends_at: string;
    is_all_day: boolean;
    color: string | null;
    is_recurring: boolean;
}

const WINDOWS = [24, 48, 72] as const;
type Window = (typeof WINDOWS)[number];

const WINDOW_STORAGE_KEY = 'dashboard.upcoming_events.window';
const DEFAULT_WINDOW: Window = 48;

function loadWindow(): Window {
    const stored = Number(localStorage.getItem(WINDOW_STORAGE_KEY));
    return WINDOWS.includes(stored as Window) ? (stored as Window) : DEFAULT_WINDOW;
}

// all-day events arrive as 'YYYY-MM-DD' (parse as local midnight); timed ones as ISO
function eventStart(event: UpcomingEvent): Date {
    return event.is_all_day ? new Date(`${event.starts_at}T00:00:00`) : new Date(event.starts_at);
}

function eventEnd(event: UpcomingEvent): Date {
    return event.is_all_day ? new Date(`${event.ends_at}T00:00:00`) : new Date(event.ends_at);
}

function dayLabel(date: Date): string {
    if (isToday(date)) return t('home:today');
    if (isTomorrow(date)) return t('home:tomorrow');
    return format(date, 'EEE, MMM d');
}

export function UpcomingEvents({ events }: { events: UpcomingEvent[] }) {
    const [window, setWindow] = useState<Window>(loadWindow);

    const changeWindow = (value: string) => {
        const next = Number(value) as Window;
        setWindow(next);
        localStorage.setItem(WINDOW_STORAGE_KEY, String(next));
    };

    const visible = useMemo(() => {
        const limit = Date.now() + window * 3600000;
        return events.filter((event) => eventStart(event).getTime() <= limit);
    }, [events, window]);

    return (
        <Card className="flex h-full flex-col gap-0 p-0">
            <CardHeader className="flex flex-row items-start justify-between gap-4 border-b p-5">
                <div className="space-y-1.5">
                    <CardTitle>{t('home:upcoming_events')}</CardTitle>
                    <CardDescription>{t('home:upcoming_events_hint')}</CardDescription>
                </div>
                <Select value={String(window)} onValueChange={changeWindow}>
                    <SelectTrigger className="w-28">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {WINDOWS.map((hours) => (
                            <SelectItem key={hours} value={String(hours)}>
                                {t('home:next_hours', { count: hours })}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </CardHeader>
            <CardContent className="flex h-72 flex-col overflow-y-auto p-0">
                {visible.length === 0 ? (
                    <div className="flex flex-1 items-center justify-center text-sm text-muted-foreground">
                        {t('home:no_upcoming_events')}
                    </div>
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('calendar:event_title')}</TableHead>
                                <TableHead>{t('home:when')}</TableHead>
                                <TableHead className="text-right">{t('home:time')}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {visible.map((event, index) => {
                                const start = eventStart(event);

                                return (
                                    <TableRow key={`${event.uuid}-${index}`} className="cursor-pointer">
                                        <TableCell className="font-medium">
                                            <Link href="/dashboard/calendar" className="flex items-center gap-2">
                                                <span className={`size-2.5 shrink-0 rounded-full ${eventDotClass(event.color)}`} />
                                                {event.title}
                                                {event.is_recurring && <Repeat className="size-3.5 text-muted-foreground" />}
                                            </Link>
                                        </TableCell>
                                        <TableCell className="text-sm whitespace-nowrap text-muted-foreground">
                                            <span className="font-medium text-foreground">{dayLabel(start)}</span>
                                            {' - '}
                                            {format(start, 'MMM d, yyyy')}
                                        </TableCell>
                                        <TableCell className="text-right text-sm whitespace-nowrap text-muted-foreground">
                                            {event.is_all_day
                                                ? t('calendar:all_day')
                                                : `${format(start, 'HH:mm')} – ${format(eventEnd(event), 'HH:mm')}`}
                                        </TableCell>
                                    </TableRow>
                                );
                            })}
                        </TableBody>
                    </Table>
                )}
            </CardContent>
        </Card>
    );
}
