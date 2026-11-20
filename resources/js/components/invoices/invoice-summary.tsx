import { useQuery } from '@tanstack/react-query';
import { format } from 'date-fns';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { Bar, BarChart, Cell, ResponsiveContainer, Tooltip, XAxis } from 'recharts';

import { MonthPicker } from '@/components/timesheet/month-picker';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { formatMoney } from '@/lib/money';

export interface TrendPoint {
    month: string;
    label: string;
    earned: number;
}

export interface InvoiceSummaryData {
    month: string;
    earned: number;
    pending: number;
    billed: number;
    count: number;
    unpaid: number;
    trend: TrendPoint[];
}

interface Props {
    projectUuid: string;
    currency: string;
}

const currentMonth = () => format(new Date(), 'yyyy-MM');

const shiftMonth = (month: string, delta: number) => {
    const [year, m] = month.split('-').map(Number);
    const date = new Date(year, m - 1 + delta, 1);
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
};

// per-project card: fetches its own data and owns the month picker.
export function InvoiceSummary({ projectUuid, currency }: Props) {
    const [month, setMonth] = useState(currentMonth);
    const atCurrent = month >= currentMonth();

    const { data, isLoading, isError } = useQuery({
        queryKey: ['invoice-summary', projectUuid, month],
        queryFn: async (): Promise<InvoiceSummaryData> => {
            const res = await fetch(`/dashboard/projects/${projectUuid}/invoices/summary?month=${month}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!res.ok) throw new Error('request failed');
            return res.json();
        },
    });

    return (
        <Card>
            <CardHeader className="flex flex-row items-center justify-between">
                <CardTitle>{t('invoices:summary')}</CardTitle>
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
            </CardHeader>
            <CardContent>
                {isLoading ? (
                    <Spinner className="mx-auto my-6" />
                ) : isError || !data ? (
                    <p className="py-6 text-sm text-destructive">{t('common:error')}</p>
                ) : (
                    <InvoiceSummaryBody data={data} currency={currency} />
                )}
            </CardContent>
        </Card>
    );
}

// hero numbers + earned trend. shared by the per-project card and the global per-currency view.
export function InvoiceSummaryBody({ data, currency }: { data: InvoiceSummaryData; currency: string }) {
    return (
        <div className="grid gap-8 lg:grid-cols-2">
            <div className="space-y-6">
                <div>
                    <p className="text-sm text-muted-foreground">{t('invoices:earned')}</p>
                    <p className="text-4xl font-bold tracking-tight font-title">{formatMoney(data.earned, currency)}</p>
                </div>
                <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                    <Stat label={t('invoices:pending')} value={formatMoney(data.pending, currency)} />
                    <Stat label={t('invoices:billed')} value={formatMoney(data.billed, currency)} />
                    <Stat label={t('invoices:invoice_count')} value={String(data.count)} />
                    <Stat label={t('invoices:unpaid_count')} value={String(data.unpaid)} />
                </div>
            </div>

            <div>
                <p className="mb-2 text-sm text-muted-foreground">{t('invoices:trend')}</p>
                <TrendChart data={data.trend} selected={data.month} currency={currency} />
            </div>
        </div>
    );
}

function Stat({ label, value }: { label: string; value: string }) {
    return (
        <div>
            <p className="text-sm text-muted-foreground">{label}</p>
            <p className="mt-1 text-lg font-semibold font-title">{value}</p>
        </div>
    );
}

function TrendChart({ data, selected, currency }: { data: TrendPoint[]; selected: string; currency: string }) {
    return (
        <ResponsiveContainer width="100%" height={180}>
            <BarChart data={data} margin={{ top: 8, right: 8, left: 8, bottom: 0 }}>
                <XAxis
                    dataKey="label"
                    axisLine={false}
                    tickLine={false}
                    tick={{ fill: 'var(--muted-foreground)', fontSize: 12 }}
                />
                <Tooltip cursor={{ fill: 'var(--muted)' }} content={<TrendTooltip currency={currency} />} />
                <Bar dataKey="earned" radius={[4, 4, 0, 0]}>
                    {data.map((point) => (
                        <Cell key={point.month} fill={point.month === selected ? 'var(--primary)' : 'var(--chart-1)'} />
                    ))}
                </Bar>
            </BarChart>
        </ResponsiveContainer>
    );
}

interface TooltipProps {
    active?: boolean;
    payload?: { payload: TrendPoint }[];
    currency: string;
}

function TrendTooltip({ active, payload, currency }: TooltipProps) {
    if (!active || !payload?.length) return null;
    const point = payload[0].payload;

    return (
        <div className="rounded-md border bg-popover px-3 py-2 text-sm shadow-md">
            <p className="text-muted-foreground">{point.label}</p>
            <p className="font-semibold">{formatMoney(point.earned, currency)}</p>
        </div>
    );
}
