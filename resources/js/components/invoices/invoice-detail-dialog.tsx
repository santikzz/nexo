import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { format, parseISO } from 'date-fns';
import { SquarePen, Plus, Trash2 } from 'lucide-react';

import { ConfirmDeleteSimpleDialog } from '@/components/nebula/confirm-delete-simple';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { formatMoney } from '@/lib/money';
import { InvoiceStatusBadge } from './invoice-status-badge';
import type { Invoice, InvoiceProject, ProjectTask } from './types';

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    invoice: Invoice | null;
    project: InvoiceProject;
    projectTasks: ProjectTask[];
    onEdit: (invoice: Invoice) => void;
}

const today = () => new Date().toISOString().slice(0, 10);

export function InvoiceDetailDialog({ open, onOpenChange, invoice, project, projectTasks, onEdit }: Props) {
    const [amount, setAmount] = useState('');
    const [paidAt, setPaidAt] = useState(today());
    const [note, setNote] = useState('');
    const [adding, setAdding] = useState(false);

    useEffect(() => {
        if (open) {
            setAmount('');
            setPaidAt(today());
            setNote('');
        }
    }, [open, invoice?.uuid]);

    if (!invoice) return null;

    const currency = project.currency;
    const left = Math.max(parseFloat(invoice.amount) - parseFloat(invoice.paid_amount), 0);
    const taskFor = (ref: string) => projectTasks.find((task) => task.ref === ref);

    const addPayment = (e: React.FormEvent) => {
        e.preventDefault();
        setAdding(true);
        router.post(
            `/dashboard/projects/${project.uuid}/invoices/${invoice.uuid}/payments`,
            { amount, paid_at: paidAt, note },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setAmount('');
                    setNote('');
                },
                onFinish: () => setAdding(false),
            },
        );
    };

    const deletePayment = (paymentId: number) => {
        router.delete(`/dashboard/projects/${project.uuid}/invoices/${invoice.uuid}/payments/${paymentId}`, {
            preserveScroll: true,
            preserveState: true,
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <div className="flex items-center justify-between gap-3 pr-6">
                        <DialogTitle className="flex items-center gap-2">
                            <span className="text-muted-foreground">#{invoice.ref}</span>
                            {invoice.title}
                        </DialogTitle>
                        <Button variant="outline" size="sm" onClick={() => onEdit(invoice)}>
                            <SquarePen className="size-4" />
                            {t('common:edit')}
                        </Button>
                    </div>
                    <DialogDescription className="sr-only">{t('invoices:detail_description')}</DialogDescription>
                </DialogHeader>

                <div className="space-y-5">
                    <div className="grid grid-cols-2 gap-4 text-sm sm:grid-cols-4">
                        <Stat label={t('invoices:amount')} value={formatMoney(invoice.amount, currency)} />
                        <Stat label={t('invoices:paid_amount')} value={formatMoney(invoice.paid_amount, currency)} />
                        <Stat label={t('invoices:left')} value={formatMoney(left, currency)} />
                        <div>
                            <p className="text-muted-foreground">{t('common:status')}</p>
                            <div className="mt-1">
                                <InvoiceStatusBadge status={invoice.status} />
                            </div>
                        </div>
                    </div>

                    <div className="grid grid-cols-2 gap-4 text-sm">
                        <Stat label={t('invoices:date')} value={format(parseISO(invoice.issued_at), 'PPP')} />
                    </div>

                    {invoice.description && (
                        <div>
                            <p className="text-sm text-muted-foreground">{t('invoices:description')}</p>
                            <p className="mt-1 whitespace-pre-wrap text-sm">{invoice.description}</p>
                        </div>
                    )}

                    {invoice.notes && (
                        <div>
                            <p className="text-sm text-muted-foreground">{t('invoices:notes')}</p>
                            <p className="mt-1 whitespace-pre-wrap text-sm">{invoice.notes}</p>
                        </div>
                    )}

                    {invoice.task_refs.length > 0 && (
                        <div>
                            <p className="text-sm text-muted-foreground">{t('invoices:task_refs')}</p>
                            <div className="mt-1.5 flex flex-wrap gap-1.5">
                                {invoice.task_refs.map((ref) => {
                                    const task = taskFor(ref);
                                    const chip = (
                                        <span className="rounded-md border bg-muted px-2 py-1 text-xs">
                                            #{ref}
                                            {task && <span className="ml-1 text-muted-foreground">{task.title}</span>}
                                        </span>
                                    );
                                    return task ? (
                                        <a
                                            key={ref}
                                            href={`/dashboard/projects/${project.uuid}/tasks/${task.uuid}`}
                                            className="hover:underline"
                                        >
                                            {chip}
                                        </a>
                                    ) : (
                                        <span key={ref}>{chip}</span>
                                    );
                                })}
                            </div>
                        </div>
                    )}

                    <Separator />

                    <div className="space-y-3">
                        <p className="text-sm font-medium">{t('invoices:payments')}</p>

                        {invoice.payments.length === 0 ? (
                            <p className="text-sm text-muted-foreground">{t('invoices:no_payments')}</p>
                        ) : (
                            <ul className="divide-y rounded-md border">
                                {invoice.payments.map((payment) => (
                                    <li key={payment.id} className="flex items-center justify-between gap-3 p-3 text-sm">
                                        <div>
                                            <span className="font-medium">{formatMoney(payment.amount, currency)}</span>
                                            <span className="ml-2 text-muted-foreground">
                                                {format(parseISO(payment.paid_at), 'PPP')}
                                            </span>
                                            {payment.note && (
                                                <span className="ml-2 text-muted-foreground">. {payment.note}</span>
                                            )}
                                        </div>
                                        <ConfirmDeleteSimpleDialog
                                            onConfirm={() => deletePayment(payment.id)}
                                            title={t('invoices:delete_payment_title')}
                                            description={t('invoices:delete_payment_description')}
                                        >
                                            <Button variant="ghost" size="sm" className="text-destructive">
                                                <Trash2 className="size-4" />
                                            </Button>
                                        </ConfirmDeleteSimpleDialog>
                                    </li>
                                ))}
                            </ul>
                        )}

                        {invoice.status !== 'cancelled' && (
                            <form onSubmit={addPayment} className="flex flex-wrap items-end gap-2 rounded-md border p-3">
                                <div className="flex-1 space-y-1">
                                    <Label htmlFor="payment_amount" className="text-xs">
                                        {t('invoices:amount')}
                                    </Label>
                                    <Input
                                        id="payment_amount"
                                        type="number"
                                        min="0.01"
                                        step="0.01"
                                        required
                                        value={amount}
                                        onChange={(e) => setAmount(e.target.value)}
                                    />
                                </div>
                                <div className="flex-1 space-y-1">
                                    <Label htmlFor="payment_date" className="text-xs">
                                        {t('invoices:paid_at')}
                                    </Label>
                                    <Input
                                        id="payment_date"
                                        type="date"
                                        required
                                        value={paidAt}
                                        onChange={(e) => setPaidAt(e.target.value)}
                                    />
                                </div>
                                <div className="flex-1 space-y-1">
                                    <Label htmlFor="payment_note" className="text-xs">
                                        {t('invoices:note')}
                                    </Label>
                                    <Input id="payment_note" value={note} onChange={(e) => setNote(e.target.value)} />
                                </div>
                                <Button type="submit" size="sm" disabled={adding}>
                                    <Plus className="size-4" />
                                    {t('invoices:add_payment')}
                                </Button>
                            </form>
                        )}
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    );
}

function Stat({ label, value }: { label: string; value: string }) {
    return (
        <div>
            <p className="text-muted-foreground">{label}</p>
            <p className="mt-1 font-medium">{value}</p>
        </div>
    );
}
