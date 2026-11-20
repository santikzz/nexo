import { TodoItem } from '@/components/todo/todo-item';
import type { TodoResource } from '@/hooks/use-todos';

interface Props {
    title: string;
    todos: TodoResource[];
    onToggle: (uuid: string, isDone: boolean) => void;
    onRename: (uuid: string, title: string) => void;
    onRemove: (uuid: string) => void;
    action?: React.ReactNode;
}

export function TodoSection({ title, todos, onToggle, onRename, onRemove, action }: Props) {
    return (
        <section className="space-y-2">
            <div className="flex h-8 items-center justify-between gap-3 px-1">
                <h2 className="text-sm font-medium text-muted-foreground">
                    {title} <span className="tabular-nums">({todos.length})</span>
                </h2>
                {action}
            </div>

            <div className="divide-y overflow-hidden rounded-xl border bg-card">
                {todos.map((todo) => (
                    <TodoItem
                        key={todo.uuid}
                        todo={todo}
                        onToggle={onToggle}
                        onRename={onRename}
                        onRemove={onRemove}
                    />
                ))}
            </div>
        </section>
    );
}
