import { useQuery } from '@tanstack/react-query';
import { Download, FileText } from 'lucide-react';
import { useState } from 'react';

import i18n from '@/i18n';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { formatMoney } from '@/lib/money';
import { InvoiceStatusBadge } from './invoice-status-badge';
import type { InvoiceProject } from './types';

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    project: InvoiceProject;
    statuses: string[];
}

interface PreviewRow {
    ref: string;
    title: string;
    issued_at: string;
    amount: number;
    paid_amount: number;
    pending: number;
    status: string;
    status_label: string;
}

interface PreviewData {
    currency: string;
    count: number;
    totals: { billed: number; paid: number; pending: number };
    invoices: PreviewRow[];
}

export function InvoiceExportDialog({ open, onOpenChange, project, statuses }: Props) {
    const [selected, setSelected] = useState<string[]>(statuses);
    const [from, setFrom] = useState('');
    const [to, setTo] = useState('');
    const [summary, setSummary] = useState(true);

    const allChecked = selected.length === statuses.length;

    const toggleStatus = (status: string, checked: boolean) => {
        setSelected((prev) => (checked ? [...prev, status] : prev.filter((s) => s !== status)));
    };

    const buildParams = () => {
        const params = new URLSearchParams();
        selected.forEach((status) => params.append('statuses[]', status));
        if (from) params.set('from', from);
        if (to) params.set('to', to);
        return params;
    };

    const { data, isFetching } = useQuery({
        queryKey: ['invoice-export-preview', project.uuid, selected, from, to],
        queryFn: async (): Promise<PreviewData> => {
            const res = await fetch(`/dashboard/projects/${project.uuid}/invoices/export-preview?${buildParams().toString()}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!res.ok) throw new Error('request failed');
            return res.json();
        },
        enabled: open,
        placeholderData: (prev) => prev,
    });

    const handleExport = () => {
        const params = buildParams();
        if (summary) params.set('summary', '1');
        params.set('locale', i18n.language);

        window.location.href = `/dashboard/projects/${project.uuid}/invoices/export?${params.toString()}`;
        onOpenChange(false);
    };

    const count = data?.count ?? 0;
    const currency = data?.currency ?? project.currency;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-3xl">
                <div className="grid md:grid-cols-2">
                    {/* options */}
                    <div className="space-y-6 p-6">
                        <DialogHeader className="space-y-1 text-left">
                            <DialogTitle>{t('invoices:export')}</DialogTitle>
                            <DialogDescription>{t('invoices:export_description')}</DialogDescription>
                        </DialogHeader>

                        <div className="space-y-3">
                            <div className="flex items-center justify-between">
                                <Label>{t('invoices:export_statuses')}</Label>
                                <button
                                    type="button"
                                    className="text-xs text-muted-foreground hover:text-foreground"
                                    onClick={() => setSelected(allChecked ? [] : statuses)}
                                >
                                    {t('invoices:export_select_all')}
                                </button>
                            </div>
                            <div className="grid grid-cols-2 gap-2">
                                {statuses.map((status) => (
                                    <label
                                        key={status}
                                        className="flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2 text-sm hover:bg-accent"
                                    >
                                        <Checkbox
                                            checked={selected.includes(status)}
                                            onCheckedChange={(checked) => toggleStatus(status, checked === true)}
                                        />
                                        {t(`invoices:status_${status}`)}
                                    </label>
                                ))}
                            </div>
                        </div>

                        <div className="space-y-2">
                            <Label>{t('invoices:date')}</Label>
                            <div className="grid grid-cols-2 gap-3">
                                <Input type="date" value={from} onChange={(e) => setFrom(e.target.value)} aria-label={t('invoices:date_from')} />
                                <Input type="date" value={to} min={from || undefined} onChange={(e) => setTo(e.target.value)} aria-label={t('invoices:date_to')} />
                            </div>
                            <p className="text-xs text-muted-foreground">{t('invoices:export_dates_hint')}</p>
                        </div>

                        <div className="flex items-center justify-between rounded-md border px-3 py-2">
                            <Label htmlFor="export-summary" className="cursor-pointer font-normal">
                                {t('invoices:export_summary')}
                            </Label>
                            <Switch id="export-summary" checked={summary} onCheckedChange={setSummary} />
                        </div>
                    </div>

                    {/* live preview */}
                    <div className="flex flex-col border-t bg-muted md:border-l md:border-t-0">
                        <div className="flex items-center justify-between px-6 py-4">
                            <span className="text-sm font-medium">{t('invoices:export_preview')}</span>
                            {isFetching && <Spinner className="size-4" />}
                        </div>

                        {summary && (
                            <div className="grid grid-cols-3 gap-2 px-6 pb-4 text-center">
                                <PreviewTotal label={t('invoices:billed')} value={data?.totals.billed ?? 0} currency={currency} />
                                <PreviewTotal label={t('invoices:paid_amount')} value={data?.totals.paid ?? 0} currency={currency} />
                                <PreviewTotal label={t('invoices:pending')} value={data?.totals.pending ?? 0} currency={currency} />
                            </div>
                        )}

                        <div className="max-h-64 flex-1 overflow-y-auto border-t px-3 py-2">
                            {count === 0 ? (
                                <div className="flex h-full flex-col items-center justify-center gap-2 py-10 text-center text-sm text-muted-foreground">
                                    <FileText className="size-6 opacity-50" />
                                    {t('invoices:export_no_match')}
                                </div>
                            ) : (
                                <ul className="space-y-1">
                                    {data?.invoices.map((invoice) => (
                                        <li key={invoice.ref} className="flex items-center gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-background">
                                            <span className="w-12 shrink-0 text-xs text-muted-foreground">#{invoice.ref}</span>
                                            <span className="flex-1 truncate">{invoice.title}</span>
                                            <span className="shrink-0 whitespace-nowrap text-xs tabular-nums">{formatMoney(invoice.amount, currency)}</span>
                                            <InvoiceStatusBadge status={invoice.status} />
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    </div>
                </div>

                <DialogFooter className="items-center gap-2 border-t px-6 py-4 sm:justify-between">
                    <span className="text-sm text-muted-foreground">{t('invoices:export_count', { count })}</span>
                    <div className="flex gap-2">
                        <Button variant="outline" onClick={() => onOpenChange(false)}>
                            {t('common:cancel')}
                        </Button>
                        <Button onClick={handleExport} disabled={count === 0}>
                            <Download className="size-4" />
                            {t('invoices:export_generate')}
                        </Button>
                    </div>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function PreviewTotal({ label, value, currency }: { label: string; value: number; currency: string }) {
    return (
        <div className="rounded-md border bg-background px-2 py-2">
            <div className="text-[10px] uppercase tracking-wide text-muted-foreground">{label}</div>
            <div className="mt-0.5 truncate text-sm font-semibold tabular-nums">{formatMoney(value, currency)}</div>
        </div>
    );
}
