import { Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import type { TodoResource } from '@/hooks/use-todos';
import { cn } from '@/lib/utils';

interface Props {
    todo: TodoResource;
    onToggle: (uuid: string, isDone: boolean) => void;
    onRename: (uuid: string, title: string) => void;
    onRemove: (uuid: string) => void;
}

export function TodoItem({ todo, onToggle, onRename, onRemove }: Props) {
    const [editing, setEditing] = useState(false);
    const [title, setTitle] = useState(todo.title);

    const startEditing = () => {
        setTitle(todo.title);
        setEditing(true);
    };

    const commit = () => {
        setEditing(false);
        const next = title.trim();

        if (!next) {
            setTitle(todo.title);
            return;
        }

        onRename(todo.uuid, next);
    };

    const cancel = () => {
        setTitle(todo.title);
        setEditing(false);
    };

    if (editing) {
        return (
            <div className="flex items-center gap-3 px-3 py-2 sm:px-4">
                <Checkbox checked={todo.is_done} disabled className="size-5 opacity-40" />
                <Input
                    autoFocus
                    value={title}
                    maxLength={255}
                    onChange={(event) => setTitle(event.target.value)}
                    onBlur={commit}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter') commit();
                        if (event.key === 'Escape') cancel();
                    }}
                    className="h-9"
                />
            </div>
        );
    }

    return (
        <div
            className={cn(
                'group flex items-start gap-3 px-3 py-3 transition-colors hover:bg-muted sm:px-4',
                todo.pending && 'opacity-60',
            )}
        >
            <Checkbox
                checked={todo.is_done}
                disabled={todo.pending}
                aria-label={todo.title}
                onCheckedChange={(checked) => onToggle(todo.uuid, checked === true)}
                className="mt-1 size-5"
            />

            <button
                type="button"
                onClick={startEditing}
                disabled={todo.pending}
                title={t('todo:edit_hint')}
                className={cn(
                    '-mx-1 min-w-0 flex-1 rounded-md px-1 py-1 text-left text-[15px] outline-none transition-colors focus-visible:ring-2 focus-visible:ring-ring/50',
                    todo.is_done && 'text-muted-foreground',
                )}
            >
                {/* the strike is always present and fades in, so it works on wrapped titles too */}
                <span
                    className={cn(
                        'block break-words line-through decoration-2 transition-[text-decoration-color] duration-300 ease-out',
                        todo.is_done ? 'decoration-current' : 'decoration-transparent',
                    )}
                >
                    {todo.title}
                </span>
            </button>

            <div className="-mt-1 flex shrink-0 items-center gap-0.5 opacity-0 transition-opacity max-sm:opacity-100 group-focus-within:opacity-100 group-hover:opacity-100">
                <Button
                    variant="ghost"
                    size="sm"
                    aria-label={t('common:edit')}
                    disabled={todo.pending}
                    onClick={startEditing}
                    className="size-9 text-muted-foreground hover:text-foreground"
                >
                    <Pencil className="size-4" />
                </Button>
                <Button
                    variant="ghost"
                    size="sm"
                    aria-label={t('common:delete')}
                    disabled={todo.pending}
                    onClick={() => onRemove(todo.uuid)}
                    className="size-9 text-muted-foreground hover:text-destructive"
                >
                    <Trash2 className="size-4" />
                </Button>
            </div>
        </div>
    );
}
