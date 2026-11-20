import { UserAvatar } from '@/components/nebula/user-avatar';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatDistanceToNow } from 'date-fns';
import { StatusBadge, TagBadge, formatHours, formatMinutes, formatPlannedDate } from './task-meta';
import { TaskPriorityBadge } from './task-priority-badge';
import { TimerButton } from './timer-button';
import type { Task, TaskProject } from './types';

interface Props {
    tasks: Task[];
    project: TaskProject;
    onRowClick: (task: Task) => void;
    selected: Set<string>;
    onToggle: (uuid: string) => void;
    onToggleAll: (checked: boolean) => void;
}

export function TaskTable({ tasks, project, onRowClick, selected, onToggle, onToggleAll }: Props) {
    const allSelected = tasks.length > 0 && tasks.every((task) => selected.has(task.uuid));
    if (tasks.length === 0) {
        return (
            <Card className="flex h-40 items-center justify-center text-sm text-muted-foreground">
                {t('tasks:empty')}
            </Card>
        );
    }

    return (
        <Card className="p-0">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead className="w-10">
                            <Checkbox
                                checked={allSelected}
                                onCheckedChange={(checked) => onToggleAll(checked === true)}
                                aria-label="Select all"
                            />
                        </TableHead>
                        <TableHead className="w-20">{t('tasks:ref')}</TableHead>
                        <TableHead>{t('tasks:title')}</TableHead>
                        <TableHead>{t('common:status')}</TableHead>
                        <TableHead>{t('tasks:priority')}</TableHead>
                        <TableHead>{t('tasks:assignee')}</TableHead>
                        <TableHead>{t('tasks:planned_date')}</TableHead>
                        <TableHead>{t('tasks:tags')}</TableHead>
                        <TableHead className="text-right">{t('tasks:hours')}</TableHead>
                        <TableHead>{t('dashboard:created')}</TableHead>
                        <TableHead className="w-10" />
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {tasks.map((task) => (
                        <TableRow
                            key={task.uuid}
                            className="cursor-pointer"
                            data-state={selected.has(task.uuid) ? 'selected' : undefined}
                            onClick={() => onRowClick(task)}
                        >
                            <TableCell onClick={(e) => e.stopPropagation()}>
                                <Checkbox
                                    checked={selected.has(task.uuid)}
                                    onCheckedChange={() => onToggle(task.uuid)}
                                    aria-label={`Select ${task.ref}`}
                                />
                            </TableCell>
                            <TableCell className="font-mono text-xs text-muted-foreground">#{task.ref}</TableCell>
                            <TableCell className="font-medium">{task.title}</TableCell>
                            <TableCell>
                                <StatusBadge status={task.status} label={task.column_name} />
                            </TableCell>
                            <TableCell>
                                <TaskPriorityBadge priority={task.priority} />
                            </TableCell>
                            <TableCell>
                                {task.assignee ? (
                                    <span className="flex items-center gap-2">
                                        <UserAvatar user={{ name: task.assignee.name, avatar: task.assignee.avatar ?? undefined }} className="size-6 text-[10px]" />
                                        <span className="text-sm">{task.assignee.name}</span>
                                    </span>
                                ) : (
                                    <span className="text-muted-foreground">.</span>
                                )}
                            </TableCell>
                            <TableCell className="text-sm whitespace-nowrap text-muted-foreground">
                                {formatPlannedDate(task) ?? '.'}
                            </TableCell>
                            <TableCell>
                                <div className="flex flex-wrap gap-1">
                                    {task.tags.map((tag) => (
                                        <TagBadge key={tag.id} tag={tag} />
                                    ))}
                                </div>
                            </TableCell>
                            <TableCell className="text-right text-sm whitespace-nowrap text-muted-foreground">
                                {formatMinutes(task.actual_minutes) ?? formatHours(task.estimated_hours) ?? '.'}
                            </TableCell>
                            <TableCell className="text-sm whitespace-nowrap text-muted-foreground">
                                {formatDistanceToNow(new Date(task.created_at), { addSuffix: true })}
                            </TableCell>
                            <TableCell className="w-10 text-right" onClick={(e) => e.stopPropagation()}>
                                <TimerButton task={task} project={project} />
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </Card>
    );
}
