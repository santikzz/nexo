import { useState } from 'react';

import { NotifyClientDialog, type ProjectClient } from '@/components/notify-client-dialog';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';

import type { Task } from './types';

const RECENT_LIMIT = 10;

interface Props {
    onOpenChange: (open: boolean) => void;
    projectUuid: string;
    tasks: Task[];
    clients: ProjectClient[];
}

// the latest tasks in testing or done, newest first: what the client may want to check
const recentTasks = (tasks: Task[]) =>
    tasks
        .filter((task) => !task.is_archived && (task.status === 'testing' || task.status === 'done'))
        .sort((a, b) => (b.completed_at ?? b.updated_at ?? '').localeCompare(a.completed_at ?? a.updated_at ?? ''))
        .slice(0, RECENT_LIMIT);

const buildMessage = (picked: Task[]) => {
    if (picked.length === 0) return t('tasks:notify_client_empty');

    const list = picked.map((task) => `• ${task.title}`).join('\n');
    const intro = picked.length === 1 ? t('tasks:notify_client_intro_one') : t('tasks:notify_client_intro_other');

    return `${intro}\n\n${list}\n\n${t('tasks:notify_client_outro')}`;
};

export function NotifyTasksDialog({ onOpenChange, projectUuid, tasks, clients }: Props) {
    const [recent] = useState(() => recentTasks(tasks));
    const [picked, setPicked] = useState<Set<string>>(new Set());
    const [message, setMessage] = useState(() => buildMessage([]));

    // picking a task rewrites the message; edit it once the list is final
    const toggle = (uuid: string, checked: boolean) => {
        const next = new Set(picked);
        if (checked) next.add(uuid);
        else next.delete(uuid);

        setPicked(next);
        setMessage(buildMessage(recent.filter((task) => next.has(task.uuid))));
    };

    return (
        <NotifyClientDialog
            open
            onOpenChange={onOpenChange}
            sendUrl={`/dashboard/projects/${projectUuid}/tasks/notify-clients`}
            clients={clients}
            message={message}
            onMessageChange={setMessage}
        >
            <div className="space-y-2">
                <p className="text-sm font-medium">{t('tasks:notify_client_pick')}</p>
                {recent.length === 0 ? (
                    <p className="text-sm text-muted-foreground">{t('tasks:notify_client_no_tasks')}</p>
                ) : (
                    <ul className="max-h-56 space-y-1 overflow-y-auto rounded-md border p-2">
                        {recent.map((task) => (
                            <li key={task.uuid} className="flex items-center gap-2">
                                <Checkbox
                                    id={`notify-${task.uuid}`}
                                    checked={picked.has(task.uuid)}
                                    onCheckedChange={(checked) => toggle(task.uuid, checked === true)}
                                />
                                <Label htmlFor={`notify-${task.uuid}`} className="flex min-w-0 flex-1 items-center gap-2 font-normal">
                                    <span className="text-xs text-muted-foreground tabular-nums">{task.ref}</span>
                                    <span className="truncate">{task.title}</span>
                                    <span className="ml-auto shrink-0 text-xs text-muted-foreground">{t(`tasks:status_${task.status}`)}</span>
                                </Label>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </NotifyClientDialog>
    );
}
