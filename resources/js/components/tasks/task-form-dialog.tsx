import { router, usePage } from '@inertiajs/react';
import { format } from 'date-fns';
import { CalendarDays, ClockIcon, Hash, Plus, Repeat, Type, X } from 'lucide-react';
import { useMemo, useState } from 'react';
import { z } from 'zod';

import { DateTimePicker } from '@/components/calendar/date-time-picker';
import { RichTextEditor } from '@/components/nebula/rich-text';
import { SchemaForm, type FieldConfig } from '@/components/nebula/schema-form';
import { UserAvatar } from '@/components/nebula/user-avatar';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { hasPermission } from '@/lib/utils';
import type { User } from '@/types';
import { StatusDot, columnLabel } from './task-meta';
import { TaskPriorityBadge } from './task-priority-badge';
import { TagMultiSelect } from './tag-multi-select';
import type { AssignableUser, Task, TaskColumn, TaskProject, TaskTag } from './types';

// datetime-local wants local time without zone info
function toLocalInput(iso: string): string {
    return format(new Date(iso), "yyyy-MM-dd'T'HH:mm");
}

const UNASSIGNED = 'none';

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    project: TaskProject;
    task: Task | null;
    defaultColumnId?: number;
    // prefill the planned start (as an all-day date) when opened from a calendar day click
    initialPlannedDate?: Date | null;
    columns: TaskColumn[];
    priorities: string[];
    assignableUsers: AssignableUser[];
    tags: TaskTag[];
}

const buildSchema = () =>
    z
        .object({
            title: z.string().min(1, t('common:required')),
            description: z.string(),
            column_id: z.string().min(1, t('common:required')),
            priority: z.string(),
            assigned_to: z.string(),
            estimated_hours: z.number().min(0).optional(),
            planned_starts_at: z.string().optional(),
            planned_ends_at: z.string().optional(),
            is_all_day: z.boolean(),
            tag_ids: z.array(z.number()),
            is_archived: z.boolean(),
            is_recurring: z.boolean(),
            recurrence_mode: z.enum(['interval', 'monthly_day']),
            recurrence_interval: z.number().int().min(1).max(365).optional(),
            recurrence_unit: z.enum(['days', 'weeks', 'months']),
            recurrence_day_of_month: z.number().int().min(1).max(31).optional(),
            recurrence_ends: z.enum(['forever', 'after']),
            recurrence_limit: z.number().int().min(1).max(1000).optional(),
        })
        .superRefine((v, ctx) => {
            if (!v.is_recurring) return;
            if (v.recurrence_mode === 'interval' && !v.recurrence_interval) {
                ctx.addIssue({ code: 'custom', path: ['recurrence_interval'], message: t('common:required') });
            }
            if (v.recurrence_mode === 'monthly_day' && !v.recurrence_day_of_month) {
                ctx.addIssue({ code: 'custom', path: ['recurrence_day_of_month'], message: t('common:required') });
            }
            if (v.recurrence_ends === 'after' && !v.recurrence_limit) {
                ctx.addIssue({ code: 'custom', path: ['recurrence_limit'], message: t('common:required') });
            }
        })
        .superRefine((v, ctx) => {
            if (v.planned_starts_at && v.planned_ends_at && v.planned_ends_at < v.planned_starts_at) {
                ctx.addIssue({ code: 'custom', path: ['planned_ends_at'], message: t('tasks:planned_end_before_start') });
            }
        });

type TaskFormValues = z.infer<ReturnType<typeof buildSchema>>;

const defaultsFor = (
    task: Task | null,
    priorities: string[],
    currentUserId: string,
    columns: TaskColumn[],
    defaultColumnId?: number,
    initialPlannedDate?: Date | null,
): TaskFormValues => ({
    title: task?.title ?? '',
    description: task?.description ?? '',
    // a new task starts in the column it was created from, else the first to-do column
    column_id: String(
        task?.column_id ?? defaultColumnId ?? (columns.find((column) => column.status === 'todo') ?? columns[0])?.id ?? '',
    ),
    priority: task?.priority ?? priorities[1] ?? priorities[0] ?? 'medium',
    assigned_to: task ? (task.assignee ? String(task.assignee.id) : UNASSIGNED) : currentUserId,
    estimated_hours: task?.estimated_hours != null ? Number(task.estimated_hours) : undefined,
    planned_starts_at: task?.planned_starts_at
        ? toLocalInput(task.planned_starts_at)
        : initialPlannedDate
          ? format(initialPlannedDate, "yyyy-MM-dd'T'HH:mm")
          : '',
    planned_ends_at: task?.planned_ends_at ? toLocalInput(task.planned_ends_at) : '',
    is_all_day: task?.is_all_day ?? (initialPlannedDate ? true : false),
    tag_ids: task?.tags.map((tag) => tag.id) ?? [],
    is_archived: task?.is_archived ?? false,
    is_recurring: task?.is_recurring ?? false,
    recurrence_mode: task?.recurrence_mode ?? 'interval',
    recurrence_interval: task?.recurrence_interval ?? 1,
    recurrence_unit: task?.recurrence_unit ?? 'weeks',
    recurrence_day_of_month: task?.recurrence_day_of_month ?? 1,
    recurrence_ends: task?.is_recurring && task.recurrence_limit != null ? 'after' : 'forever',
    recurrence_limit: task?.recurrence_limit ?? 5,
});

export function TaskFormDialog({
    open,
    onOpenChange,
    project,
    task,
    defaultColumnId,
    initialPlannedDate,
    columns,
    priorities,
    assignableUsers,
    tags,
}: Props) {
    const isEdit = !!task;
    const { auth, errors } = usePage().props as unknown as { auth: { user: User }; errors: Record<string, string> };
    const authUser = auth.user;
    const canEditEstimate = hasPermission(authUser, 'admin.projects');
    const [processing, setProcessing] = useState(false);

    const schema = useMemo(() => buildSchema(), []);

    const selectClass = 'w-full';

    const fields: FieldConfig[] = [
        {
            name: 'title',
            component: 'input',
            label: t('tasks:title'),
            icon: Type,
            required: true,
            colSpan: 2,
        },
        {
            name: 'description',
            component: 'custom',
            label: t('tasks:description'),
            colSpan: 2,
            render: (field) => (
                <RichTextEditor
                    value={field.value ?? ''}
                    onChange={field.onChange}
                    placeholder={t('tasks:form_description')}
                    className="min-h-[180px]"
                />
            ),
        },
        {
            name: 'column_id',
            component: 'custom',
            label: t('common:status'),
            render: (field) => (
                <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger className={selectClass}>
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {columns.map((column) => (
                            <SelectItem key={column.id} value={String(column.id)}>
                                <StatusDot status={column.status} />
                                {columnLabel(column)}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            ),
        },
        {
            name: 'priority',
            component: 'custom',
            label: t('tasks:priority'),
            render: (field) => (
                <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger className={selectClass}>
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {priorities.map((p) => (
                            <SelectItem key={p} value={p}>
                                <TaskPriorityBadge priority={p} />
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            ),
        },
        {
            name: 'assigned_to',
            component: 'custom',
            label: t('tasks:assignee'),
            render: (field) => (
                <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger className={selectClass}>
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value={UNASSIGNED}>{t('tasks:unassigned')}</SelectItem>
                        {assignableUsers.map((u) => (
                            <SelectItem key={u.id} value={String(u.id)}>
                                <UserAvatar user={{ name: u.name, avatar: u.avatar ?? undefined }} className="size-5 text-[9px]" />
                                {u.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            ),
        },
        {
            name: 'estimated_hours',
            component: 'input',
            type: 'number',
            label: t('tasks:estimated_hours'),
            icon: ClockIcon,
            suffix: 'h',
            min: 0,
            step: 0.25,
            placeholder: '1.5',
            disabled: !canEditEstimate && isEdit,
            description: !canEditEstimate && isEdit ? t('tasks:estimated_hours_admin_only') : undefined,
        },
        {
            name: 'is_all_day',
            component: 'switch',
            label: t('tasks:all_day'),
            colSpan: 2,
        },
        {
            name: 'planned_starts_at',
            component: 'custom',
            label: t('tasks:planned_start'),
            hidden: () => false,
            render: (field, values) => (
                <div className="flex items-center gap-1">
                    <DateTimePicker value={field.value ?? ''} onChange={field.onChange} showTime={!values.is_all_day} />
                    {field.value && (
                        <Button type="button" variant="ghost" size="icon" className="size-9 shrink-0" onClick={() => field.onChange('')}>
                            <X className="size-4" />
                        </Button>
                    )}
                </div>
            ),
        },
        {
            name: 'planned_ends_at',
            component: 'custom',
            label: t('tasks:planned_end'),
            render: (field, values) => (
                <div className="flex items-center gap-1">
                    <DateTimePicker
                        value={field.value ?? ''}
                        onChange={field.onChange}
                        showTime={!values.is_all_day}
                        disabled={!values.planned_starts_at}
                    />
                    {field.value && (
                        <Button type="button" variant="ghost" size="icon" className="size-9 shrink-0" onClick={() => field.onChange('')}>
                            <X className="size-4" />
                        </Button>
                    )}
                </div>
            ),
        },
        {
            name: 'tag_ids',
            component: 'custom',
            label: t('tasks:tags'),
            render: (field) => <TagMultiSelect tags={tags} value={field.value ?? []} onChange={field.onChange} />,
        },
        {
            name: 'is_archived',
            component: 'switch',
            label: t('tasks:archived'),
            hidden: () => !isEdit,
        },
        {
            name: 'is_recurring',
            component: 'switch',
            label: t('tasks:recurring'),
            description: t('tasks:recurring_hint'),
            colSpan: 2,
        },
        {
            name: 'recurrence_mode',
            component: 'radio',
            variant: 'cards',
            orientation: 'horizontal',
            colSpan: 2,
            hidden: (v) => !v.is_recurring,
            options: [
                {
                    value: 'interval',
                    label: t('tasks:recurrence_interval_mode'),
                    sublabel: t('tasks:recurrence_interval_mode_hint'),
                    icon: <Repeat className="size-4" />,
                },
                {
                    value: 'monthly_day',
                    label: t('tasks:recurrence_monthly_mode'),
                    sublabel: t('tasks:recurrence_monthly_mode_hint'),
                    icon: <CalendarDays className="size-4" />,
                },
            ],
        },
        {
            name: 'recurrence_interval',
            component: 'input',
            type: 'number',
            label: t('tasks:recurrence_every'),
            icon: Repeat,
            min: 1,
            max: 365,
            step: 1,
            hidden: (v) => !v.is_recurring || v.recurrence_mode !== 'interval',
        },
        {
            name: 'recurrence_unit',
            component: 'select',
            label: t('tasks:recurrence_unit'),
            options: [
                { value: 'days', label: t('tasks:recurrence_days') },
                { value: 'weeks', label: t('tasks:recurrence_weeks') },
                { value: 'months', label: t('tasks:recurrence_months') },
            ],
            hidden: (v) => !v.is_recurring || v.recurrence_mode !== 'interval',
        },
        {
            name: 'recurrence_day_of_month',
            component: 'input',
            type: 'number',
            label: t('tasks:recurrence_day_of_month'),
            icon: CalendarDays,
            min: 1,
            max: 31,
            step: 1,
            colSpan: 2,
            description: t('tasks:recurrence_day_of_month_hint'),
            hidden: (v) => !v.is_recurring || v.recurrence_mode !== 'monthly_day',
        },
        {
            name: 'recurrence_ends',
            component: 'select',
            label: t('tasks:recurrence_ends'),
            options: [
                { value: 'forever', label: t('tasks:recurrence_forever') },
                { value: 'after', label: t('tasks:recurrence_after') },
            ],
            hidden: (v) => !v.is_recurring,
        },
        {
            name: 'recurrence_limit',
            component: 'input',
            type: 'number',
            label: t('tasks:recurrence_occurrences'),
            icon: Hash,
            min: 1,
            max: 1000,
            step: 1,
            hidden: (v) => !v.is_recurring || v.recurrence_ends !== 'after',
        },
    ];

    const onSubmit = (data: TaskFormValues) => {
        const payload = {
            title: data.title,
            description: data.description,
            column_id: Number(data.column_id),
            priority: data.priority,
            assigned_to: data.assigned_to === UNASSIGNED ? null : data.assigned_to,
            estimated_hours: data.estimated_hours ?? null,
            planned_starts_at: data.planned_starts_at ? new Date(data.planned_starts_at).toISOString() : null,
            planned_ends_at: data.planned_starts_at && data.planned_ends_at ? new Date(data.planned_ends_at).toISOString() : null,
            is_all_day: data.is_all_day,
            tag_ids: data.tag_ids,
            is_archived: data.is_archived,
            is_recurring: data.is_recurring,
            ...(data.is_recurring && {
                recurrence_mode: data.recurrence_mode,
                ...(data.recurrence_mode === 'interval'
                    ? { recurrence_interval: data.recurrence_interval, recurrence_unit: data.recurrence_unit }
                    : { recurrence_day_of_month: data.recurrence_day_of_month }),
                recurrence_limit: data.recurrence_ends === 'after' ? data.recurrence_limit : null,
            }),
        };

        const options = {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => onOpenChange(false),
        };

        if (isEdit) {
            router.put(`/dashboard/projects/${project.uuid}/tasks/${task!.uuid}`, payload, options);
        } else {
            router.post(`/dashboard/projects/${project.uuid}/tasks`, payload, options);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>{isEdit ? t('tasks:edit') : t('tasks:create')}</DialogTitle>
                    <DialogDescription>{t('tasks:form_description')}</DialogDescription>
                </DialogHeader>

                <SchemaForm
                    key={task?.uuid ?? 'create'}
                    schema={schema}
                    fields={fields}
                    defaultValues={defaultsFor(task, priorities, String(authUser.id), columns, defaultColumnId, initialPlannedDate)}
                    serverErrors={errors}
                    loading={processing}
                    onSubmit={onSubmit}
                    submitLabel={isEdit ? t('common:save') : t('tasks:create')}
                    submitIcon={isEdit ? undefined : Plus}
                    onCancel={() => onOpenChange(false)}
                    cancelLabel={t('common:cancel')}
                    columns={2}
                />
            </DialogContent>
        </Dialog>
    );
}
