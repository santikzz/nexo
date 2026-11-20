import { DndContext, DragOverlay, KeyboardSensor, PointerSensor, closestCorners, getFirstCollision, pointerWithin, rectIntersection, useDroppable, useSensor, useSensors, type CollisionDetection, type DragEndEvent, type DragOverEvent, type DragStartEvent, } from '@dnd-kit/core';
import { SortableContext, arrayMove, sortableKeyboardCoordinates, useSortable, verticalListSortingStrategy, } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { router, usePage } from '@inertiajs/react';
import { Maximize2, Minimize2, Plus } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { cn } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import type { SharedData } from '@/types';
import { TaskCard } from './task-card';
import { StatusDot, columnLabel } from './task-meta';
import type { Task, TaskColumn } from './types';

interface Props {
    tasks: Task[];
    columns: TaskColumn[];
    onCardClick: (task: Task) => void;
    onReorder: (columnId: number, taskIds: string[]) => void;
    onCreate?: (columnId: number) => void;
}

// keyed by column key; a key never looks like a task uuid
type Board = Record<string, Task[]>;

const keyOf = (column: TaskColumn) => `column-${column.id}`;

// a task without a known column (should not happen) shows in the first one
function groupByColumn(tasks: Task[], columns: TaskColumn[]): Board {
    const board: Board = {};
    columns.forEach((column) => (board[keyOf(column)] = []));
    const fallback = columns[0] ? keyOf(columns[0]) : null;
    tasks.forEach((task) => {
        const key = `column-${task.column_id}`;
        const target = key in board ? key : fallback;
        if (target) board[target].push(task);
    });
    return board;
}

export function TaskKanban({ tasks, columns, onCardClick, onReorder, onCreate }: Props) {

    const { props } = usePage<SharedData>();

    const keys = useMemo(() => columns.map(keyOf), [columns]);
    const columnByKey = useMemo(() => new Map(columns.map((column) => [keyOf(column), column])), [columns]);

    const [board, setBoard] = useState<Board>(() => groupByColumn(tasks, columns));
    const [activeTask, setActiveTask] = useState<Task | null>(null);
    const [collapsed, setCollapsed] = useState<string[]>(() => props.auth.user?.preferences?.kanban_collapsed ?? []);

    useEffect(() => {
        setBoard(groupByColumn(tasks, columns));
    }, [tasks, columns]);

    // collapsed columns persist per-user (cross-device) via the preferences endpoint
    const toggleCollapse = (key: string) => {
        setCollapsed((prev) => {
            const next = prev.includes(key) ? prev.filter((k) => k !== key) : [...prev, key];
            router.patch('/dashboard/preferences', { key: 'kanban_collapsed', value: next }, { preserveScroll: true, preserveState: true });
            return next;
        });
    };

    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 5 } }),
        useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
    );

    // pointer-first detection so empty columns register as drop targets
    const collisionDetection: CollisionDetection = (args) => {
        const pointer = pointerWithin(args);
        const collisions = pointer.length > 0 ? pointer : rectIntersection(args);
        const overId = getFirstCollision(collisions, 'id');
        if (overId != null) return [{ id: overId }];
        return closestCorners(args);
    };

    const columnOf = (uuid: string): string | undefined =>
        keys.find((key) => board[key]?.some((t) => t.uuid === uuid));

    const handleDragStart = ({ active }: DragStartEvent) => {
        const key = columnOf(String(active.id));
        setActiveTask(board[key ?? '']?.find((t) => t.uuid === active.id) ?? null);
    };

    const moveToColumn = ({ active, over }: DragOverEvent) => {
        if (!over) return;
        const from = columnOf(String(active.id));
        const to = columnOf(String(over.id)) ?? (keys.includes(String(over.id)) ? String(over.id) : undefined);
        if (!from || !to || from === to) return;

        setBoard((prev) => {
            const moving = prev[from].find((t) => t.uuid === active.id);
            if (!moving) return prev;
            const overIndex = prev[to].findIndex((t) => t.uuid === over.id);
            const insertAt = overIndex >= 0 ? overIndex : prev[to].length;
            const target = columnByKey.get(to);
            return {
                ...prev,
                [from]: prev[from].filter((t) => t.uuid !== active.id),
                [to]: [
                    ...prev[to].slice(0, insertAt),
                    { ...moving, column_id: target?.id ?? null, status: target?.status ?? moving.status },
                    ...prev[to].slice(insertAt),
                ],
            };
        });
    };

    const handleDragOver = moveToColumn;

    const handleDragEnd = (event: DragEndEvent) => {
        setActiveTask(null);
        const { active, over } = event;
        if (!over) return;

        // ensure cross-column move applied even if dragOver never fired (fast drop on empty column)
        moveToColumn(event);

        const to = columnOf(String(active.id)) ?? (keys.includes(String(over.id)) ? String(over.id) : undefined);
        const target = to ? columnByKey.get(to) : undefined;
        if (!to || !target) return;

        if (active.id !== over.id) {
            const oldIndex = board[to].findIndex((t) => t.uuid === active.id);
            const newIndex = board[to].findIndex((t) => t.uuid === over.id);
            if (oldIndex >= 0 && newIndex >= 0 && oldIndex !== newIndex) {
                setBoard((prev) => ({ ...prev, [to]: arrayMove(prev[to], oldIndex, newIndex) }));
                onReorder(
                    target.id,
                    arrayMove(board[to], oldIndex, newIndex).map((t) => t.uuid),
                );
                return;
            }
        }
        // dropped into a (possibly) new column without internal reorder
        setBoard((prev) => {
            onReorder(target.id, prev[to].map((t) => t.uuid));
            return prev;
        });
    };

    return (
        <DndContext
            sensors={sensors}
            collisionDetection={collisionDetection}
            onDragStart={handleDragStart}
            onDragOver={handleDragOver}
            onDragEnd={handleDragEnd}
        >
            <div className="flex gap-4 overflow-x-auto pb-2">
                {columns.map((column) => (
                    <KanbanColumn
                        key={column.id}
                        column={column}
                        tasks={board[keyOf(column)] ?? []}
                        collapsed={collapsed.includes(keyOf(column))}
                        onToggleCollapse={toggleCollapse}
                        onCardClick={onCardClick}
                        onCreate={onCreate}
                    />
                ))}
            </div>
            <DragOverlay>{activeTask && <TaskCard task={activeTask} dragging />}</DragOverlay>
        </DndContext>
    );
}

function KanbanColumn({
    column,
    tasks,
    collapsed,
    onToggleCollapse,
    onCardClick,
    onCreate,
}: {
    column: TaskColumn;
    tasks: Task[];
    collapsed: boolean;
    onToggleCollapse: (key: string) => void;
    onCardClick: (task: Task) => void;
    onCreate?: (columnId: number) => void;
}) {
    const key = keyOf(column);
    const label = columnLabel(column);
    const { setNodeRef, isOver } = useDroppable({ id: key });
    const ids = useMemo(() => tasks.map((t) => t.uuid), [tasks]);

    if (collapsed) {
        return (
            <button
                type="button"
                onClick={() => onToggleCollapse(key)}
                title={t('tasks:expand_column')}
                className="flex w-11 shrink-0 cursor-pointer flex-col items-center gap-2.5 rounded-lg bg-muted py-2.5 transition-colors hover:bg-muted"
            >
                <Maximize2 className="size-3.5 text-muted-foreground" />
                <StatusDot status={column.status} />
                <span className="rounded-full bg-muted px-2 text-xs text-muted-foreground">{tasks.length}</span>
                <span className="text-sm font-medium text-muted-foreground [writing-mode:vertical-rl]">{label}</span>
            </button>
        );
    }

    return (
        <div className="flex min-w-64 flex-1 flex-col rounded-lg bg-muted">
            <div className="flex items-center gap-2 px-3 py-2.5">
                <StatusDot status={column.status} />
                <span className="truncate text-sm font-medium">{label}</span>
                <span className="rounded-full bg-muted px-2 text-xs text-muted-foreground">{tasks.length}</span>
                <Button
                    variant="ghost"
                    size="icon"
                    className="ml-auto size-6 text-muted-foreground"
                    title={t('tasks:collapse_column')}
                    onClick={() => onToggleCollapse(key)}
                >
                    <Minimize2 className="size-3.5" />
                </Button>
            </div>
            <SortableContext items={ids} strategy={verticalListSortingStrategy}>
                <div
                    ref={setNodeRef}
                    className={cn(
                        'flex min-h-24 flex-1 flex-col gap-2 px-2 pb-2 transition-colors',
                        isOver && 'bg-accent',
                    )}
                >
                    {onCreate && (
                        <Button
                            variant="ghost"
                            size="sm"
                            className="w-full justify-start text-muted-foreground"
                            onClick={() => onCreate(column.id)}
                        >
                            <Plus className="size-4" />
                            {t('tasks:create')}
                        </Button>
                    )}
                    {tasks.map((task) => (
                        <SortableTaskCard key={task.uuid} task={task} onClick={() => onCardClick(task)} />
                    ))}
                </div>
            </SortableContext>
        </div>
    );
}

function SortableTaskCard({ task, onClick }: { task: Task; onClick: () => void }) {
    const { attributes, listeners, setNodeRef, transform, transition, isDragging } = useSortable({ id: task.uuid });

    return (
        <div
            ref={setNodeRef}
            style={{ transform: CSS.Transform.toString(transform), transition }}
            className={cn(isDragging && 'opacity-40')}
            {...attributes}
            {...listeners}
        >
            <TaskCard task={task} onClick={onClick} />
        </div>
    );
}
