import { CheckIcon, Trash2 } from 'lucide-react';

import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { useTaskTimer } from './task-timer-context';

// elapsed shown as the amount that will be saved (hh:mm)
function formatSaved(totalSeconds: number): string {
    const m = Math.round(totalSeconds / 60);
    const pad = (n: number) => n.toString().padStart(2, '0');
    return `${pad(Math.floor(m / 60))}:${pad(m % 60)}`;
}

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    taskUuid: string | null;
}

export function StopTimerDialog({ open, onOpenChange, taskUuid }: Props) {
    const { timers, elapsedFor, stop, discard } = useTaskTimer();
    const timer = timers.find((t) => t.taskUuid === taskUuid);

    if (!timer) return null;

    const elapsedSeconds = elapsedFor(timer.taskUuid);

    return (
        <AlertDialog open={open} onOpenChange={onOpenChange}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>{t('timer:stop_title')}</AlertDialogTitle>
                    <AlertDialogDescription>
                        {t('timer:stop_description', { time: formatSaved(elapsedSeconds), task: timer.taskTitle })}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter className="sm:justify-between">
                    <Button
                        variant="ghost"
                        className="text-muted-foreground hover:text-destructive"
                        onClick={() => {
                            discard(timer.taskUuid);
                            onOpenChange(false);
                        }}
                    >
                        <Trash2 className="size-4" />
                        {t('timer:discard')}
                    </Button>
                    <div className="flex gap-2">
                        <AlertDialogCancel>{t('common:cancel')}</AlertDialogCancel>
                        <AlertDialogAction onClick={() => stop(timer.taskUuid)}>
                            {t('timer:stop')}
                            <CheckIcon />
                        </AlertDialogAction>
                    </div>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
