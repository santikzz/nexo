import { Link } from '@inertiajs/react';
import { formatDistanceToNow } from 'date-fns';
import { ArrowDown, ArrowUp, ArrowUpDown, Pause, Play } from 'lucide-react';
import { useMemo, useState, type ReactNode } from 'react';

import { StatusBadge, formatHours, formatMinutes } from '@/components/tasks/task-meta';
import { TaskPriorityBadge } from '@/components/tasks/task-priority-badge';
import { useTaskTimer } from '@/components/tasks/task-timer-context';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { cn } from '@/lib/utils';

export interface RecentTask {
    uuid: string;
    ref: string;
    title: string;
    status: string;
    priority: string;
    estimated_hours: number | null;
    actual_minutes: number;
    project: { uuid: string; name: string; color: string };
    created_at: string;
}

type SortKey = 'ref' | 'title' | 'project' | 'status' | 'priority' | 'estimated_hours' | 'actual_minutes' | 'created_at';

interface SortState {
    key: SortKey;
    direction: 'asc' | 'desc';
}

const SORT_KEYS: SortKey[] = ['ref', 'title', 'project', 'status', 'priority', 'estimated_hours', 'actual_minutes', 'created_at'];
const SORT_STORAGE_KEY = 'dashboard.tasks.sort';
const DEFAULT_SORT: SortState = { key: 'created_at', direction: 'desc' };

const STATUS_ORDER: Record<string, number> = { backlog: -1, todo: 0, in_progress: 1, testing: 2, done: 3 };
const PRIORITY_ORDER: Record<string, number> = { low: 0, medium: 1, high: 2, urgent: 3 };

function loadSort(): SortState {
    try {
        const stored = JSON.parse(localStorage.getItem(SORT_STORAGE_KEY) ?? '');
        if (SORT_KEYS.includes(stored?.key) && ['asc', 'desc'].includes(stored?.direction)) {
            return stored;
        }
    } catch {
        // ignore corrupt or missing value
    }

    return DEFAULT_SORT;
}

function sortValue(task: RecentTask, key: SortKey): number | string {
    switch (key) {
        case 'ref':
            return Number(task.ref) || 0;
        case 'title':
            return task.title.toLowerCase();
        case 'project':
            return task.project.name.toLowerCase();
        case 'status':
            return STATUS_ORDER[task.status] ?? 0;
        case 'priority':
            return PRIORITY_ORDER[task.priority] ?? 0;
        case 'estimated_hours':
            return task.estimated_hours ?? -1;
        case 'actual_minutes':
            return task.actual_minutes;
        case 'created_at':
            return new Date(task.created_at).getTime();
    }
}

export function RecentTasks({ tasks }: { tasks: RecentTask[] }) {
    const [sort, setSort] = useState<SortState>(loadSort);

    const toggleSort = (key: SortKey) => {
        const next: SortState =
            sort.key === key ? { key, direction: sort.direction === 'asc' ? 'desc' : 'asc' } : { key, direction: 'asc' };

        setSort(next);
        localStorage.setItem(SORT_STORAGE_KEY, JSON.stringify(next));
    };

    const sortedTasks = useMemo(() => {
        const direction = sort.direction === 'desc' ? -1 : 1;

        return [...tasks].sort((a, b) => {
            const left = sortValue(a, sort.key);
            const right = sortValue(b, sort.key);

            if (typeof left === 'string' && typeof right === 'string') {
                return left.localeCompare(right, undefined, { sensitivity: 'base' }) * direction;
            }

            return (Number(left) - Number(right)) * direction;
        });
    }, [tasks, sort]);

    return (
        <Card className="gap-0 p-0">
            <CardHeader className="border-b p-5">
                <CardTitle>{t('home:recent_tasks')}</CardTitle>
                <CardDescription>{t('home:recent_tasks_hint')}</CardDescription>
            </CardHeader>
            <CardContent className="p-0">
                {tasks.length === 0 ? (
                    <div className="flex h-32 items-center justify-center text-sm text-muted-foreground">
                        {t('home:no_pending_tasks')}
                    </div>
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <SortableHead label={t('tasks:ref')} sortKey="ref" sort={sort} onSort={toggleSort} className="w-20" />
                                <SortableHead label={t('tasks:title')} sortKey="title" sort={sort} onSort={toggleSort} />
                                <SortableHead label={t('dashboard:projects')} sortKey="project" sort={sort} onSort={toggleSort} />
                                <SortableHead label={t('common:status')} sortKey="status" sort={sort} onSort={toggleSort} />
                                <SortableHead label={t('tasks:priority')} sortKey="priority" sort={sort} onSort={toggleSort} />
                                <SortableHead
                                    label={t('tasks:estimated_hours')}
                                    sortKey="estimated_hours"
                                    sort={sort}
                                    onSort={toggleSort}
                                    align="right"
                                />
                                <SortableHead
                                    label={t('tasks:worked_hours')}
                                    sortKey="actual_minutes"
                                    sort={sort}
                                    onSort={toggleSort}
                                    align="right"
                                />
                                <SortableHead label={t('dashboard:created')} sortKey="created_at" sort={sort} onSort={toggleSort} />
                                <TableHead className="w-10" />
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {sortedTasks.map((task) => (
                                <TableRow key={task.uuid} className="cursor-pointer">
                                    <TableCell className="font-mono text-xs text-muted-foreground">
                                        <Link href={`/dashboard/projects/${task.project.uuid}/tasks?task=${task.uuid}`}>#{task.ref}</Link>
                                    </TableCell>
                                    <TableCell className="font-medium">
                                        <Link href={`/dashboard/projects/${task.project.uuid}/tasks?task=${task.uuid}`}>{task.title}</Link>
                                    </TableCell>
                                    <TableCell>
                                        <Link
                                            href={`/dashboard/projects/${task.project.uuid}/tasks`}
                                            className="flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                                        >
                                            <span className="size-2.5 shrink-0 rounded-full" style={{ backgroundColor: task.project.color }} />
                                            {task.project.name}
                                        </Link>
                                    </TableCell>
                                    <TableCell>
                                        <StatusBadge status={task.status} />
                                    </TableCell>
                                    <TableCell>
                                        <TaskPriorityBadge priority={task.priority} />
                                    </TableCell>
                                    <TableCell className="text-right text-sm whitespace-nowrap text-muted-foreground">
                                        {formatHours(task.estimated_hours) ?? '-'}
                                    </TableCell>
                                    <TableCell className="text-right text-sm whitespace-nowrap text-muted-foreground">
                                        {formatMinutes(task.actual_minutes) ?? '-'}
                                    </TableCell>
                                    <TableCell className="text-sm whitespace-nowrap text-muted-foreground">
                                        {formatDistanceToNow(new Date(task.created_at), { addSuffix: true })}
                                    </TableCell>
                                    <TableCell className="w-10 text-right pr-2">
                                        <TaskTimerCell task={task} />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </CardContent>
        </Card>
    );
}

// start / pause time tracking straight from the home list. delegates to the
// global timer context, so it stays in sync with the header widget and the task
// detail dialog.
function TaskTimerCell({ task }: { task: RecentTask }) {
    const { isActive, isRunning, start, pause, resume } = useTaskTimer();
    const active = isActive(task.uuid);
    const running = isRunning(task.uuid);

    const onClick = () => {
        if (!active) {
            start({ projectUuid: task.project.uuid, taskUuid: task.uuid, taskTitle: task.title });
            return;
        }
        running ? pause(task.uuid) : resume(task.uuid);
    };

    const Icon = running ? Pause : Play;

    return (
        <Button
            variant="ghost"
            size="icon"
            className={cn('size-7 text-muted-foreground hover:text-foreground', active && 'text-primary')}
            onClick={onClick}
            title={running ? t('timer:pause') : active ? t('timer:resume') : t('timer:start')}
        >
            <Icon className="size-4" />
        </Button>
    );
}

function SortableHead({
    label,
    sortKey,
    sort,
    onSort,
    align,
    className,
}: {
    label: ReactNode;
    sortKey: SortKey;
    sort: SortState;
    onSort: (key: SortKey) => void;
    align?: 'right';
    className?: string;
}) {
    const active = sort.key === sortKey;

    return (
        <TableHead className={className}>
            <button
                onClick={() => onSort(sortKey)}
                className={`group flex items-center gap-1.5 font-medium hover:text-foreground ${align === 'right' ? 'ml-auto' : ''}`}
            >
                {label}
                {active ? (
                    sort.direction === 'desc' ? <ArrowDown className="size-3.5" /> : <ArrowUp className="size-3.5" />
                ) : (
                    <ArrowUpDown className="size-3.5 opacity-0 transition-opacity group-hover:opacity-50" />
                )}
            </button>
        </TableHead>
    );
}
