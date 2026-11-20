import { router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { AdminSettingsLayout, adminBreadcrumb } from '@/components/admin/admin-settings-layout';
import { MonthPicker } from '@/components/timesheet/month-picker';
import { TimesheetMyEntries, type ManualEntry } from '@/components/timesheet/timesheet-my-entries';
import { TimesheetTable, type TimesheetRow } from '@/components/timesheet/timesheet-table';
import { TimesheetUserDialog } from '@/components/timesheet/timesheet-user-dialog';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { BreadcrumbItem } from '@/types';

interface Props {
    // mine: the viewer's own hours. all: everyone's hours, in the administration
    scope: 'mine' | 'all';
    live: TimesheetRow[];
    history: TimesheetRow[];
    month: string | null;
    periods: string[];
    currentMonth: string;
    canViewPricing: boolean;
    myEntries: ManualEntry[];
}

export default function TimesheetIndex({ scope, live, history, month, periods, currentMonth, canViewPricing, myEntries }: Props) {
    const everyone = scope === 'all';
    const base = everyone ? '/dashboard/admin/timesheets' : '/dashboard/timesheet';
    const title = everyone ? t('admin:tabs.timesheets') : t('timesheet:my_hours');
    const [selected, setSelected] = useState<{ uuid: string; name: string; month: string } | null>(null);
    const [open, setOpen] = useState(false);

    // periods are newest-first; < steps to an older month, > to a newer one (never future).
    const monthIndex = month ? periods.indexOf(month) : -1;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        ...(everyone ? [adminBreadcrumb()] : []),
        { title, href: base },
    ];

    const changeMonth = (next: string) => {
        router.get(base, { month: next }, { preserveState: true, preserveScroll: true });
    };

    const openUser = (row: TimesheetRow, forMonth: string) => {
        setSelected({ uuid: row.uuid, name: row.name, month: forMonth });
        setOpen(true);
    };

    const Heading = everyone ? 'h2' : 'h1';

    const content = (
            <div className="space-y-6">
                <div>
                    <Heading className="text-lg font-semibold">{title}</Heading>
                    <p className="text-sm text-muted-foreground">{everyone ? t('timesheet:everyone_description') : t('timesheet:my_hours_description')}</p>
                </div>

                {!everyone && <TimesheetMyEntries entries={myEntries} />}

                <Card>
                    <CardHeader>
                        <CardTitle>{t('timesheet:current_month')}</CardTitle>
                        <p className="text-sm text-muted-foreground">{t('timesheet:current_month_description')}</p>
                    </CardHeader>
                    <CardContent className="px-0">
                        <TimesheetTable
                            rows={live}
                            pricing={canViewPricing}
                            emptyLabel={t('timesheet:no_members')}
                            onRowClick={(row) => openUser(row, currentMonth)}
                        />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <div>
                            <CardTitle>{t('timesheet:history')}</CardTitle>
                            <p className="text-sm text-muted-foreground">{t('timesheet:history_description')}</p>
                        </div>
                        {month && (
                            <div className="flex items-center gap-1">
                                <Button
                                    variant="outline"
                                    size="icon"
                                    className="size-8"
                                    disabled={monthIndex >= periods.length - 1}
                                    onClick={() => changeMonth(periods[monthIndex + 1])}
                                >
                                    <ChevronLeft className="size-4" />
                                </Button>
                                <MonthPicker value={month} onChange={changeMonth} />
                                <Button
                                    variant="outline"
                                    size="icon"
                                    className="size-8"
                                    disabled={monthIndex <= 0}
                                    onClick={() => changeMonth(periods[monthIndex - 1])}
                                >
                                    <ChevronRight className="size-4" />
                                </Button>
                            </div>
                        )}
                    </CardHeader>
                    <CardContent className="px-0">
                        {periods.length === 0 || !month ? (
                            <p className="px-6 py-10 text-center text-sm text-muted-foreground">{t('timesheet:no_history')}</p>
                        ) : (
                            <TimesheetTable
                                rows={history}
                                pricing={canViewPricing}
                                emptyLabel={t('timesheet:no_entries')}
                                onRowClick={(row) => openUser(row, month)}
                            />
                        )}
                    </CardContent>
                </Card>
            </div>
    );

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={title}>
            {everyone ? <AdminSettingsLayout activeTab="timesheets">{content}</AdminSettingsLayout> : content}

            <TimesheetUserDialog
                open={open}
                onOpenChange={setOpen}
                userUuid={selected?.uuid ?? null}
                userName={selected?.name ?? ''}
                month={selected?.month ?? currentMonth}
            />
        </AdminLayout>
    );
}
