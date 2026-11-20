import { router, usePage } from '@inertiajs/react';
import { format } from 'date-fns';
import { CalendarIcon, ClockIcon, Plus, XIcon } from 'lucide-react';
import { useState } from 'react';

import { UserAvatar } from '@/components/nebula/user-avatar';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { cn, hasPermission } from '@/lib/utils';
import type { User } from '@/types';
import { ButtonLoader } from '../nebula/button-loader';
import { formatMinutes, parseDuration } from './task-meta';
import type { Task, TaskProject, TimeEntry } from './types';

interface Props {
    task: Task;
    project: TaskProject;
}

export function TimeEntryPanel({ task, project }: Props) {

    const { user } = usePage().props.auth as { user: User };
    const canRemoveAny = hasPermission(user, 'admin.timesheets');

    const [duration, setDuration] = useState('');
    const [spentOn, setSpentOn] = useState<Date>(new Date());
    const [note, setNote] = useState('');
    const [saving, setSaving] = useState(false);
    const [dateOpen, setDateOpen] = useState(false);

    const base = `/dashboard/projects/${project.uuid}/tasks/${task.uuid}/time`;

    const minutes = parseDuration(duration);
    const preview = formatMinutes(minutes);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!minutes) return;

        setSaving(true);
        router.post(
            base,
            { minutes, spent_on: format(spentOn, 'yyyy-MM-dd'), note: note || null },
            {
                preserveScroll: true,
                preserveState: true,
                only: ['tasks'],
                onSuccess: () => {
                    setDuration('');
                    setNote('');
                    setSpentOn(new Date());
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    const remove = (entry: TimeEntry) => {
        router.delete(`${base}/${entry.uuid}`, {
            preserveScroll: true,
            preserveState: true,
            only: ['tasks'],
        });
    };

    const canRemove = (entry: TimeEntry) => canRemoveAny || entry.user?.id === user.id;

    return (
        <div className="flex h-full flex-col">

            {/* panel header */}
            <div className="shrink-0 flex items-center justify-between border-b px-4 py-3">
                <h3 className="text-sm font-medium">{t('tasks:registered_time')}</h3>
                <span className="flex items-center gap-1 text-sm font-medium text-muted-foreground">
                    <ClockIcon className="size-3.5" />
                    {formatMinutes(task.actual_minutes) ?? '0m'}
                </span>
            </div>

            {/* log time form */}
            <div className="shrink-0 border-b p-4">
                <form onSubmit={submit} className="space-y-2">
                    <div className="grid grid-cols-2 gap-2">
                        <div className="space-y-1">
                            <Label htmlFor="te_duration" className="text-xs">
                                {t('tasks:duration')}
                            </Label>
                            <div className="relative">
                                <Input
                                    className="peer ps-9"
                                    id="te_duration"
                                    inputMode="decimal"
                                    placeholder={t('tasks:duration_placeholder')}
                                    value={duration}
                                    onChange={(e) => setDuration(e.target.value)}
                                />
                                <div className="pointer-events-none absolute inset-y-0 start-0 flex items-center justify-center ps-3 text-muted-foreground/80 peer-disabled:opacity-50">
                                    <ClockIcon aria-hidden="true" size={16} />
                                </div>
                            </div>
                            <p className="h-3 text-[11px] leading-3 text-muted-foreground">
                                {preview ?? (duration ? t('tasks:duration_invalid') : t('tasks:duration_hint'))}
                            </p>
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="te_date" className="text-xs">
                                {t('tasks:date')}
                            </Label>
                            <Popover open={dateOpen} onOpenChange={setDateOpen}>
                                <PopoverTrigger asChild>
                                    <Button
                                        id="te_date"
                                        type="button"
                                        variant="outline"
                                        className="w-full justify-start gap-2 font-normal"
                                    >
                                        <CalendarIcon className="size-4 shrink-0 text-muted-foreground/80" />
                                        {format(spentOn, 'PP')}
                                    </Button>
                                </PopoverTrigger>
                                <PopoverContent className="w-auto p-0" align="end">
                                    <Calendar
                                        mode="single"
                                        selected={spentOn}
                                        onSelect={(date) => {
                                            if (date) setSpentOn(date);
                                            setDateOpen(false);
                                        }}
                                        defaultMonth={spentOn}
                                        disabled={{ after: new Date() }}
                                        initialFocus
                                    />
                                </PopoverContent>
                            </Popover>
                        </div>
                    </div>
                    <div className="space-y-1">
                        <Label htmlFor="te_note" className="text-xs">
                            {t('tasks:note')}
                        </Label>
                        <Input
                            id="te_note"
                            placeholder={t('tasks:note_placeholder')}
                            value={note}
                            onChange={(e) => setNote(e.target.value)}
                        />
                    </div>
                    <ButtonLoader type="submit" className="w-full" loading={saving} disabled={!minutes} icon={Plus}>
                        {t('tasks:log_time')}
                    </ButtonLoader>
                </form>
            </div>

            {/* entries list — scrollable */}
            <div className="min-h-0 flex-1 overflow-y-auto p-4">
                {task.time_entries.length === 0 ? (
                    <p className="py-4 text-center text-sm text-muted-foreground">{t('tasks:no_time_entries')}</p>
                ) : (
                    <div className="space-y-2">
                        {task.time_entries.map((entry) => (
                            <div key={entry.uuid} className="flex items-start gap-2 rounded-md border p-2 text-sm">
                                <div className="min-w-0 flex-1">
                                    <div className="flex items-center gap-2">
                                        <span className="font-medium">{formatMinutes(entry.minutes) ?? '0m'}</span>
                                        <span className="text-xs text-muted-foreground">
                                            {format(new Date(entry.spent_on), 'PP')}
                                        </span>
                                    </div>
                                    {entry.note && <p className="truncate text-xs text-muted-foreground">{entry.note}</p>}
                                    {entry.user && (
                                        <span className="mt-1 flex items-center gap-1.5 text-xs text-muted-foreground">
                                            <UserAvatar user={{ name: entry.user.name, avatar: entry.user.avatar ?? undefined }} className="size-4 text-[8px]" />
                                            {entry.user.name}
                                        </span>
                                    )}
                                </div>
                                {canRemove(entry) && (
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        className={cn('size-7 text-muted-foreground hover:text-destructive')}
                                        onClick={() => remove(entry)}
                                    >
                                        <XIcon className="size-3.5" />
                                    </Button>
                                )}
                            </div>
                        ))}
                    </div>
                )}
            </div>

        </div>
    );
}
