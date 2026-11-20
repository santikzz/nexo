import { ListChecks, Plus } from 'lucide-react';
import { useState } from 'react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { ConfirmDeleteSimpleDialog } from '@/components/nebula/confirm-delete-simple';
import { TodoSection } from '@/components/todo/todo-section';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTodos, type TodoResource } from '@/hooks/use-todos';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

interface Props {
    todos: TodoResource[];
}

export default function TodoIndex({ todos: initialTodos }: Props) {
    const { todos, openTodos, doneTodos, add, toggle, rename, remove, clearDone } = useTodos(initialTodos);
    const [title, setTitle] = useState('');

    const submit = () => {
        const next = title.trim();
        if (!next) return;

        setTitle('');
        add(next);
    };

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:todo'), href: '/dashboard/todo' },
    ];

    const open = openTodos.length;
    const progress = todos.length ? Math.round((doneTodos.length / todos.length) * 100) : 0;

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('dashboard:todo')}>
            <div className="mx-auto w-full max-w-2xl space-y-8 py-4">
                <header className="space-y-3">
                    <div className="space-y-1">
                        <h1 className="text-2xl font-semibold tracking-tight">{t('todo:heading')}</h1>
                        <p className="text-sm text-muted-foreground">
                            {todos.length === 0
                                ? t('todo:subtitle')
                                : open === 0
                                  ? t('todo:all_done')
                                  : `${open} ${t('todo:left')}`}
                        </p>
                    </div>

                    {todos.length > 0 && (
                        <div
                            role="progressbar"
                            aria-valuenow={progress}
                            aria-valuemin={0}
                            aria-valuemax={100}
                            aria-label={t('todo:progress')}
                            className="h-1 w-full overflow-hidden rounded-full bg-muted"
                        >
                            <div
                                className="h-full rounded-full bg-primary transition-[width] duration-500 ease-out"
                                style={{ width: `${progress}%` }}
                            />
                        </div>
                    )}
                </header>

                <div className="space-y-2">
                    <div className="flex flex-col gap-2 sm:flex-row">
                        <Input
                            value={title}
                            maxLength={255}
                            placeholder={t('todo:placeholder')}
                            aria-label={t('todo:placeholder')}
                            onChange={(event) => setTitle(event.target.value)}
                            onKeyDown={(event) => {
                                if (event.key === 'Enter') submit();
                            }}
                            className="h-11 text-base sm:text-sm"
                        />
                        <Button onClick={submit} disabled={!title.trim()} className="h-11 sm:h-11 sm:px-6">
                            <Plus className="size-4" />
                            {t('todo:add')}
                        </Button>
                    </div>
                    <p
                        className={cn(
                            'h-4 px-1 text-xs text-muted-foreground transition-opacity',
                            title.trim().length === 0 && 'opacity-0',
                        )}
                    >
                        {t('todo:enter_hint')}
                    </p>
                </div>

                {todos.length === 0 ? (
                    <div className="flex flex-col items-center gap-2 rounded-xl border border-dashed px-6 py-16 text-center">
                        <ListChecks className="size-8 text-muted-foreground/60" />
                        <p className="text-sm font-medium">{t('todo:empty')}</p>
                        <p className="max-w-xs text-sm text-muted-foreground">{t('todo:empty_hint')}</p>
                    </div>
                ) : (
                    <div className="space-y-6">
                        {openTodos.length > 0 && (
                            <TodoSection
                                title={t('todo:section_open')}
                                todos={openTodos}
                                onToggle={toggle}
                                onRename={rename}
                                onRemove={remove}
                            />
                        )}

                        {doneTodos.length > 0 && (
                            <TodoSection
                                title={t('todo:section_done')}
                                todos={doneTodos}
                                onToggle={toggle}
                                onRename={rename}
                                onRemove={remove}
                                action={
                                    <ConfirmDeleteSimpleDialog
                                        onConfirm={clearDone}
                                        title={t('todo:clear_done_title')}
                                        description={t('todo:clear_done_description')}
                                    >
                                        <Button variant="ghost" size="sm" className="h-8 text-muted-foreground hover:text-foreground">
                                            {t('todo:clear_done')}
                                        </Button>
                                    </ConfirmDeleteSimpleDialog>
                                }
                            />
                        )}
                    </div>
                )}
            </div>
        </AdminLayout>
    );
}
