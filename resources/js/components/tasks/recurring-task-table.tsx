import { UserAvatar } from '@/components/nebula/user-avatar';
import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Repeat } from 'lucide-react';
import { format } from 'date-fns';
import { StatusBadge, recurrenceSummary } from './task-meta';
import { TaskPriorityBadge } from './task-priority-badge';
import type { Task } from './types';

interface Props {
    tasks: Task[];
    onRowClick: (task: Task) => void;
    selected: Set<string>;
    onToggle: (uuid: string) => void;
    onToggleAll: (checked: boolean) => void;
}

export function RecurringTaskTable({ tasks, onRowClick, selected, onToggle, onToggleAll }: Props) {
    const allSelected = tasks.length > 0 && tasks.every((task) => selected.has(task.uuid));
    if (tasks.length === 0) {
        return (
            <Card className="flex h-40 items-center justify-center text-sm text-muted-foreground">
                {t('tasks:recurring_empty')}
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
                        <TableHead>{t('tasks:recurrence_rule')}</TableHead>
                        <TableHead>{t('tasks:recurrence_next_at')}</TableHead>
                        <TableHead className="text-right">{t('tasks:recurrence_occurrences_count')}</TableHead>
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
                            <TableCell className="font-medium">
                                <span className="flex items-center gap-2">
                                    {task.title}
                                    {task.is_archived && (
                                        <Badge variant="secondary" className="text-[10px]">
                                            {t('tasks:archived')}
                                        </Badge>
                                    )}
                                </span>
                            </TableCell>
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
                                <span className="flex items-center gap-1.5">
                                    <Repeat className="size-3.5" />
                                    {recurrenceSummary(task)}
                                </span>
                            </TableCell>
                            <TableCell className="text-sm whitespace-nowrap text-muted-foreground">
                                {task.recurrence_next_at ? format(new Date(task.recurrence_next_at), 'PP') : '.'}
                            </TableCell>
                            <TableCell className="text-right">
                                <Badge variant="outline">{task.recurring_children_count ?? 0}</Badge>
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </Card>
    );
}
