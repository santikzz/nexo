import { Pause, Play, Square } from 'lucide-react';
import { useRef, useState } from 'react';

import { Button } from '@/components/ui/button';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { cn } from '@/lib/utils';
import { StopTimerDialog } from './stop-timer-dialog';
import { TimerList } from './timer-list';
import { formatStopwatch, useTaskTimer } from './task-timer-context';

export function TimerWidget() {
    const { timers, primary, isRunning, elapsedFor, pause, resume } = useTaskTimer();
    const [open, setOpen] = useState(false);
    const [stopUuid, setStopUuid] = useState<string | null>(null);
    const closeTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

    if (!primary) return null;

    // bridge the gap between trigger and content so the dropdown stays open on hover
    const openNow = () => {
        if (closeTimer.current) clearTimeout(closeTimer.current);
        setOpen(true);
    };
    const closeSoon = () => {
        if (closeTimer.current) clearTimeout(closeTimer.current);
        closeTimer.current = setTimeout(() => setOpen(false), 120);
    };

    const running = isRunning(primary.taskUuid);
    const extra = timers.length - 1;

    const requestStop = (taskUuid: string) => {
        setOpen(false);
        setStopUuid(taskUuid);
    };

    return (
        <>
            <Popover open={open} onOpenChange={setOpen}>
                <PopoverTrigger asChild>
                    <div
                        onMouseEnter={openNow}
                        onMouseLeave={closeSoon}
                        className="flex items-center rounded-md bg-input overflow-hidden"
                    >
                        <div className="flex items-center gap-1 py-1 pl-3 pr-1.5">
                            <span
                                className={cn(
                                    'size-1.5 rounded-full',
                                    running ? 'animate-pulse bg-emerald-500' : 'bg-muted-foreground',
                                )}
                            />
                            <span className="min-w-[58px] text-center font-mono text-xs font-semibold tabular-nums">
                                {formatStopwatch(elapsedFor(primary.taskUuid))}
                            </span>
                            <Button
                                variant="ghost"
                                size="icon"
                                className="size-6"
                                onClick={(e) => {
                                    e.stopPropagation();
                                    running ? pause(primary.taskUuid) : resume(primary.taskUuid);
                                }}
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
                                className="size-6 text-muted-foreground hover:text-destructive"
                                onClick={(e) => {
                                    e.stopPropagation();
                                    requestStop(primary.taskUuid);
                                }}
                            >
                                <Square className="size-3.5 text-rose-500" fill="var(--color-rose-500)" />
                            </Button>
                        </div>
                        {extra > 0 && (
                            <span className="flex select-none items-center self-stretch bg-accent px-2.5 font-mono text-xs font-semibold tabular-nums text-muted-foreground">
                                +{extra}
                            </span>
                        )}
                    </div>
                </PopoverTrigger>
                <PopoverContent
                    align="end"
                    className="w-[320px] p-0"
                    onMouseEnter={openNow}
                    onMouseLeave={closeSoon}
                >
                    <TimerList onRequestStop={requestStop} />
                </PopoverContent>
            </Popover>

            <StopTimerDialog open={stopUuid !== null} onOpenChange={(o) => !o && setStopUuid(null)} taskUuid={stopUuid} />
        </>
    );
}
