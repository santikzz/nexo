import { useQuery } from '@tanstack/react-query';
import { format } from 'date-fns';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { AdminSettingsLayout, adminBreadcrumb } from '@/components/admin/admin-settings-layout';
import { InvoiceSummaryBody, type InvoiceSummaryData } from '@/components/invoices/invoice-summary';
import { MonthPicker } from '@/components/timesheet/month-picker';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { currencyLabel, formatMoney } from '@/lib/money';
import type { BreadcrumbItem } from '@/types';

interface ProjectRow {
    uuid: string;
    name: string;
    billed: number;
    earned: number;
    pending: number;
}

interface CurrencyGroup extends InvoiceSummaryData {
    currency: string;
    projects: ProjectRow[];
}

interface HistoryRow {
    month: string;
    label: string;
    earned: Record<string, number>;
}

interface Props {
    currentMonth: string;
    currencies: string[];
    history: HistoryRow[];
}

const shiftMonth = (month: string, delta: number) => {
    const [year, m] = month.split('-').map(Number);
    const date = new Date(year, m - 1 + delta, 1);
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
};

export default function GlobalInvoicesIndex({ currentMonth, currencies, history }: Props) {
    const [month, setMonth] = useState(currentMonth);
    const atCurrent = month >= currentMonth;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        adminBreadcrumb(),
        { title: t('dashboard:invoicing'), href: '/dashboard/admin/invoices' },
    ];

    const { data, isLoading, isError } = useQuery({
        queryKey: ['global-invoice-summary', month],
        queryFn: async (): Promise<{ month: string; groups: CurrencyGroup[] }> => {
            const res = await fetch(`/dashboard/admin/invoices/summary?month=${month}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!res.ok) throw new Error('request failed');
            return res.json();
        },
    });

    const groups = data?.groups ?? [];

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('dashboard:invoicing')}>
            <AdminSettingsLayout activeTab="invoices">
            <div className="space-y-6">
                <div className="flex items-center justify-between gap-2">
                    <div>
                        <h2 className="text-lg font-semibold">{t('dashboard:invoicing')}</h2>
                        <p className="text-sm text-muted-foreground">{t('invoices:global_description')}</p>
                    </div>
                    <div className="flex items-center gap-1">
                        <Button variant="outline" size="icon" className="size-8" onClick={() => setMonth(shiftMonth(month, -1))}>
                            <ChevronLeft className="size-4" />
                        </Button>
                        <MonthPicker value={month} onChange={setMonth} />
                        <Button
                            variant="outline"
                            size="icon"
                            className="size-8"
                            disabled={atCurrent}
                            onClick={() => setMonth(shiftMonth(month, 1))}
                        >
                            <ChevronRight className="size-4" />
                        </Button>
                    </div>
                </div>

                {isLoading ? (
                    <Spinner className="mx-auto my-10" />
                ) : isError ? (
                    <p className="py-10 text-center text-sm text-destructive">{t('common:error')}</p>
                ) : groups.length === 0 ? (
                    <p className="py-10 text-center text-sm text-muted-foreground">{t('invoices:no_data')}</p>
                ) : (
                    groups.map((group) => (
                        <Card key={group.currency}>
                            <CardHeader>
                                <CardTitle>{currencyLabel(group.currency)}</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-6">
                                <InvoiceSummaryBody data={group} currency={group.currency} />
                                <ProjectsTable rows={group.projects} currency={group.currency} />
                            </CardContent>
                        </Card>
                    ))
                )}

                {history.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('invoices:history')}</CardTitle>
                        </CardHeader>
                        <CardContent className="px-0">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>{t('invoices:month')}</TableHead>
                                        {currencies.map((currency) => (
                                            <TableHead key={currency} className="text-right">
                                                {currency}
                                            </TableHead>
                                        ))}
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {history.map((row) => (
                                        <TableRow key={row.month}>
                                            <TableCell className="font-medium">{row.label}</TableCell>
                                            {currencies.map((currency) => (
                                                <TableCell key={currency} className="text-right whitespace-nowrap">
                                                    {row.earned[currency] ? formatMoney(row.earned[currency], currency) : '-'}
                                                </TableCell>
                                            ))}
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>
                )}
            </div>
            </AdminSettingsLayout>
        </AdminLayout>
    );
}

function ProjectsTable({ rows, currency }: { rows: ProjectRow[]; currency: string }) {
    if (rows.length === 0) {
        return <p className="text-sm text-muted-foreground">{t('invoices:no_projects')}</p>;
    }

    return (
        <div className="rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{t('invoices:project')}</TableHead>
                        <TableHead className="text-right">{t('invoices:billed')}</TableHead>
                        <TableHead className="text-right">{t('invoices:earned')}</TableHead>
                        <TableHead className="text-right">{t('invoices:pending')}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {rows.map((row) => (
                        <TableRow key={row.uuid}>
                            <TableCell className="font-medium">{row.name}</TableCell>
                            <TableCell className="text-right whitespace-nowrap">{formatMoney(row.billed, currency)}</TableCell>
                            <TableCell className="text-right whitespace-nowrap">{formatMoney(row.earned, currency)}</TableCell>
                            <TableCell className="text-right whitespace-nowrap">{formatMoney(row.pending, currency)}</TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}
