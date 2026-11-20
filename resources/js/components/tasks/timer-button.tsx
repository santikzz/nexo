import { Pause, Play } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { useTaskTimer } from './task-timer-context';
import type { Task, TaskProject } from './types';

interface Props {
    task: Task;
    project: TaskProject;
    withLabel?: boolean;
    className?: string;
}

export function TimerButton({ task, project, withLabel = false, className }: Props) {
    const { isActive, isRunning, start, pause, resume } = useTaskTimer();
    const active = isActive(task.uuid);
    const running = isRunning(task.uuid);

    const onClick = (e: React.MouseEvent) => {
        e.stopPropagation();
        if (!active) {
            start({ projectUuid: project.uuid, taskUuid: task.uuid, taskTitle: task.title });
            return;
        }
        if (running) {
            pause(task.uuid);
            return;
        }
        resume(task.uuid);
    };

    const Icon = running ? Pause : Play;
    const label = running ? t('timer:pause') : active ? t('timer:resume') : t('timer:start');

    if (withLabel) {
        return (
            <Button variant="outline" onClick={onClick} className={className}>
                <Icon className={cn('size-4', running && 'text-primary')} />
                {label}
            </Button>
        );
    }

    return (
        <Button
            variant="outline"
            size="icon"
            className={cn('size-8 text-muted-foreground hover:text-foreground', active && 'text-primary', className)}
            onClick={onClick}
            title={label}
        >
            <Icon className="size-4" />
        </Button>
    );
}
