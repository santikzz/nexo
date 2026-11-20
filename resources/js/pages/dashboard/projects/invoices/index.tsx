import { ColumnDef } from '@tanstack/react-table';
import { useState } from 'react';
import { format, parseISO } from 'date-fns';
import { SquarePen, Plus, Download } from 'lucide-react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { DataTable } from '@/components/data-table/data-table';
import { InvoiceDetailDialog } from '@/components/invoices/invoice-detail-dialog';
import { InvoiceExportDialog } from '@/components/invoices/invoice-export-dialog';
import { InvoiceFormDialog } from '@/components/invoices/invoice-form-dialog';
import { InvoiceStatusBadge } from '@/components/invoices/invoice-status-badge';
import { InvoiceSummary } from '@/components/invoices/invoice-summary';
import type { Invoice, InvoiceProject, ProjectTask } from '@/components/invoices/types';
import { Button } from '@/components/ui/button';
import { formatMoney } from '@/lib/money';
import type { BreadcrumbItem } from '@/types';
import type { PaginatedData, TableFilters } from '@/types/pagination';

interface Props {
    project: InvoiceProject;
    invoices: PaginatedData<Invoice>;
    filters: TableFilters;
    statuses: string[];
    projectTasks: ProjectTask[];
}

export default function InvoicesIndex({ project, invoices, filters, statuses, projectTasks }: Props) {
    const [formOpen, setFormOpen] = useState(false);
    const [formInvoice, setFormInvoice] = useState<Invoice | null>(null);
    const [detailOpen, setDetailOpen] = useState(false);
    const [detailUuid, setDetailUuid] = useState<string | null>(null);
    const [exportOpen, setExportOpen] = useState(false);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:projects'), href: '/dashboard/projects' },
        { title: project.name, href: `/dashboard/projects/${project.uuid}` },
        { title: t('dashboard:invoices'), href: `/dashboard/projects/${project.uuid}/invoices` },
    ];

    // keep the open detail dialog bound to the freshest row after a payment change.
    const detailInvoice = invoices.data.find((invoice) => invoice.uuid === detailUuid) ?? null;

    const openCreate = () => {
        setFormInvoice(null);
        setFormOpen(true);
    };

    const openDetail = (invoice: Invoice) => {
        setDetailUuid(invoice.uuid);
        setDetailOpen(true);
    };

    const openEdit = (invoice: Invoice) => {
        setDetailOpen(false);
        setFormInvoice(invoice);
        setFormOpen(true);
    };

    const columns: ColumnDef<Invoice>[] = [
        {
            accessorKey: 'ref',
            header: t('invoices:ref'),
            enableSorting: false,
            cell: ({ row }) => <span className="whitespace-nowrap text-muted-foreground">#{row.original.ref}</span>,
        },
        {
            accessorKey: 'issued_at',
            header: t('invoices:date'),
            meta: { sortKey: 'issued_at' },
            cell: ({ row }) => (
                <span className="whitespace-nowrap text-muted-foreground">
                    {format(parseISO(row.original.issued_at), 'PPP')}
                </span>
            ),
        },
        {
            accessorKey: 'title',
            header: t('invoices:title'),
            enableSorting: false,
            cell: ({ row }) => (
                <button onClick={() => openDetail(row.original)} className="text-left font-medium hover:underline">
                    {row.original.title}
                </button>
            ),
        },
        {
            accessorKey: 'amount',
            header: t('invoices:amount'),
            meta: { sortKey: 'amount' },
            cell: ({ row }) => formatMoney(row.original.amount, project.currency),
        },
        {
            accessorKey: 'paid_amount',
            header: t('invoices:paid_amount'),
            meta: { sortKey: 'paid_amount' },
            cell: ({ row }) => {
                const left = Math.max(parseFloat(row.original.amount) - parseFloat(row.original.paid_amount), 0);
                return (
                    <div>
                        <span>{formatMoney(row.original.paid_amount, project.currency)}</span>
                        {row.original.status === 'partial' && (
                            <span className="ml-2 text-xs text-muted-foreground">
                                {t('invoices:left')} {formatMoney(left, project.currency)}
                            </span>
                        )}
                    </div>
                );
            },
        },
        {
            accessorKey: 'status',
            header: t('common:status'),
            meta: { sortKey: 'status' },
            cell: ({ row }) => <InvoiceStatusBadge status={row.original.status} />,
        },
        {
            id: 'actions',
            header: '',
            cell: ({ row }) => (
                <div className="flex justify-end gap-1">
                    {row.original.status !== 'cancelled' && (
                        <Button
                            size="sm"
                            className="text-xs"
                            onClick={() => openDetail(row.original)}
                        >
                            <Plus className="size-3" />
                            {t('invoices:add_payment')}
                        </Button>
                    )}
                    <Button variant="ghost" size="sm" onClick={() => openEdit(row.original)}>
                        <SquarePen className="size-4" />
                    </Button>
                </div>
            ),
        },
    ];

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={`${project.name} / ${t('dashboard:invoices')}`}>
            <div className="mb-6">
                <InvoiceSummary projectUuid={project.uuid} currency={project.currency} />
            </div>

            <DataTable
                data={invoices}
                columns={columns}
                filters={filters}
                searchPlaceholder={t('invoices:search_placeholder')}
                filterOptions={[
                    {
                        key: 'status',
                        label: t('common:status'),
                        options: statuses.map((status) => ({ value: status, label: t(`invoices:status_${status}`) })),
                    },
                ]}
                createButton={
                    <Button size="sm" onClick={openCreate}>
                        <Plus className="size-4" />
                        {t('invoices:create')}
                    </Button>
                }
                toolbarEnd={
                    <Button variant="outline" size="sm" onClick={() => setExportOpen(true)}>
                        <Download className="size-4" />
                        {t('invoices:export')}
                    </Button>
                }
            />

            <InvoiceFormDialog
                open={formOpen}
                onOpenChange={setFormOpen}
                project={project}
                invoice={formInvoice}
                statuses={statuses}
                projectTasks={projectTasks}
            />

            <InvoiceDetailDialog
                open={detailOpen}
                onOpenChange={setDetailOpen}
                invoice={detailInvoice}
                project={project}
                projectTasks={projectTasks}
                onEdit={openEdit}
            />

            <InvoiceExportDialog open={exportOpen} onOpenChange={setExportOpen} project={project} statuses={statuses} />
        </AdminLayout>
    );
}
