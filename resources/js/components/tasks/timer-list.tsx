import { router } from '@inertiajs/react';
import { Pause, Play, Square } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { formatStopwatch, useTaskTimer } from './task-timer-context';

interface Props {
    onRequestStop: (taskUuid: string) => void;
}

export function TimerList({ onRequestStop }: Props) {
    const { timers, isRunning, elapsedFor, pause, resume } = useTaskTimer();

    const openTask = (projectUuid: string, taskUuid: string) => {
        router.visit(`/dashboard/projects/${projectUuid}/tasks?task=${taskUuid}`);
    };

    return (
        <div className="flex flex-col">
            <div className="px-4 py-3">
                <span className="text-sm font-semibold">{t('timer:active')}</span>
            </div>
            <div className="max-h-[400px] divide-y overflow-y-auto border-t">
                {timers.map((timer) => {
                    const running = isRunning(timer.taskUuid);
                    return (
                        <div key={timer.taskUuid} className="flex items-center gap-3 px-4 py-3 transition-colors hover:bg-muted">
                            <span
                                className={cn(
                                    'size-2 shrink-0 rounded-full',
                                    running ? 'animate-pulse bg-emerald-500' : 'bg-muted-foreground',
                                )}
                            />
                            <button
                                type="button"
                                onClick={() => openTask(timer.projectUuid, timer.taskUuid)}
                                className="min-w-0 flex-1 cursor-pointer text-left"
                                title={t('timer:open_task')}
                            >
                                <span className="block truncate text-xs font-medium hover:underline text-muted-foreground">{timer.taskTitle}</span>
                                <span className="mt-0.5 block font-mono text-sm font-semibold tabular-nums">
                                    {formatStopwatch(elapsedFor(timer.taskUuid))}
                                </span>
                            </button>
                            <Button
                                variant="ghost"
                                size="icon"
                                className="size-7 shrink-0"
                                onClick={() => (running ? pause(timer.taskUuid) : resume(timer.taskUuid))}
                                title={running ? t('timer:pause') : t('timer:resume')}
                            >
                                {running ? (
                                    <Pause className="size-3.5 text-muted-foreground" fill="var(--muted-foreground)" />
                                ) : (
                                    <Play className="size-3.5 text-muted-foreground" fill="var(--muted-foreground)" />
                                )}
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                className="size-7 shrink-0 text-muted-foreground hover:text-destructive"
                                onClick={() => onRequestStop(timer.taskUuid)}
                                title={t('timer:stop_action')}
                            >
                                <Square className="size-3.5 text-rose-500" fill="var(--color-rose-500)" />
                            </Button>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
