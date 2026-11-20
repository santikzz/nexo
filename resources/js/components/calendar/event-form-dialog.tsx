import { format } from 'date-fns';
import { Save, Trash2 } from 'lucide-react';
import { z } from 'zod';

import { ConfirmDeleteSimpleDialog } from '@/components/nebula/confirm-delete-simple';
import { SchemaForm } from '@/components/nebula/schema-form';
import type { FieldConfig } from '@/components/nebula/schema-form/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { cn } from '@/lib/utils';

import { DateTimePicker } from './date-time-picker';
import type { EventInstance } from './types';
import { EVENT_COLORS } from './types';
import { useCreateEvent, useDeleteEvent, useUpdateEvent } from './use-calendar-events';
import { eventDotClass } from './utils';

const eventSchema = z.object({
    title: z.string().min(1),
    description: z.string().optional(),
    starts_at: z.string().min(1),
    ends_at: z.string().min(1),
    is_all_day: z.boolean().optional(),
    color: z.string().optional(),
    recurrence: z.string(),
    reminders: z.array(z.number()).optional(),
});

type EventFormValues = z.infer<typeof eventSchema>;

const RECURRENCE_PRESETS: Record<string, string | null> = {
    none: null,
    daily: 'FREQ=DAILY',
    weekdays: 'FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR',
    weekly: 'FREQ=WEEKLY',
    monthly: 'FREQ=MONTHLY',
    yearly: 'FREQ=YEARLY',
};

const REMINDER_OPTIONS = [0, 5, 10, 30, 60, 1440];

function presetForRrule(rrule: string | null): string {
    if (!rrule) return 'none';
    const match = Object.entries(RECURRENCE_PRESETS).find(([, value]) => value === rrule);
    return match ? match[0] : 'custom';
}

function reminderLabel(minutes: number): string {
    if (minutes === 0) return t('calendar:reminder_at_start');
    if (minutes < 60) return t('calendar:reminder_minutes', { count: minutes });
    if (minutes < 1440) return t('calendar:reminder_hours', { count: minutes / 60 });
    return t('calendar:reminder_days', { count: minutes / 1440 });
}

// datetime-local wants local time without zone info
function toLocalInput(iso: string): string {
    return format(new Date(iso), "yyyy-MM-dd'T'HH:mm");
}

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    // null creates a new event, otherwise edits the instance's parent event
    event: EventInstance | null;
    // prefill for the create form when a day/slot was clicked
    initialDate?: Date | null;
}

export function EventFormDialog({ open, onOpenChange, event, initialDate }: Props) {
    const createEvent = useCreateEvent();
    const updateEvent = useUpdateEvent();
    const deleteEvent = useDeleteEvent();

    const loading = createEvent.isPending || updateEvent.isPending || deleteEvent.isPending;
    const customRrule = event ? presetForRrule(event.rrule) === 'custom' : false;

    const fields: FieldConfig[] = [
        { name: 'title', component: 'input', label: t('calendar:event_title'), required: true, colSpan: 2 },
        {
            name: 'starts_at',
            component: 'custom',
            label: t('calendar:starts_at'),
            // enables SchemaForm's form.watch so the time field reacts to all-day
            hidden: () => false,
            render: (field, values) => (
                <DateTimePicker value={field.value ?? ''} onChange={field.onChange} showTime={!values.is_all_day} />
            ),
        },
        {
            name: 'ends_at',
            component: 'custom',
            label: t('calendar:ends_at'),
            render: (field, values) => (
                <DateTimePicker value={field.value ?? ''} onChange={field.onChange} showTime={!values.is_all_day} />
            ),
        },
        { name: 'is_all_day', component: 'switch', label: t('calendar:all_day') },
        {
            name: 'color',
            component: 'custom',
            label: t('calendar:color'),
            render: (field) => (
                <div className="flex h-9 items-center gap-2">
                    {EVENT_COLORS.map((color) => (
                        <button
                            key={color}
                            type="button"
                            onClick={() => field.onChange(color)}
                            className={cn(
                                'size-6 rounded-full transition-transform',
                                eventDotClass(color),
                                field.value === color && 'scale-110 ring-2 ring-ring ring-offset-2',
                            )}
                        />
                    ))}
                </div>
            ),
        },
        {
            name: 'recurrence',
            component: 'select',
            label: t('calendar:recurrence'),
            disabled: customRrule,
            description: customRrule ? t('calendar:recurrence_custom_hint') : undefined,
            options: [
                ...Object.keys(RECURRENCE_PRESETS).map((key) => ({
                    label: t(`calendar:recurrence_${key}`),
                    value: key,
                })),
                ...(customRrule ? [{ label: t('calendar:recurrence_custom'), value: 'custom' }] : []),
            ],
        },
        {
            name: 'reminders',
            component: 'custom',
            label: t('calendar:reminders'),
            render: (field) => {
                const selected: number[] = field.value ?? [];
                const toggle = (minutes: number) =>
                    field.onChange(
                        selected.includes(minutes)
                            ? selected.filter((m) => m !== minutes)
                            : [...selected, minutes].sort((a, b) => a - b),
                    );

                return (
                    <div className="flex flex-wrap gap-1.5">
                        {REMINDER_OPTIONS.map((minutes) => (
                            <Badge
                                key={minutes}
                                variant={selected.includes(minutes) ? 'default' : 'outline'}
                                className="cursor-pointer select-none"
                                onClick={() => toggle(minutes)}
                            >
                                {reminderLabel(minutes)}
                            </Badge>
                        ))}
                    </div>
                );
            },
        },
        { name: 'description', component: 'textarea', label: t('calendar:description'), rows: 3, colSpan: 2 },
    ];

    const defaultValues: Partial<EventFormValues> = event
        ? {
              title: event.title,
              description: event.description ?? '',
              starts_at: toLocalInput(event.event_starts_at),
              ends_at: toLocalInput(event.event_ends_at),
              is_all_day: event.is_all_day,
              color: event.color ?? 'blue',
              recurrence: presetForRrule(event.rrule),
              reminders: event.reminders,
          }
        : {
              starts_at: initialDate ? format(initialDate, "yyyy-MM-dd'T'HH:mm") : '',
              ends_at: initialDate ? format(new Date(initialDate.getTime() + 3600000), "yyyy-MM-dd'T'HH:mm") : '',
              is_all_day: false,
              color: 'blue',
              recurrence: 'none',
              reminders: [],
          };

    const onSubmit = (data: EventFormValues) => {
        const payload = {
            title: data.title,
            description: data.description || null,
            starts_at: new Date(data.starts_at).toISOString(),
            ends_at: new Date(data.ends_at).toISOString(),
            is_all_day: data.is_all_day ?? false,
            timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
            color: data.color ?? 'blue',
            rrule: data.recurrence === 'custom' ? (event?.rrule ?? null) : RECURRENCE_PRESETS[data.recurrence],
            reminders: data.reminders ?? [],
        };

        const options = { onSuccess: () => onOpenChange(false) };

        if (event) {
            updateEvent.mutate({ uuid: event.uuid, payload }, options);
            return;
        }

        createEvent.mutate(payload, options);
    };

    const onDelete = (occurrence?: string) => {
        if (!event) return;
        deleteEvent.mutate({ uuid: event.uuid, occurrence }, { onSuccess: () => onOpenChange(false) });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{event ? t('calendar:edit_event') : t('calendar:new_event')}</DialogTitle>
                </DialogHeader>
                <SchemaForm
                    key={event ? `${event.uuid}-${event.starts_at}` : 'create'}
                    schema={eventSchema}
                    fields={fields}
                    defaultValues={defaultValues}
                    loading={loading}
                    onSubmit={onSubmit}
                    submitLabel={t('common:save')}
                    submitIcon={Save}
                    onCancel={() => onOpenChange(false)}
                    cancelLabel={t('common:cancel')}
                    after={
                        event ? (
                            <div className="flex gap-2">
                                {event.is_recurring && (
                                    <ConfirmDeleteSimpleDialog
                                        onConfirm={() => onDelete(event.starts_at)}
                                        title={t('calendar:delete_occurrence_title')}
                                        description={t('calendar:delete_occurrence_description')}
                                    >
                                        <Button type="button" variant="outline" size="sm">
                                            <Trash2 className="size-4" />
                                            {t('calendar:delete_occurrence')}
                                        </Button>
                                    </ConfirmDeleteSimpleDialog>
                                )}
                                <ConfirmDeleteSimpleDialog
                                    onConfirm={() => onDelete()}
                                    title={t('calendar:delete_title')}
                                    description={t('calendar:delete_description')}
                                >
                                    <Button type="button" variant="outline" size="sm" className="text-destructive">
                                        <Trash2 className="size-4" />
                                        {event.is_recurring ? t('calendar:delete_series') : t('common:delete')}
                                    </Button>
                                </ConfirmDeleteSimpleDialog>
                            </div>
                        ) : undefined
                    }
                />
            </DialogContent>
        </Dialog>
    );
}
