import { router } from '@inertiajs/react';
import { format } from 'date-fns';
import { CalendarDays, ClockIcon, Square, SquarePen, Trash2 } from 'lucide-react';
import { useState } from 'react';

import { ConfirmDeleteDialog } from '@/components/nebula/confirm-delete-dialog';
import { CopyButton } from '@/components/nebula/copy-button';
import { RichTextContent } from '@/components/nebula/rich-text';
import { UserAvatar } from '@/components/nebula/user-avatar';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Separator } from '@/components/ui/separator';
import { StopTimerDialog } from './stop-timer-dialog';
import { StatusBadge, TagBadge, formatHours, formatMinutes, formatPlannedDate } from './task-meta';
import { useTaskTimer } from './task-timer-context';
import { TaskPriorityBadge } from './task-priority-badge';
import { TimeEntryPanel } from './time-entry-panel';
import { TimerButton } from './timer-button';
import type { Task, TaskProject } from './types';

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    task: Task | null;
    project: TaskProject;
    onEdit: (task: Task) => void;
    canEdit?: boolean;
}

export function TaskDetailDialog({ open, onOpenChange, task, project, onEdit, canEdit = true }: Props) {
    const { isActive } = useTaskTimer();
    const [stopOpen, setStopOpen] = useState(false);

    if (!task) return null;

    const timerActive = isActive(task.uuid);

    const handleDelete = () => {
        router.delete(`/dashboard/projects/${project.uuid}/tasks/${task.uuid}`, {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>

            <DialogContent className="flex h-[90vh] flex-col gap-0 sm:max-w-6xl p-0">

                {/* header */}
                <DialogHeader className="shrink-0 border-b px-5 py-4 flex flex-row items-center gap-2">
                    <DialogTitle className="text-lg leading-tight">{task.title}</DialogTitle>
                    <CopyButton value={`#${task.ref}`} className="shrink-0 font-mono text-xs">
                        #{task.ref}
                    </CopyButton>
                    <div className="ml-auto mr-4 flex shrink-0 items-center gap-2">
                        <TimerButton task={task} project={project} withLabel />
                        {timerActive && (
                            <Button
                                variant="outline"
                                onClick={() => setStopOpen(true)}
                                className="text-muted-foreground hover:text-destructive"
                            >
                                <Square className="size-4 text-rose-500" fill="var(--color-rose-500)" />
                                {t('timer:stop_action')}
                            </Button>
                        )}
                    </div>
                </DialogHeader>

                {/* body — two scrollable columns */}
                <div className="grid min-h-0 flex-1 overflow-hidden md:grid-cols-[1fr_340px]">

                    {/* left: task details */}
                    <div className="flex flex-col gap-5 overflow-y-auto p-5">

                        {/* status / priority / tags */}
                        <div className="flex flex-wrap items-center gap-2">
                            <StatusBadge status={task.status} label={task.column_name} />
                            <TaskPriorityBadge priority={task.priority} />
                            {task.tags.map((tag) => (
                                <TagBadge key={tag.id} tag={tag} />
                            ))}
                        </div>

                        {/* meta card */}
                        <div className="grid grid-cols-2 gap-4 rounded-lg border bg-muted p-4 sm:grid-cols-5">
                            <div className="flex flex-col gap-1.5">
                                <span className="text-xs font-medium text-muted-foreground">{t('tasks:created_by')}</span>
                                {task.creator ? (
                                    <>
                                        <div className="flex items-center gap-1.5">
                                            <UserAvatar user={{ name: task.creator.name, avatar: task.creator.avatar ?? undefined }} className="size-6 text-[10px]" />
                                            <span className="truncate text-sm font-medium">{task.creator.name}</span>
                                        </div>
                                        <span className="text-xs text-muted-foreground">
                                            {format(new Date(task.created_at), 'PPP')}
                                        </span>
                                    </>
                                ) : (
                                    <span className="text-sm text-muted-foreground">—</span>
                                )}
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <span className="text-xs font-medium text-muted-foreground">{t('tasks:assignee')}</span>
                                {task.assignee ? (
                                    <div className="flex items-center gap-1.5">
                                        <UserAvatar user={{ name: task.assignee.name, avatar: task.assignee.avatar ?? undefined }} className="size-6 text-[10px]" />
                                        <span className="truncate text-sm font-medium">{task.assignee.name}</span>
                                    </div>
                                ) : (
                                    <span className="text-sm text-muted-foreground">{t('tasks:unassigned')}</span>
                                )}
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <span className="text-xs font-medium text-muted-foreground">{t('tasks:estimated_time')}</span>
                                <div className="flex items-center gap-1.5">
                                    <ClockIcon className="size-3.5 text-muted-foreground" />
                                    <span className="text-sm font-medium">{formatHours(task.estimated_hours) ?? '—'}</span>
                                </div>
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <span className="text-xs font-medium text-muted-foreground">{t('tasks:actual_time')}</span>
                                <div className="flex items-center gap-1.5">
                                    <ClockIcon className="size-3.5 text-muted-foreground" />
                                    <span className="text-sm font-medium">{formatMinutes(task.actual_minutes) ?? '0m'}</span>
                                </div>
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <span className="text-xs font-medium text-muted-foreground">{t('tasks:planned_date')}</span>
                                <div className="flex items-center gap-1.5">
                                    <CalendarDays className="size-3.5 text-muted-foreground" />
                                    <span className="text-sm font-medium">{formatPlannedDate(task) ?? '—'}</span>
                                </div>
                            </div>
                        </div>

                        <Separator />

                        {/* description */}
                        <div className="flex flex-col gap-2">
                            <p className="text-sm font-medium">{t('tasks:description')}</p>
                            {task.description ? (
                                <RichTextContent html={task.description} />
                            ) : (
                                <p className="text-sm italic text-muted-foreground">—</p>
                            )}
                        </div>
                    </div>

                    {/* right: time entries */}
                    <div className="flex flex-col overflow-hidden border-l">
                        <TimeEntryPanel task={task} project={project} />
                    </div>

                </div>

                <Separator />

                {/* footer */}
                {canEdit && (
                    <div className="flex shrink-0 justify-between p-4">
                        <ConfirmDeleteDialog
                            onConfirm={handleDelete}
                            title={t('tasks:delete_title')}
                            description={t('tasks:delete_description')}
                        >
                            <Button variant="ghost" className="text-muted-foreground hover:text-destructive">
                                <Trash2 className="size-4" />
                                {t('common:delete')}
                            </Button>
                        </ConfirmDeleteDialog>
                        <Button onClick={() => onEdit(task)}>
                            <SquarePen className="size-4" />
                            {t('common:edit')}
                        </Button>
                    </div>
                )}

            </DialogContent>

            <StopTimerDialog open={stopOpen} onOpenChange={setStopOpen} taskUuid={task.uuid} />
        </Dialog>
    );
}
