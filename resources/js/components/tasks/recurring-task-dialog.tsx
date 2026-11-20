import { router } from '@inertiajs/react';
import { format } from 'date-fns';
import { CircleStop, Repeat, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';

import { ConfirmDeleteDialog } from '@/components/nebula/confirm-delete-dialog';
import { CopyButton } from '@/components/nebula/copy-button';
import { UserAvatar } from '@/components/nebula/user-avatar';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Separator } from '@/components/ui/separator';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { StatusBadge, formatMinutes, recurrenceSummary } from './task-meta';
import type { Task, TaskProject } from './types';

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    task: Task | null;
    project: TaskProject;
}

export function RecurringTaskDialog({ open, onOpenChange, task, project }: Props) {
    const [children, setChildren] = useState<Task[]>([]);
    const [loading, setLoading] = useState(false);
    const [confirmDelete, setConfirmDelete] = useState(false);

    // load spawned occurrences whenever a task's detail is opened
    useEffect(() => {
        if (!open || !task) return;
        setLoading(true);
        fetch(`/dashboard/projects/${project.uuid}/tasks/${task.uuid}/children`, {
            headers: { Accept: 'application/json' },
        })
            .then((res) => res.json())
            .then((data) => setChildren(data.children ?? []))
            .catch(() => setChildren([]))
            .finally(() => setLoading(false));
    }, [open, task, project.uuid]);

    if (!task) return null;

    const handleDisable = () => {
        router.post(
            `/dashboard/projects/${project.uuid}/tasks/${task.uuid}/disable-recurrence`,
            {},
            { preserveScroll: true, onSuccess: () => onOpenChange(false) },
        );
    };

    const handleDelete = () => {
        router.delete(`/dashboard/projects/${project.uuid}/tasks/${task.uuid}`, {
            data: { with_children: true },
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="flex h-[90vh] flex-col gap-0 p-0 sm:max-w-5xl">

                <DialogHeader className="flex flex-row items-center gap-2 border-b p-4">
                    <DialogTitle className="text-xl">{task.title}</DialogTitle>
                    <CopyButton value={`#${task.ref}`} className="font-mono text-xs">
                        #{task.ref}
                    </CopyButton>
                    <span className="ml-2 flex items-center gap-1.5 text-sm text-muted-foreground">
                        <Repeat className="size-4" />
                        {recurrenceSummary(task)}
                    </span>
                </DialogHeader>

                <div className="flex min-h-0 flex-1 flex-col gap-3 p-4">
                    <dl className="grid grid-cols-2 gap-4 text-sm sm:grid-cols-3">
                        <div className="space-y-1">
                            <dt className="text-xs text-muted-foreground">{t('tasks:recurrence_next_at')}</dt>
                            <dd>{task.recurrence_next_at ? format(new Date(task.recurrence_next_at), 'PPP') : '.'}</dd>
                        </div>
                        <div className="space-y-1">
                            <dt className="text-xs text-muted-foreground">{t('tasks:recurrence_occurrences_count')}</dt>
                            <dd>{children.length}</dd>
                        </div>
                        {task.recurrence_limit !== null && (
                            <div className="space-y-1">
                                <dt className="text-xs text-muted-foreground">{t('tasks:recurrence_ends')}</dt>
                                <dd>{t('tasks:recurrence_occurrences')}: {task.recurrence_limit}</dd>
                            </div>
                        )}
                    </dl>

                    <Separator />

                    <p className="text-sm font-medium text-muted-foreground">{t('tasks:recurrence_children_title')}</p>
                    <div className="min-h-0 flex-1 overflow-y-auto rounded-md border">
                        {loading ? (
                            <p className="p-6 text-center text-sm text-muted-foreground">.</p>
                        ) : children.length === 0 ? (
                            <p className="p-6 text-center text-sm text-muted-foreground">{t('tasks:recurrence_children_empty')}</p>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead className="w-20">{t('tasks:ref')}</TableHead>
                                        <TableHead>{t('common:status')}</TableHead>
                                        <TableHead>{t('tasks:assignee')}</TableHead>
                                        <TableHead className="text-right">{t('tasks:hours')}</TableHead>
                                        <TableHead>{t('dashboard:created')}</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {children.map((child) => (
                                        <TableRow key={child.uuid}>
                                            <TableCell className="font-mono text-xs text-muted-foreground">#{child.ref}</TableCell>
                                            <TableCell>
                                                <StatusBadge status={child.status} label={child.column_name} />
                                            </TableCell>
                                            <TableCell>
                                                {child.assignee ? (
                                                    <span className="flex items-center gap-2">
                                                        <UserAvatar user={{ name: child.assignee.name, avatar: child.assignee.avatar ?? undefined }} className="size-6 text-[10px]" />
                                                        <span className="text-sm">{child.assignee.name}</span>
                                                    </span>
                                                ) : (
                                                    <span className="text-muted-foreground">.</span>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-right text-sm whitespace-nowrap text-muted-foreground">
                                                {formatMinutes(child.actual_minutes) ?? '.'}
                                            </TableCell>
                                            <TableCell className="text-sm whitespace-nowrap text-muted-foreground">
                                                {format(new Date(child.created_at), 'PP')}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </div>
                </div>

                <Separator />

                <div className="flex justify-between gap-2 p-4">
                    <Button
                        variant="outline"
                        onClick={handleDisable}
                        className="text-muted-foreground hover:text-foreground"
                    >
                        <CircleStop className="size-4" />
                        {t('tasks:disable_recurrence')}
                    </Button>
                    <Button
                        variant="ghost"
                        onClick={() => setConfirmDelete(true)}
                        className="text-muted-foreground hover:text-destructive"
                    >
                        <Trash2 className="size-4" />
                        {t('common:delete')}
                    </Button>
                </div>

                <ConfirmDeleteDialog
                    open={confirmDelete}
                    onOpenChange={setConfirmDelete}
                    onConfirm={handleDelete}
                    title={t('tasks:delete_recurring_title')}
                    description={t('tasks:delete_recurring_description', { count: children.length })}
                />

            </DialogContent>
        </Dialog>
    );
}
