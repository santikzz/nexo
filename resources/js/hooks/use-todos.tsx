import axios from 'axios';
import { useEffect, useRef, useState } from 'react';
import toast from 'react-hot-toast';

export interface TodoResource {
    uuid: string;
    title: string;
    is_done: boolean;
    created_at: string;
    // set while the server has not confirmed a freshly added todo
    pending?: boolean;
}

// a checked item stays in place long enough to see the check land, then moves
const SETTLE_MS = 550;
// how long a deleted item can still be brought back
const UNDO_MS = 5000;

/**
 * Local todo state with optimistic writes: the list updates on the spot and the
 * request follows over plain json, so no inertia visit and no top loading bar.
 * A failed request rolls the item back and says so.
 */
export function useTodos(initial: TodoResource[]) {
    const [todos, setTodos] = useState<TodoResource[]>(initial);
    const [settling, setSettling] = useState<string[]>([]);

    const latest = useRef(todos);
    const deletions = useRef(new Map<string, { timer: ReturnType<typeof setTimeout>; commit: () => void }>());

    latest.current = todos;

    // re-sync when inertia hands over a new page payload (back/forward, reload)
    useEffect(() => setTodos(initial), [initial]);

    // leaving the page sends every delete still waiting on its undo window
    useEffect(() => {
        const pending = deletions.current;

        return () => {
            pending.forEach(({ timer, commit }) => {
                clearTimeout(timer);
                commit();
            });
            pending.clear();
        };
    }, []);

    const patch = (uuid: string, changes: Partial<TodoResource>) => {
        setTodos((prev) => prev.map((todo) => (todo.uuid === uuid ? { ...todo, ...changes } : todo)));
    };

    const failed = () => toast.error(t('todo:failed'));

    const add = async (title: string) => {
        const uuid = `pending-${Date.now()}`;
        const optimistic: TodoResource = {
            uuid,
            title,
            is_done: false,
            created_at: new Date().toISOString(),
            pending: true,
        };

        setTodos((prev) => [optimistic, ...prev]);

        try {
            const { data } = await axios.post<TodoResource>('/dashboard/todo', { title });
            patch(uuid, { ...data, pending: false });
        } catch {
            setTodos((prev) => prev.filter((todo) => todo.uuid !== uuid));
            failed();
        }
    };

    const toggle = async (uuid: string, isDone: boolean) => {
        patch(uuid, { is_done: isDone });

        // hold the row in its current group so the check reads before it moves
        setSettling((prev) => [...prev, uuid]);
        setTimeout(() => setSettling((prev) => prev.filter((id) => id !== uuid)), SETTLE_MS);

        try {
            await axios.put(`/dashboard/todo/${uuid}`, { is_done: isDone });
        } catch {
            patch(uuid, { is_done: !isDone });
            failed();
        }
    };

    const rename = async (uuid: string, title: string) => {
        const previous = latest.current.find((todo) => todo.uuid === uuid)?.title;
        if (previous === undefined || previous === title) return;

        patch(uuid, { title });

        try {
            await axios.put(`/dashboard/todo/${uuid}`, { title });
        } catch {
            patch(uuid, { title: previous });
            failed();
        }
    };

    // the row leaves right away; the request waits out the undo window
    const remove = (uuid: string) => {
        const index = latest.current.findIndex((todo) => todo.uuid === uuid);
        if (index === -1) return;

        const removed = latest.current[index];
        const restore = () =>
            setTodos((prev) => {
                const next = [...prev];
                next.splice(Math.min(index, next.length), 0, removed);
                return next;
            });

        setTodos((prev) => prev.filter((todo) => todo.uuid !== uuid));

        const commit = async () => {
            deletions.current.delete(uuid);

            try {
                await axios.delete(`/dashboard/todo/${uuid}`);
            } catch {
                restore();
                failed();
            }
        };

        deletions.current.set(uuid, { timer: setTimeout(commit, UNDO_MS), commit });

        const undo = () => {
            const entry = deletions.current.get(uuid);
            if (!entry) return;

            clearTimeout(entry.timer);
            deletions.current.delete(uuid);
            restore();
        };

        toast(
            (instance) => (
                <span className="flex items-center gap-4 text-sm">
                    {t('todo:deleted')}
                    <button
                        type="button"
                        onClick={() => {
                            undo();
                            toast.dismiss(instance.id);
                        }}
                        className="rounded-sm font-medium text-primary underline-offset-4 hover:underline"
                    >
                        {t('todo:undo')}
                    </button>
                </span>
            ),
            { duration: UNDO_MS },
        );
    };

    const clearDone = async () => {
        const snapshot = latest.current;
        setTodos((prev) => prev.filter((todo) => !todo.is_done));

        try {
            await axios.delete('/dashboard/todo/completed');
        } catch {
            setTodos(snapshot);
            failed();
        }
    };

    // a settling row keeps its previous group for a moment after being toggled
    const shownAsDone = (todo: TodoResource) =>
        settling.includes(todo.uuid) ? !todo.is_done : todo.is_done;

    return {
        todos,
        openTodos: todos.filter((todo) => !shownAsDone(todo)),
        doneTodos: todos.filter(shownAsDone),
        add,
        toggle,
        rename,
        remove,
        clearDone,
    };
}
