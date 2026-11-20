import { DndContext, KeyboardSensor, PointerSensor, closestCenter, useSensor, useSensors, type DragEndEvent } from '@dnd-kit/core';
import { SortableContext, arrayMove, sortableKeyboardCoordinates, useSortable, verticalListSortingStrategy } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { router } from '@inertiajs/react';
import { GripVertical, Plus, Trash2 } from 'lucide-react';
import { useEffect, useState, type KeyboardEvent } from 'react';

import { Panel } from '@/components/nebula/panel';
import { StatusDot, columnLabel } from '@/components/tasks/task-meta';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { cn } from '@/lib/utils';

// keep in step with TaskColumnController::MAX_COLUMNS
const MAX_COLUMNS = 12;
const NAME_MAX = 40;

export interface EditableColumn {
    id: number;
    name: string | null;
    status: string;
    tasks_count: number;
}

interface Props {
    projectUuid: string;
    columns: EditableColumn[];
    statuses: string[];
}

const keep = { preserveScroll: true, preserveState: true };

function StatusSelect({
    value,
    statuses,
    onChange,
    label,
    className,
}: {
    value: string;
    statuses: string[];
    onChange: (status: string) => void;
    label: string;
    className?: string;
}) {
    return (
        <Select value={value} onValueChange={onChange}>
            <SelectTrigger className={cn('h-8 w-full sm:w-40', className)} aria-label={label}>
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                {statuses.map((status) => (
                    <SelectItem key={status} value={status}>
                        <StatusDot status={status} />
                        {t(`tasks:status_${status}`)}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

/**
 * The board columns of a project. Rename in place (an empty name brings back the
 * status label), pick what each column counts as, drag to reorder, add or delete.
 * Every change saves on its own.
 */
export function TaskColumnsPanel({ projectUuid, columns, statuses }: Props) {
    const base = `/dashboard/projects/${projectUuid}/columns`;
    const [order, setOrder] = useState(columns);
    const [deleting, setDeleting] = useState<EditableColumn | null>(null);
    const [newName, setNewName] = useState('');
    const [newStatus, setNewStatus] = useState('in_progress');

    useEffect(() => setOrder(columns), [columns]);

    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 4 } }),
        useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
    );

    const handleDragEnd = ({ active, over }: DragEndEvent) => {
        if (!over || active.id === over.id) return;
        const next = arrayMove(
            order,
            order.findIndex((column) => column.id === active.id),
            order.findIndex((column) => column.id === over.id),
        );
        setOrder(next);
        router.post(`${base}/reorder`, { column_ids: next.map((column) => column.id) }, keep);
    };

    const save = (column: EditableColumn, changes: Partial<Pick<EditableColumn, 'name' | 'status'>>) => {
        router.put(`${base}/${column.id}`, { name: column.name ?? '', status: column.status, ...changes }, keep);
    };

    const add = () => {
        const name = newName.trim();
        if (!name) return;
        router.post(base, { name, status: newStatus }, { ...keep, onSuccess: () => setNewName('') });
    };

    return (
        <Panel
            title={t('tasks:columns')}
            actions={<span className="text-xs font-medium text-muted-foreground tabular-nums">{order.length}</span>}
            flush
        >
            <p className="border-b px-4 py-3 text-sm text-muted-foreground">{t('tasks:columns_hint')}</p>

            <DndContext sensors={sensors} collisionDetection={closestCenter} onDragEnd={handleDragEnd}>
                <SortableContext items={order.map((column) => column.id)} strategy={verticalListSortingStrategy}>
                    <ul className="divide-y">
                        {order.map((column) => (
                            <ColumnRow
                                key={column.id}
                                column={column}
                                statuses={statuses}
                                canDelete={order.length > 1}
                                onSave={(changes) => save(column, changes)}
                                onDelete={() => setDeleting(column)}
                            />
                        ))}
                    </ul>
                </SortableContext>
            </DndContext>

            {order.length < MAX_COLUMNS ? (
                <form
                    className="flex flex-col gap-2 border-t bg-muted px-4 py-3 sm:flex-row sm:items-center"
                    onSubmit={(event) => {
                        event.preventDefault();
                        add();
                    }}
                >
                    <Input
                        value={newName}
                        onChange={(event) => setNewName(event.target.value)}
                        maxLength={NAME_MAX}
                        placeholder={t('tasks:column_name_placeholder')}
                        aria-label={t('tasks:column_name')}
                        className="h-8 bg-card sm:flex-1"
                    />
                    <StatusSelect value={newStatus} statuses={statuses} onChange={setNewStatus} label={t('tasks:column_kind')} />
                    <Button type="submit" size="sm" disabled={!newName.trim()}>
                        <Plus className="size-4" />
                        {t('tasks:add_column')}
                    </Button>
                </form>
            ) : (
                <p className="border-t bg-muted px-4 py-3 text-xs text-muted-foreground">{t('tasks:columns_limit', { count: MAX_COLUMNS })}</p>
            )}

            <DeleteColumnDialog column={deleting} columns={order} onClose={() => setDeleting(null)} base={base} />
        </Panel>
    );
}

function ColumnRow({
    column,
    statuses,
    canDelete,
    onSave,
    onDelete,
}: {
    column: EditableColumn;
    statuses: string[];
    canDelete: boolean;
    onSave: (changes: Partial<Pick<EditableColumn, 'name' | 'status'>>) => void;
    onDelete: () => void;
}) {
    const { attributes, listeners, setNodeRef, setActivatorNodeRef, transform, transition, isDragging } = useSortable({ id: column.id });
    const [name, setName] = useState(column.name ?? '');

    useEffect(() => setName(column.name ?? ''), [column.name]);

    const commit = () => {
        const next = name.trim();
        if (next === (column.name ?? '')) return;
        onSave({ name: next });
    };

    const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'Enter') event.currentTarget.blur();
        if (event.key === 'Escape') {
            setName(column.name ?? '');
            event.currentTarget.blur();
        }
    };

    return (
        <li
            ref={setNodeRef}
            style={{ transform: CSS.Transform.toString(transform), transition }}
            className={cn('flex flex-wrap items-center gap-2 bg-card px-2 py-2 sm:flex-nowrap sm:pr-4', isDragging && 'relative z-10 shadow-md')}
        >
            <button
                type="button"
                ref={setActivatorNodeRef}
                {...attributes}
                {...listeners}
                className="flex size-8 shrink-0 cursor-grab items-center justify-center rounded-md text-muted-foreground hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none active:cursor-grabbing"
                aria-label={t('tasks:reorder_column', { name: columnLabel(column) })}
            >
                <GripVertical className="size-4" />
            </button>
            <StatusDot status={column.status} className="shrink-0" />
            <Input
                value={name}
                onChange={(event) => setName(event.target.value)}
                onBlur={commit}
                onKeyDown={onKeyDown}
                maxLength={NAME_MAX}
                placeholder={t(`tasks:status_${column.status}`)}
                aria-label={t('tasks:column_name')}
                className="h-8 min-w-0 flex-1 basis-40"
            />
            <StatusSelect
                value={column.status}
                statuses={statuses}
                onChange={(status) => onSave({ status })}
                label={t('tasks:column_kind')}
                className="w-auto min-w-0 flex-1 sm:w-40 sm:flex-none"
            />
            <span className="w-16 shrink-0 text-right text-xs text-muted-foreground tabular-nums">
                {t('tasks:column_task_count', { count: column.tasks_count })}
            </span>
            <Button
                variant="ghost"
                size="icon"
                className="size-8 shrink-0 text-muted-foreground hover:text-destructive"
                onClick={onDelete}
                disabled={!canDelete}
                aria-label={t('tasks:delete_column', { name: columnLabel(column) })}
                title={canDelete ? undefined : t('tasks:last_column')}
            >
                <Trash2 className="size-4" />
            </Button>
        </li>
    );
}

function DeleteColumnDialog({ column, columns, onClose, base }: { column: EditableColumn | null; columns: EditableColumn[]; onClose: () => void; base: string }) {
    const others = columns.filter((other) => other.id !== column?.id);
    const [target, setTarget] = useState<string>('');
    const [busy, setBusy] = useState(false);

    // default to the first other column of the same kind, else the first other one
    useEffect(() => {
        if (!column) return;
        const sameKind = others.find((other) => other.status === column.status) ?? others[0];
        setTarget(sameKind ? String(sameKind.id) : '');
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [column?.id]);

    const hasTasks = (column?.tasks_count ?? 0) > 0;

    const confirm = () => {
        if (!column || (hasTasks && !target)) return;
        router.delete(`${base}/${column.id}`, {
            data: hasTasks ? { move_to: Number(target) } : {},
            ...keep,
            onStart: () => setBusy(true),
            onSuccess: onClose,
            onFinish: () => setBusy(false),
        });
    };

    return (
        <Dialog open={column !== null} onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{t('tasks:delete_column_title', { name: column ? columnLabel(column) : '' })}</DialogTitle>
                    <DialogDescription>
                        {hasTasks ? t('tasks:delete_column_move', { count: column?.tasks_count ?? 0 }) : t('tasks:delete_column_empty')}
                    </DialogDescription>
                </DialogHeader>
                {hasTasks && (
                    <div className="space-y-2">
                        <Label htmlFor="move-to">{t('tasks:move_tasks_to')}</Label>
                        <Select value={target} onValueChange={setTarget}>
                            <SelectTrigger id="move-to" className="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {others.map((other) => (
                                    <SelectItem key={other.id} value={String(other.id)}>
                                        <StatusDot status={other.status} />
                                        {columnLabel(other)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                )}
                <DialogFooter>
                    <Button variant="outline" onClick={onClose} disabled={busy}>
                        {t('common:cancel')}
                    </Button>
                    <Button variant="destructive" onClick={confirm} disabled={busy || (hasTasks && !target)}>
                        <Trash2 className="size-4" />
                        {t('tasks:delete_column_confirm')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
