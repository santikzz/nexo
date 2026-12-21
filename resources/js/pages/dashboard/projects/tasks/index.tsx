import { Deferred, Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { BellRing, CalendarDays, Columns3, KanbanSquare, List, Plus, Repeat, Trash2 } from 'lucide-react';

import { AdminLayout } from '@/components/admin/admin-layout';
import type { ProjectClient } from '@/components/notify-client-dialog';
import { BulkDeleteDialog } from '@/components/tasks/bulk-delete-dialog';
import { NotifyTasksDialog } from '@/components/tasks/notify-tasks-dialog';
import { RecurringTaskDialog } from '@/components/tasks/recurring-task-dialog';
import { RecurringTaskTable } from '@/components/tasks/recurring-task-table';
import { TaskCalendarView } from '@/components/tasks/task-calendar-view';
import { TaskDetailDialog } from '@/components/tasks/task-detail-dialog';
import { TaskFormDialog } from '@/components/tasks/task-form-dialog';
import { TaskKanban } from '@/components/tasks/task-kanban';
import { TaskTable } from '@/components/tasks/task-table';
import type { AssignableUser, Task, TaskColumn, TaskProject, TaskTag } from '@/components/tasks/types';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import type { BreadcrumbItem } from '@/types';
import { KanbanSkeleton } from '@/components/skeletons/kanban-skeleton';

interface Props {
    project: TaskProject;
    tasks: Task[];
    recurringTasks: Task[];
    columns: TaskColumn[];
    priorities: string[];
    assignableUsers: AssignableUser[];
    tags: TaskTag[];
    showArchived: boolean;
    canManage: boolean;
    canEditColumns: boolean;
    clients: ProjectClient[];
}

export default function TasksIndex({
    project,
    tasks,
    recurringTasks,
    columns,
    priorities,
    assignableUsers,
    tags,
    showArchived,
    canManage,
    canEditColumns,
    clients,
}: Props) {

    const [view, setView] = useState<'board' | 'table' | 'calendar' | 'recurring'>('board');
    const [formOpen, setFormOpen] = useState(false);
    const [formTask, setFormTask] = useState<Task | null>(null);
    const [formColumn, setFormColumn] = useState<number | undefined>(undefined);
    const [formPlannedDate, setFormPlannedDate] = useState<Date | null>(null);
    const [detailOpen, setDetailOpen] = useState(false);
    const [detailUuid, setDetailUuid] = useState<string | null>(null);
    const [recurringOpen, setRecurringOpen] = useState(false);
    const [recurringTask, setRecurringTask] = useState<Task | null>(null);
    const [selected, setSelected] = useState<Set<string>>(new Set());
    const [bulkOpen, setBulkOpen] = useState(false);
    const [notifying, setNotifying] = useState(false);

    // selection is per-view: the table and recurring tabs list different task sets
    const visibleTasks = view === 'recurring' ? recurringTasks : tasks;

    const toggleSelected = (uuid: string) => {
        setSelected((prev) => {
            const next = new Set(prev);
            next.has(uuid) ? next.delete(uuid) : next.add(uuid);
            return next;
        });
    };

    const toggleAll = (checked: boolean) => {
        setSelected(checked ? new Set(visibleTasks.map((task) => task.uuid)) : new Set());
    };

    const changeView = (next: 'board' | 'table' | 'calendar' | 'recurring') => {
        setSelected(new Set());
        setView(next);
    };

    const bulkAction = (action: 'bulk-delete' | 'bulk-archive') => {
        router.post(
            `/dashboard/projects/${project.uuid}/tasks/${action}`,
            { task_ids: Array.from(selected) },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setSelected(new Set());
                    setBulkOpen(false);
                },
            },
        );
    };

    // resolve from the live tasks prop so the dialog reflects time-log changes
    const detailTask = tasks?.find((task) => task.uuid === detailUuid) ?? null;

    // deep link: ?task={uuid|ref} opens the matching task's detail dialog on load;
    // ?new=1 (from the command palette) opens the create form straight away.
    useEffect(() => {
        const params = new URLSearchParams(window.location.search);

        if (params.get('new') === '1') {
            setFormTask(null);
            setFormColumn(undefined);
            setFormOpen(true);
            return;
        }

        const param = params.get('task');
        if (!param) return;
        const target = tasks?.find((task) => task.uuid === param || task.ref === param);
        if (target) {
            setDetailUuid(target.uuid);
            setDetailOpen(true);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:projects'), href: '/dashboard/projects' },
        { title: project.name, href: `/dashboard/projects/${project.uuid}` },
        { title: t('dashboard:tasks'), href: `/dashboard/projects/${project.uuid}/tasks` },
    ];

    const openCreate = (columnId?: number) => {
        setFormTask(null);
        setFormColumn(columnId);
        setFormPlannedDate(null);
        setFormOpen(true);
    };

    const openCreateOnDay = (day: Date) => {
        setFormTask(null);
        setFormColumn(undefined);
        setFormPlannedDate(day);
        setFormOpen(true);
    };

    const openDetail = (task: Task) => {
        setDetailUuid(task.uuid);
        setDetailOpen(true);
    };

    const openRecurring = (task: Task) => {
        setRecurringTask(task);
        setRecurringOpen(true);
    };

    const openEdit = (task: Task) => {
        setDetailOpen(false);
        setFormTask(task);
        setFormPlannedDate(null);
        setFormOpen(true);
    };

    const toggleArchived = (show: boolean) => {
        router.get(
            `/dashboard/projects/${project.uuid}/tasks`,
            { show_archived: show ? 1 : undefined },
            { preserveState: true, preserveScroll: true, replace: true, only: ['tasks', 'showArchived'] },
        );
    };

    const handleReorder = (columnId: number, taskIds: string[]) => {
        router.post(
            `/dashboard/projects/${project.uuid}/tasks/reorder`,
            { column_id: columnId, task_ids: taskIds },
            { preserveScroll: true, preserveState: true, only: ['tasks'] },
        );
    };

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={`${project.name} / ${t('dashboard:tasks')}`}>
            <div className="space-y-4">
                <div className="flex items-center justify-between gap-3">
                    <h1 className="text-xl font-semibold">
                        {t('dashboard:tasks')} <span className="text-muted-foreground font-normal">/ {project.name}</span>
                    </h1>
                    <div className="flex items-center gap-2">
                        {canManage && (
                            <Button variant="outline" size="sm" onClick={() => setNotifying(true)}>
                                <BellRing className="size-4" />
                                {t('common:notify_client')}
                            </Button>
                        )}

                        {selected.size > 0 && (
                            <Button variant="destructive" size="sm" onClick={() => setBulkOpen(true)}>
                                <Trash2 className="size-4" />
                                {t('tasks:bulk_delete', { count: selected.size })}
                            </Button>
                        )}

                        <Tabs value={view} onValueChange={(v) => changeView(v as 'board' | 'table' | 'calendar' | 'recurring')}>
                            <TabsList>
                                <TabsTrigger value="board">
                                    <KanbanSquare className="size-4" />
                                    {t('tasks:view_board')}
                                </TabsTrigger>
                                <TabsTrigger value="table">
                                    <List className="size-4" />
                                    {t('tasks:view_table')}
                                </TabsTrigger>
                                <TabsTrigger value="calendar">
                                    <CalendarDays className="size-4" />
                                    {t('tasks:view_calendar')}
                                </TabsTrigger>
                                <TabsTrigger value="recurring">
                                    <Repeat className="size-4" />
                                    {t('tasks:view_recurring')}
                                </TabsTrigger>
                            </TabsList>
                        </Tabs>

                        <div className="items-center gap-2 bg-muted inline-flex w-fit justify-center rounded-lg py-2 px-3 text-muted-foreground">
                            <Switch
                                id="show_archived"
                                checked={showArchived}
                                onCheckedChange={toggleArchived}
                                disabled={view === 'recurring'}
                            />
                            <Label htmlFor="show_archived" className="cursor-pointer text-sm text-muted-foreground">
                                {t('tasks:show_archived')}
                            </Label>
                        </div>

                        {canEditColumns && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={`/dashboard/projects/${project.uuid}/edit#columns`}>
                                    <Columns3 className="size-4" />
                                    {t('tasks:columns')}
                                </Link>
                            </Button>
                        )}

                        {canManage && (
                            <Button size="sm" onClick={() => openCreate()}>
                                <Plus className="size-4" />
                                {t('tasks:create')}
                            </Button>
                        )}

                    </div>
                </div>

                <Deferred data="tasks" fallback={<KanbanSkeleton />}>
                    {view === 'board' ? (
                        <TaskKanban
                            tasks={tasks}
                            columns={columns}
                            onCardClick={openDetail}
                            onReorder={handleReorder}
                            onCreate={canManage ? openCreate : undefined}
                        />
                    ) : view === 'table' ? (
                        <TaskTable
                            tasks={tasks}
                            project={project}
                            onRowClick={openDetail}
                            selected={selected}
                            onToggle={toggleSelected}
                            onToggleAll={toggleAll}
                        />
                    ) : view === 'calendar' ? (
                        <TaskCalendarView tasks={tasks} onTaskClick={openDetail} onDayClick={canManage ? openCreateOnDay : undefined} />
                    ) : (
                        <RecurringTaskTable
                            tasks={recurringTasks}
                            onRowClick={openRecurring}
                            selected={selected}
                            onToggle={toggleSelected}
                            onToggleAll={toggleAll}
                        />
                    )}
                </Deferred>
            </div>

            <TaskFormDialog
                open={formOpen}
                onOpenChange={setFormOpen}
                project={project}
                task={formTask}
                defaultColumnId={formColumn}
                initialPlannedDate={formPlannedDate}
                columns={columns}
                priorities={priorities}
                assignableUsers={assignableUsers}
                tags={tags}
            />

            <TaskDetailDialog
                open={detailOpen}
                onOpenChange={setDetailOpen}
                task={detailTask}
                project={project}
                onEdit={openEdit}
                canEdit={canManage}
            />

            <RecurringTaskDialog
                open={recurringOpen}
                onOpenChange={setRecurringOpen}
                task={recurringTask}
                project={project}
            />

            <BulkDeleteDialog
                open={bulkOpen}
                onOpenChange={setBulkOpen}
                count={selected.size}
                onDelete={() => bulkAction('bulk-delete')}
                onArchive={() => bulkAction('bulk-archive')}
            />

            {notifying && <NotifyTasksDialog onOpenChange={setNotifying} projectUuid={project.uuid} tasks={tasks} clients={clients} />}
        </AdminLayout>
    );
}
