import { useMemo, useState } from 'react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { AgendaView } from '@/components/calendar/agenda-view';
import { CalendarHeader } from '@/components/calendar/calendar-header';
import { EventFormDialog } from '@/components/calendar/event-form-dialog';
import { GoogleConnectCard } from '@/components/calendar/google-connect-card';
import { MonthView } from '@/components/calendar/month-view';
import { TimeGrid } from '@/components/calendar/time-grid';
import type { CalendarView, EventInstance, GoogleConnection } from '@/components/calendar/types';
import { useCalendarEvents } from '@/components/calendar/use-calendar-events';
import { viewRange } from '@/components/calendar/utils';
import { Spinner } from '@/components/ui/spinner';
import type { BreadcrumbItem } from '@/types';
import { eachDayOfInterval } from 'date-fns';

interface Props {
    googleConnection: GoogleConnection | null;
}

export default function CalendarIndex({ googleConnection }: Props) {
    const [view, setView] = useState<CalendarView>('month');
    const [date, setDate] = useState(() => new Date());
    const [formOpen, setFormOpen] = useState(false);
    const [editingEvent, setEditingEvent] = useState<EventInstance | null>(null);
    const [initialDate, setInitialDate] = useState<Date | null>(null);

    const { start, end } = useMemo(() => viewRange(view, date), [view, date]);
    const { data: events = [], isLoading } = useCalendarEvents(start, end);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:calendar'), href: '/dashboard/calendar' },
    ];

    const openCreate = (slot?: Date) => {
        setEditingEvent(null);
        setInitialDate(slot ?? date);
        setFormOpen(true);
    };

    const openEdit = (event: EventInstance) => {
        setEditingEvent(event);
        setFormOpen(true);
    };

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('dashboard:calendar')} className="overflow-hidden">
            <div className="flex h-full min-h-0 flex-col gap-3">
                <CalendarHeader
                    view={view}
                    date={date}
                    onViewChange={setView}
                    onDateChange={setDate}
                    onCreate={() => openCreate()}
                    actions={<GoogleConnectCard connection={googleConnection} />}
                />

                <div className="relative min-h-0 flex-1">
                    {isLoading && (
                        <div className="absolute inset-0 z-10 flex items-center justify-center bg-background">
                            <Spinner />
                        </div>
                    )}
                    {view === 'month' && <MonthView date={date} events={events} onEventClick={openEdit} onDayClick={openCreate} />}
                    {view === 'week' && (
                        <TimeGrid
                            days={eachDayOfInterval({ start, end })}
                            events={events}
                            onEventClick={openEdit}
                            onSlotClick={openCreate}
                        />
                    )}
                    {view === 'day' && <TimeGrid days={[date]} events={events} onEventClick={openEdit} onSlotClick={openCreate} />}
                    {view === 'agenda' && <AgendaView events={events} onEventClick={openEdit} />}
                </div>
            </div>

            <EventFormDialog open={formOpen} onOpenChange={setFormOpen} event={editingEvent} initialDate={initialDate} />
        </AdminLayout>
    );
}
