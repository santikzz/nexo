import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import axios from 'axios';
import toast from 'react-hot-toast';

import type { EventInstance } from './types';

export interface EventPayload {
    title: string;
    description?: string | null;
    starts_at: string;
    ends_at: string;
    is_all_day?: boolean;
    timezone?: string;
    color?: string | null;
    rrule?: string | null;
    reminders?: number[];
}

const EVENTS_KEY = 'calendar-events';

export function useCalendarEvents(start: Date, end: Date) {
    return useQuery({
        queryKey: [EVENTS_KEY, start.toISOString(), end.toISOString()],
        queryFn: async (): Promise<EventInstance[]> => {
            const res = await axios.get('/dashboard/calendar/events', {
                params: { start: start.toISOString(), end: end.toISOString() },
            });
            return res.data.events;
        },
    });
}

function useInvalidateEvents() {
    const queryClient = useQueryClient();
    return () => queryClient.invalidateQueries({ queryKey: [EVENTS_KEY] });
}

function mutationError(error: unknown) {
    if (axios.isAxiosError(error) && error.response?.status === 422) {
        const errors = error.response.data?.errors ?? {};
        const first = Object.values(errors).flat()[0];
        toast.error(typeof first === 'string' ? first : t('common:error'));
        return;
    }
    toast.error(t('common:error'));
}

export function useCreateEvent() {
    const invalidate = useInvalidateEvents();

    return useMutation({
        mutationFn: (payload: EventPayload) => axios.post('/dashboard/calendar/events', payload),
        onSuccess: () => {
            invalidate();
            toast.success(t('calendar:event_created'));
        },
        onError: mutationError,
    });
}

export function useUpdateEvent() {
    const invalidate = useInvalidateEvents();

    return useMutation({
        mutationFn: ({ uuid, payload }: { uuid: string; payload: EventPayload }) =>
            axios.put(`/dashboard/calendar/events/${uuid}`, payload),
        onSuccess: () => {
            invalidate();
            toast.success(t('calendar:event_updated'));
        },
        onError: mutationError,
    });
}

export function useDeleteEvent() {
    const invalidate = useInvalidateEvents();

    return useMutation({
        // pass occurrence to remove a single instance of a recurring series
        mutationFn: ({ uuid, occurrence }: { uuid: string; occurrence?: string }) =>
            axios.delete(`/dashboard/calendar/events/${uuid}`, { params: occurrence ? { occurrence } : {} }),
        onSuccess: () => {
            invalidate();
            toast.success(t('calendar:event_deleted'));
        },
        onError: mutationError,
    });
}
