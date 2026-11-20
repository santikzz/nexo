import { useQuery } from '@tanstack/react-query';
import { useEffect, useState } from 'react';

import { Spinner } from '@/components/ui/spinner';
import { StatusBadge, formatHours } from '@/components/tasks/task-meta';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatMoney } from '@/lib/money';

interface TimesheetTask {
    uuid: string;
    ref: string;
    title: string;
    status: string;
    project: { uuid: string; name: string };
    estimated_hours: number | null;
    actual_hours: number;
}

interface TimesheetManualEntry {
    uuid: string;
    description: string;
    spent_on: string;
    actual_hours: number;
}

interface TimesheetDetail {
    tasks: TimesheetTask[];
    projects: { uuid: string; name: string }[];
    manual: TimesheetManualEntry[];
    pricing: { price_per_hour: number; currency: string } | null;
}

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    userUuid: string | null;
    userName: string;
    month: string;
}

const ALL = 'all';

export function TimesheetUserDialog({ open, onOpenChange, userUuid, userName, month }: Props) {
    const [project, setProject] = useState(ALL);

    useEffect(() => {
        if (open) setProject(ALL);
    }, [open, userUuid]);

    const { data, isLoading, isError } = useQuery({
        queryKey: ['timesheet', userUuid, month],
        enabled: open && !!userUuid,
        queryFn: async (): Promise<TimesheetDetail> => {
            const res = await fetch(`/dashboard/timesheet/${userUuid}?month=${month}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!res.ok) throw new Error('request failed');
            return res.json();
        },
    });

    const pricing = data?.pricing ?? null;
    const tasks = (data?.tasks ?? []).filter((task) => project === ALL || task.project.uuid === project);
    // manual entries have no project, so they only show under the "all projects" view
    const manual = project === ALL ? (data?.manual ?? []) : [];
    const manualHours = manual.reduce((sum, entry) => sum + entry.actual_hours, 0);
    const totalEstimated = tasks.reduce((sum, task) => sum + (task.estimated_hours ?? 0), 0);
    const totalActual = tasks.reduce((sum, task) => sum + task.actual_hours, 0) + manualHours;
    const totalCost = pricing ? totalActual * pricing.price_per_hour : 0;
    const colSpan = pricing ? 4 : 3;
    const isEmpty = tasks.length === 0 && manual.length === 0;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[85vh] gap-4 overflow-hidden sm:max-w-6xl">
                <DialogHeader>
                    <DialogTitle>{userName}</DialogTitle>
                    <DialogDescription>{t('timesheet:detail_description')}</DialogDescription>
                </DialogHeader>

                <div className="flex items-center justify-between gap-2">
                    <Select value={project} onValueChange={setProject}>
                        <SelectTrigger className="w-56">
                            <SelectValue placeholder={t('timesheet:all_projects')} />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>{t('timesheet:all_projects')}</SelectItem>
                            {(data?.projects ?? []).map((p) => (
                                <SelectItem key={p.uuid} value={p.uuid}>
                                    {p.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <div className="max-h-[55vh] overflow-y-auto rounded-md border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('timesheet:task')}</TableHead>
                                <TableHead>{t('timesheet:project')}</TableHead>
                                <TableHead>{t('common:status')}</TableHead>
                                <TableHead className="text-right">{t('timesheet:estimated')}</TableHead>
                                <TableHead className="text-right">{t('timesheet:worked')}</TableHead>
                                {pricing && <TableHead className="text-right">{t('timesheet:cost')}</TableHead>}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {isLoading && (
                                <TableRow>
                                    <TableCell colSpan={colSpan + 2} className="py-8 text-center">
                                        <Spinner className="mx-auto" />
                                    </TableCell>
                                </TableRow>
                            )}
                            {isError && (
                                <TableRow>
                                    <TableCell colSpan={colSpan + 2} className="py-8 text-center text-sm text-destructive">
                                        {t('common:error')}
                                    </TableCell>
                                </TableRow>
                            )}
                            {!isLoading && !isError && isEmpty && (
                                <TableRow>
                                    <TableCell colSpan={colSpan + 2} className="py-8 text-center text-sm text-muted-foreground">
                                        {t('timesheet:no_entries')}
                                    </TableCell>
                                </TableRow>
                            )}
                            {tasks.map((task) => (
                                <TableRow key={task.uuid}>
                                    <TableCell>
                                        <span className="font-mono text-xs text-muted-foreground">#{task.ref}</span>{' '}
                                        <span className="font-medium">{task.title}</span>
                                    </TableCell>
                                    <TableCell className="text-sm text-muted-foreground">{task.project.name}</TableCell>
                                    <TableCell>
                                        <StatusBadge status={task.status} />
                                    </TableCell>
                                    <TableCell className="text-right text-sm whitespace-nowrap">
                                        {formatHours(task.estimated_hours) ?? '.'}
                                    </TableCell>
                                    <TableCell className="text-right text-sm font-medium whitespace-nowrap">
                                        {formatHours(task.actual_hours) ?? '0h'}
                                    </TableCell>
                                    {pricing && (
                                        <TableCell className="text-right text-sm whitespace-nowrap">
                                            {formatMoney(task.actual_hours * pricing.price_per_hour, pricing.currency)}
                                        </TableCell>
                                    )}
                                </TableRow>
                            ))}
                            {manual.map((entry) => (
                                <TableRow key={entry.uuid}>
                                    <TableCell>
                                        <span className="font-medium">{entry.description}</span>
                                    </TableCell>
                                    <TableCell className="text-sm text-muted-foreground">
                                        <span className="rounded bg-muted px-1.5 py-0.5 text-xs">{t('timesheet:manual')}</span>
                                    </TableCell>
                                    <TableCell className="text-sm text-muted-foreground">—</TableCell>
                                    <TableCell className="text-right text-sm whitespace-nowrap">—</TableCell>
                                    <TableCell className="text-right text-sm font-medium whitespace-nowrap">
                                        {formatHours(entry.actual_hours) ?? '0h'}
                                    </TableCell>
                                    {pricing && (
                                        <TableCell className="text-right text-sm whitespace-nowrap">
                                            {formatMoney(entry.actual_hours * pricing.price_per_hour, pricing.currency)}
                                        </TableCell>
                                    )}
                                </TableRow>
                            ))}
                        </TableBody>
                        {!isEmpty && (
                            <TableFooter>
                                <TableRow>
                                    <TableCell colSpan={3}>{t('timesheet:total')}</TableCell>
                                    <TableCell className="text-right whitespace-nowrap">{formatHours(totalEstimated) ?? '0h'}</TableCell>
                                    <TableCell className="text-right whitespace-nowrap">{formatHours(totalActual) ?? '0h'}</TableCell>
                                    {pricing && (
                                        <TableCell className="text-right whitespace-nowrap">
                                            {formatMoney(totalCost, pricing.currency)}
                                        </TableCell>
                                    )}
                                </TableRow>
                            </TableFooter>
                        )}
                    </Table>
                </div>
            </DialogContent>
        </Dialog>
    );
}
