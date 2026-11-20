import { UserAvatar } from '@/components/nebula/user-avatar';
import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { CalendarDays, Clock } from 'lucide-react';
import { TagBadge, formatHours, formatMinutes, formatPlannedDate, stripHtml } from './task-meta';
import { TaskPriorityBadge } from './task-priority-badge';
import type { Task } from './types';

interface Props {
    task: Task;
    onClick?: () => void;
    dragging?: boolean;
    className?: string;
}

export function TaskCard({ task, onClick, dragging = false, className }: Props) {
    const estimated = formatHours(task.estimated_hours);
    const actual = formatMinutes(task.actual_minutes);
    const extraTags = task.tags.length - 3;
    const summary = stripHtml(task.description);
    const plannedDate = formatPlannedDate(task);

    return (
        <Card
            onClick={onClick}
            className={cn(
                'cursor-pointer gap-2 rounded-md p-3 shadow-[0_1px_1px_rgba(9,30,66,0.25)] transition-colors hover:bg-accent',
                dragging && 'rotate-1 opacity-80 shadow-lg',
                className,
            )}
        >
            <div className="flex items-center justify-between">
                <span className="text-xs font-medium text-muted-foreground">#{task.ref}</span>
                <TaskPriorityBadge priority={task.priority} />
            </div>

            <p className="text-sm leading-snug font-medium">{task.title}</p>

            {summary && <p className="line-clamp-3 text-xs text-muted-foreground">{summary}</p>}

            {task.tags.length > 0 && (
                <div className="flex flex-wrap gap-1">
                    {task.tags.slice(0, 3).map((tag) => (
                        <TagBadge key={tag.id} tag={tag} />
                    ))}
                    {extraTags > 0 && (
                        <Badge variant="secondary" className="text-xs">
                            +{extraTags}
                        </Badge>
                    )}
                </div>
            )}

            {plannedDate && (
                <span className="flex w-fit items-center gap-1 rounded-xs bg-muted px-1.5 py-0.5 text-xs text-muted-foreground">
                    <CalendarDays className="size-3" />
                    {plannedDate}
                </span>
            )}

            <div className="flex items-center justify-between gap-2 pt-1">
                {task.assignee ? (
                    <span className="flex min-w-0 items-center gap-1.5">
                        <UserAvatar user={{ name: task.assignee.name, avatar: task.assignee.avatar ?? undefined }} className="size-6 text-[10px]" />
                        <span className="truncate text-xs text-muted-foreground">{task.assignee.name}</span>
                    </span>
                ) : (
                    <span />
                )}

                {(estimated || actual) && (
                    <span
                        className="flex shrink-0 items-center gap-1 text-xs text-muted-foreground"
                        title={`${t('tasks:actual_hours')} / ${t('tasks:estimated_hours')}`}
                    >
                        <Clock className="size-3" />
                        {actual ?? '0h'}
                        {estimated && ` / ${estimated}`}
                    </span>
                )}

            </div>
        </Card>
    );
}
