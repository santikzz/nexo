import { Link } from '@inertiajs/react';
import { ColumnDef } from '@tanstack/react-table';
import { format, parseISO } from 'date-fns';
import { Send } from 'lucide-react';
import { useState } from 'react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { DataTable } from '@/components/data-table/data-table';
import { FormDetailsDialog } from '@/components/forms/form-details-dialog';
import { FormStatusBadge } from '@/components/forms/form-status-badge';
import { TemplateList } from '@/components/forms/template-list';
import type { ClientFormSummary, FormStatus, FormTemplateSummary, ProjectOption } from '@/components/forms/types';
import { Button } from '@/components/ui/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import type { BreadcrumbItem } from '@/types';
import type { PaginatedData, TableFilters } from '@/types/pagination';

interface Props {
    // set on the forms tab of a project: only its forms, no templates
    project: ProjectOption | null;
    forms: PaginatedData<ClientFormSummary>;
    filters: TableFilters;
    statuses: FormStatus[];
    templates: FormTemplateSummary[];
    projects: ProjectOption[];
}

export default function FormsIndex({ project, forms, filters, statuses, templates, projects }: Props) {
    const [tab, setTab] = useState(() => (new URLSearchParams(window.location.search).get('tab') === 'templates' ? 'templates' : 'sent'));
    // null: closed; an empty string: open with no template picked
    const [sending, setSending] = useState<string | null>(null);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        ...(project
            ? [
                  { title: t('dashboard:projects'), href: '/dashboard/projects' },
                  { title: project.name, href: `/dashboard/projects/${project.uuid}` },
              ]
            : []),
        { title: t('dashboard:forms'), href: project ? `/dashboard/projects/${project.uuid}/forms` : '/dashboard/forms' },
    ];

    const columns: ColumnDef<ClientFormSummary>[] = [
        {
            accessorKey: 'client_name',
            header: t('forms:client'),
            meta: { sortKey: 'client_name' },
            cell: ({ row }) => (
                <Link href={`/dashboard/forms/${row.original.uuid}`} className="font-medium underline-offset-4 hover:underline">
                    {row.original.client_name}
                </Link>
            ),
        },
        { accessorKey: 'name', header: t('forms:form'), enableSorting: false },
        ...(project
            ? []
            : [
                  {
                      id: 'project',
                      header: t('forms:project'),
                      enableSorting: false,
                      cell: ({ row }) => row.original.project?.name ?? <span className="text-muted-foreground">-</span>,
                  } satisfies ColumnDef<ClientFormSummary>,
              ]),
        {
            id: 'status',
            header: t('common:status'),
            enableSorting: false,
            cell: ({ row }) => <FormStatusBadge form={row.original} />,
        },
        {
            id: 'answered',
            header: t('forms:answers'),
            enableSorting: false,
            cell: ({ row }) => (
                <span className="text-muted-foreground tabular-nums">
                    {row.original.answered}/{row.original.questions_count}
                </span>
            ),
        },
        {
            accessorKey: 'created_at',
            header: t('forms:created'),
            meta: { sortKey: 'created_at' },
            cell: ({ row }) => <span className="whitespace-nowrap text-muted-foreground">{format(parseISO(row.original.created_at), 'PP')}</span>,
        },
    ];

    const list = (
        <DataTable
            data={forms}
            columns={columns}
            filters={filters}
            searchPlaceholder={t('forms:search_placeholder')}
            emptyMessage={t('forms:empty')}
            filterOptions={[
                {
                    key: 'status',
                    label: t('common:status'),
                    options: statuses.map((status) => ({ value: status, label: t(`forms:status_${status}`) })),
                },
            ]}
            createButton={
                <Button onClick={() => setSending('')} disabled={templates.length === 0}>
                    <Send className="size-4" />
                    {t('forms:send_form')}
                </Button>
            }
        />
    );

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('dashboard:forms')}>
            {project ? (
                list
            ) : (
                <Tabs value={tab} onValueChange={setTab}>
                    <TabsList>
                        <TabsTrigger value="sent">{t('forms:tab_sent')}</TabsTrigger>
                        <TabsTrigger value="templates">{t('forms:tab_templates')}</TabsTrigger>
                    </TabsList>
                    <TabsContent value="sent" className="mt-4">
                        {list}
                    </TabsContent>
                    <TabsContent value="templates" className="mt-4">
                        <TemplateList templates={templates} onSend={setSending} />
                    </TabsContent>
                </Tabs>
            )}

            {sending !== null && (
                <FormDetailsDialog
                    onClose={() => setSending(null)}
                    templates={templates}
                    projects={projects}
                    initialTemplate={sending}
                    initialProject={project?.uuid}
                />
            )}
        </AdminLayout>
    );
}
