import { ColumnDef } from '@tanstack/react-table';
import { AdminLayout } from '@/components/admin/admin-layout';
import { DataTable } from '@/components/data-table/data-table';
import { ProjectAvatar, ProjectStatusLozenge } from '@/components/projects/project-meta';
import { Button } from '@/components/ui/button';
import type { PaginatedData, TableFilters } from '@/types/pagination';
import type { BreadcrumbItem } from '@/types';
import { Link, router } from '@inertiajs/react';
import { formatDistanceToNow } from 'date-fns';
import { ConfirmDeleteDialog } from '@/components/nebula/confirm-delete-dialog';
import { SquarePen, Plus, Trash2, Users } from 'lucide-react';

interface ProjectRow {
    id: number;
    uuid: string;
    name: string;
    color: string;
    logo_path?: string | null;
    status: string;
    users_count: number;
    created_at: string;
}

interface Props {
    projects: PaginatedData<ProjectRow>;
    filters: TableFilters;
    statuses: string[];
    canManage: boolean;
}

export default function ProjectsIndex({ projects, filters, statuses, canManage }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:projects'), href: '/dashboard/projects' },
    ];

    const columns: ColumnDef<ProjectRow>[] = [
        {
            accessorKey: 'name',
            header: t('common:name'),
            meta: { sortKey: 'name' },
            cell: ({ row }) => (
                <Link href={`/dashboard/projects/${row.original.uuid}`} className="flex items-center gap-2.5 font-medium hover:underline">
                    <ProjectAvatar
                        project={{ name: row.original.name, color: row.original.color, logo: row.original.logo_path }}
                        className="size-7 text-xs"
                    />
                    <span className="truncate">{row.original.name}</span>
                </Link>
            ),
        },
        {
            accessorKey: 'status',
            header: t('common:status'),
            meta: { sortKey: 'status' },
            cell: ({ row }) => <ProjectStatusLozenge status={row.original.status} />,
        },
        {
            accessorKey: 'users_count',
            header: t('projects:members'),
            enableSorting: false,
            cell: ({ row }) => (
                <span className="flex items-center gap-1.5 text-muted-foreground">
                    <Users className="size-4" />
                    {row.original.users_count}
                </span>
            ),
        },
        {
            accessorKey: 'created_at',
            header: t('dashboard:created'),
            meta: { sortKey: 'created_at' },
            cell: ({ row }) => (
                <span className="text-muted-foreground">
                    {formatDistanceToNow(new Date(row.original.created_at), { addSuffix: true })}
                </span>
            ),
        },
        ...(canManage
            ? [
                  {
                      id: 'actions',
                      header: '',
                      cell: ({ row }) => (
                          <div className="flex justify-end gap-1">
                              <Link href={`/dashboard/projects/${row.original.uuid}/edit`}>
                                  <Button variant="ghost" size="sm">
                                      <SquarePen className="size-4" />
                                  </Button>
                              </Link>
                              <ConfirmDeleteDialog
                                  onConfirm={() => router.delete(`/dashboard/projects/${row.original.uuid}`)}
                                  title={t('projects:delete_title')}
                                  description={t('projects:delete_description')}
                              >
                                  <Button variant="ghost" size="sm" className="text-destructive">
                                      <Trash2 className="size-4" />
                                  </Button>
                              </ConfirmDeleteDialog>
                          </div>
                      ),
                  } as ColumnDef<ProjectRow>,
              ]
            : []),
    ];

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('dashboard:projects')}>
            <DataTable
                data={projects}
                columns={columns}
                filters={filters}
                searchPlaceholder={t('common:search_placeholder')}
                filterOptions={[
                    {
                        key: 'status',
                        label: t('common:status'),
                        options: statuses.map((status) => ({ value: status, label: t(`projects:status_${status}`) })),
                    },
                ]}
                createButton={
                    canManage ? (
                        <Link href="/dashboard/projects/create">
                            <Button size="sm">
                                <Plus className="size-4" />
                                {t('projects:create')}
                            </Button>
                        </Link>
                    ) : undefined
                }
            />
        </AdminLayout>
    );
}
