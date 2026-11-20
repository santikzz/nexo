import { router } from '@inertiajs/react';
import { format } from 'date-fns';
import { CalendarIcon, ClockIcon, Plus, XIcon } from 'lucide-react';
import { useState } from 'react';

import { ButtonLoader } from '@/components/nebula/button-loader';
import { ConfirmDeleteSimpleDialog } from '@/components/nebula/confirm-delete-simple';
import { formatMinutes, parseDuration } from '@/components/tasks/task-meta';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';

export interface ManualEntry {
    uuid: string;
    minutes: number;
    spent_on: string;
    description: string;
}

export function TimesheetMyEntries({ entries }: { entries: ManualEntry[] }) {
    const [open, setOpen] = useState(false);

    const remove = (entry: ManualEntry) => {
        router.delete(`/dashboard/timesheet/entries/${entry.uuid}`, {
            preserveScroll: true,
            preserveState: true,
            only: ['myEntries', 'live'],
        });
    };

    return (
        <Card>
            <CardHeader className="flex flex-row items-center justify-between">
                <div>
                    <CardTitle>{t('timesheet:my_entries')}</CardTitle>
                    <p className="text-sm text-muted-foreground">{t('timesheet:my_entries_description')}</p>
                </div>
                <Button size="sm" onClick={() => setOpen(true)}>
                    <Plus className="size-4" />
                    {t('timesheet:add_entry')}
                </Button>
            </CardHeader>
            <CardContent className="px-0">
                {entries.length === 0 ? (
                    <p className="px-6 py-10 text-center text-sm text-muted-foreground">{t('timesheet:no_manual_entries')}</p>
                ) : (
                    <div className="divide-y border-t">
                        {entries.map((entry) => (
                            <div key={entry.uuid} className="flex items-center gap-3 px-6 py-3 text-sm">
                                <span className="w-20 shrink-0 font-medium tabular-nums">{formatMinutes(entry.minutes) ?? '0m'}</span>
                                <span className="w-28 shrink-0 text-muted-foreground">{format(new Date(entry.spent_on), 'PP')}</span>
                                <span className="min-w-0 flex-1 truncate">{entry.description}</span>
                                <ConfirmDeleteSimpleDialog title={t('timesheet:delete_entry')} onConfirm={() => remove(entry)}>
                                    <Button variant="ghost" size="icon" className="size-7 text-muted-foreground hover:text-destructive">
                                        <XIcon className="size-3.5" />
                                    </Button>
                                </ConfirmDeleteSimpleDialog>
                            </div>
                        ))}
                    </div>
                )}
            </CardContent>

            <AddEntryDialog open={open} onOpenChange={setOpen} />
        </Card>
    );
}

function AddEntryDialog({ open, onOpenChange }: { open: boolean; onOpenChange: (open: boolean) => void }) {
    const [duration, setDuration] = useState('');
    const [spentOn, setSpentOn] = useState<Date>(new Date());
    const [description, setDescription] = useState('');
    const [saving, setSaving] = useState(false);
    const [dateOpen, setDateOpen] = useState(false);

    const minutes = parseDuration(duration);
    const preview = formatMinutes(minutes);

    const reset = () => {
        setDuration('');
        setDescription('');
        setSpentOn(new Date());
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!minutes || !description.trim()) return;

        setSaving(true);
        router.post(
            '/dashboard/timesheet/entries',
            { minutes, spent_on: format(spentOn, 'yyyy-MM-dd'), description },
            {
                preserveScroll: true,
                only: ['myEntries', 'live'],
                onSuccess: () => {
                    reset();
                    onOpenChange(false);
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{t('timesheet:add_entry')}</DialogTitle>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid grid-cols-2 gap-2">
                        <div className="space-y-1">
                            <Label htmlFor="me_duration" className="text-xs">
                                {t('tasks:duration')}
                            </Label>
                            <div className="relative">
                                <Input
                                    className="peer ps-9"
                                    id="me_duration"
                                    inputMode="decimal"
                                    placeholder={t('tasks:duration_placeholder')}
                                    value={duration}
                                    onChange={(e) => setDuration(e.target.value)}
                                    autoFocus
                                />
                                <div className="pointer-events-none absolute inset-y-0 start-0 flex items-center justify-center ps-3 text-muted-foreground/80">
                                    <ClockIcon aria-hidden="true" size={16} />
                                </div>
                            </div>
                            <p className="h-3 text-[11px] leading-3 text-muted-foreground">
                                {preview ?? (duration ? t('tasks:duration_invalid') : t('tasks:duration_hint'))}
                            </p>
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="me_date" className="text-xs">
                                {t('tasks:date')}
                            </Label>
                            <Popover open={dateOpen} onOpenChange={setDateOpen}>
                                <PopoverTrigger asChild>
                                    <Button id="me_date" type="button" variant="outline" className="w-full justify-start gap-2 font-normal">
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
                        <Label htmlFor="me_description" className="text-xs">
                            {t('timesheet:description')}
                        </Label>
                        <Input
                            id="me_description"
                            placeholder={t('timesheet:description_placeholder')}
                            value={description}
                            onChange={(e) => setDescription(e.target.value)}
                            maxLength={255}
                        />
                    </div>
                    <ButtonLoader type="submit" className="w-full" loading={saving} disabled={!minutes || !description.trim()} icon={Plus}>
                        {t('timesheet:add_entry')}
                    </ButtonLoader>
                </form>
            </DialogContent>
        </Dialog>
    );
}
