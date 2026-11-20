import { router } from '@inertiajs/react';
import { useState } from 'react';
import { z } from 'zod';
import { Save, Trash2 } from 'lucide-react';

import { ConfirmDeleteDialog } from '@/components/nebula/confirm-delete-dialog';
import { SchemaForm } from '@/components/nebula/schema-form';
import type { FieldConfig } from '@/components/nebula/schema-form/types';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { currencySymbol } from '@/lib/money';
import type { Invoice, InvoiceProject, ProjectTask } from './types';

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    project: InvoiceProject;
    invoice: Invoice | null;
    statuses: string[];
    projectTasks: ProjectTask[];
}

const schema = z.object({
    title: z.string().min(1),
    amount: z.coerce.number().min(0),
    issued_at: z.string().min(1),
    status: z.string().min(1),
    task_refs: z.array(z.string()).optional(),
    description: z.string().optional().or(z.literal('')),
    notes: z.string().optional().or(z.literal('')),
});

const today = () => new Date().toISOString().slice(0, 10);

export function InvoiceFormDialog({ open, onOpenChange, project, invoice, statuses, projectTasks }: Props) {
    const isEdit = !!invoice;
    const [loading, setLoading] = useState(false);

    const fields: FieldConfig[] = [
        { name: 'title', component: 'input', label: t('invoices:title'), required: true, colSpan: 2 },
        {
            name: 'amount',
            component: 'currency',
            label: t('invoices:amount'),
            required: true,
            currencySymbol: currencySymbol(project.currency),
            currencyCode: project.currency,
        },
        {
            name: 'issued_at',
            component: 'date',
            label: t('invoices:date'),
            required: true,
        },
        {
            name: 'status',
            component: 'select',
            label: t('common:status'),
            required: true,
            options: statuses.map((s) => ({ label: t(`invoices:status_${s}`), value: s })),
        },
        {
            name: 'task_refs',
            component: 'tags',
            label: t('invoices:task_refs'),
            description: t('invoices:task_refs_hint'),
            placeholder: t('invoices:task_refs_placeholder'),
            colSpan: 2,
            options: projectTasks.map((task) => task.ref),
        },
        { name: 'description', component: 'textarea', label: t('invoices:description'), rows: 2, colSpan: 2 },
        { name: 'notes', component: 'textarea', label: t('invoices:notes'), rows: 2, colSpan: 2 },
    ];

    const onSubmit = (data: z.infer<typeof schema>) => {
        setLoading(true);
        const opts = {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
            onFinish: () => setLoading(false),
        };

        if (invoice) {
            router.put(`/dashboard/projects/${project.uuid}/invoices/${invoice.uuid}`, data, opts);
            return;
        }

        router.post(`/dashboard/projects/${project.uuid}/invoices`, data, opts);
    };

    const handleDelete = () => {
        if (!invoice) return;
        router.delete(`/dashboard/projects/${project.uuid}/invoices/${invoice.uuid}`, {
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{isEdit ? t('invoices:edit') : t('invoices:create')}</DialogTitle>
                    <DialogDescription>{t('invoices:form_description')}</DialogDescription>
                </DialogHeader>

                {/* key remounts the form so it resets between create/edit and rows */}
                <SchemaForm
                    key={invoice?.uuid ?? 'new'}
                    schema={schema}
                    fields={fields}
                    defaultValues={
                        invoice
                            ? {
                                  title: invoice.title,
                                  amount: Number(invoice.amount),
                                  issued_at: invoice.issued_at,
                                  status: invoice.status,
                                  task_refs: invoice.task_refs ?? [],
                                  description: invoice.description ?? '',
                                  notes: invoice.notes ?? '',
                              }
                            : {
                                  issued_at: today(),
                                  status: statuses[0] ?? 'pending',
                                  task_refs: [],
                              }
                    }
                    loading={loading}
                    onSubmit={onSubmit}
                    submitLabel={isEdit ? t('common:save') : t('invoices:create')}
                    submitIcon={Save}
                    onCancel={() => onOpenChange(false)}
                    cancelLabel={t('common:cancel')}
                    after={
                        isEdit ? (
                            <ConfirmDeleteDialog
                                onConfirm={handleDelete}
                                title={t('invoices:delete_title')}
                                description={t('invoices:delete_description')}
                            >
                                <Button type="button" variant="ghost" size="sm" className="text-destructive">
                                    <Trash2 className="size-4" />
                                    {t('invoices:delete')}
                                </Button>
                            </ConfirmDeleteDialog>
                        ) : undefined
                    }
                />
            </DialogContent>
        </Dialog>
    );
}
