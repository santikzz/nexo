import { ColumnDef } from '@tanstack/react-table';
import { AdminLayout } from '@/components/admin/admin-layout';
import { AdminSettingsLayout, adminBreadcrumb } from '@/components/admin/admin-settings-layout';
import { RoleBadge, roleLabel, type RoleOption } from '@/components/admin/role-badge';
import { DataTable } from '@/components/data-table/data-table';
import { Button } from '@/components/ui/button';
import type { PaginatedData, TableFilters } from '@/types/pagination';
import { type BreadcrumbItem, type User } from '@/types';
import { Link } from '@inertiajs/react';
import { formatDistanceToNow, formatDistanceToNowStrict } from 'date-fns';
import { UserAvatar } from '@/components/nebula/user-avatar';
import { UserDeleteDialog } from '@/components/admin/user-delete-dialog';
import { Link2, SquarePen, Plus, Trash2 } from 'lucide-react';
import { PendingUsers } from '@/components/admin/pending-users';
import { UserInviteDialog } from '@/components/admin/user-invite-dialog';

interface Props {
    people: { id: number; name: string }[];
    users: PaginatedData<User>;
    pendingUsers: User[];
    filters: TableFilters;
    roles: RoleOption[];
}

export default function UsersSettings({ people, users, pendingUsers, filters, roles }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        adminBreadcrumb(),
        { title: t('dashboard:users'), href: '/dashboard/admin/users' },
    ];

    const columns: ColumnDef<User>[] = [
        {
            accessorKey: 'name',
            header: t('common:name'),
            meta: { sortKey: 'name' },
            cell: ({ row }) => (
                <Link href={`/dashboard/users/${row.original.uuid}`} className="flex items-center gap-3">
                    <UserAvatar user={row.original} />
                    <span className="font-medium">{row.original.name}</span>
                </Link>
            ),
        },
        {
            accessorKey: 'email',
            header: t('common:email'),
            meta: { sortKey: 'email' },
        },
        {
            accessorKey: 'email_verified_at',
            header: t('users:email_verified'),
            enableSorting: false,
            cell: ({ row }) =>
                row.original.email_verified_at ? (
                    <span className="inline-flex h-5 items-center rounded-[3px] bg-lozenge-resolved px-1.5 text-[11px] font-bold tracking-wide text-white uppercase">
                        {t('users:verified')}
                    </span>
                ) : (
                    <span className="inline-flex h-5 items-center rounded-[3px] bg-muted px-1.5 text-[11px] font-bold tracking-wide text-muted-foreground uppercase ring-1 ring-border ring-inset">
                        {t('users:unverified')}
                    </span>
                ),
        },
        {
            accessorKey: 'roles',
            header: t('admin:roles.title'),
            enableSorting: false,
            cell: ({ row }) => {
                const roleList = (row.original.roles || []) as Array<{ id: number; name: string } | string>;
                if (roleList.length === 0) {
                    return <span className="text-xs text-muted-foreground">{t('admin:roles.none')}</span>;
                }
                return (
                    <div className="flex flex-wrap gap-1">
                        {roleList.map((role) => {
                            const name = typeof role === 'string' ? role : role.name;
                            return <RoleBadge key={name} name={name} color={roles.find((option) => option.name === name)?.color} />;
                        })}
                    </div>
                );
            },
        },
        {
            accessorKey: 'last_active_at',
            header: t('users:last_active'),
            enableSorting: false,
            cell: ({ row }) => (
                <span className="text-muted-foreground">
                    {row.original.last_active_at
                        ? formatDistanceToNowStrict(new Date(row.original.last_active_at), { addSuffix: true })
                        : t('users:never_active')}
                </span>
            ),
        },
        {
            accessorKey: 'created_at',
            header: t('dashboard:joined'),
            meta: { sortKey: 'created_at' },
            cell: ({ row }) => (
                <span className="text-muted-foreground">
                    {formatDistanceToNow(new Date(row.original.created_at), { addSuffix: true })}
                </span>
            ),
        },
        {
            id: 'actions',
            header: '',
            cell: ({ row }) => (
                <div className="flex justify-end gap-1">
                    <Link href={`/dashboard/users/${row.original.uuid}/edit`}>
                        <Button variant="ghost" size="sm">
                            <SquarePen className="size-4" />
                        </Button>
                    </Link>
                    <UserDeleteDialog user={row.original} people={people}>
                        <Button variant="ghost" size="sm" className="text-destructive" aria-label={t('common:delete')}>
                            <Trash2 className="size-4" />
                        </Button>
                    </UserDeleteDialog>
                </div>
            ),
        },
    ];

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('dashboard:users')}>
            <AdminSettingsLayout activeTab="users">
                <PendingUsers users={pendingUsers} />
                <DataTable
                    data={users}
                    columns={columns}
                    filters={filters}
                    searchPlaceholder={t('common:search_placeholder')}
                    filterOptions={[
                        {
                            key: 'role',
                            label: t('common:role'),
                            options: roles.map((role) => ({ value: role.name, label: roleLabel(role.name) })),
                        },
                    ]}
                    createButton={
                        <div className="flex gap-2">
                            <UserInviteDialog roles={roles}>
                                <Button size="sm" variant="outline">
                                    <Link2 className="size-4" />
                                    {t('users:invite')}
                                </Button>
                            </UserInviteDialog>
                            <Link href="/dashboard/users/create">
                                <Button size="sm">
                                    <Plus className="size-4" />
                                    {t('users:create')}
                                </Button>
                            </Link>
                        </div>
                    }
                />
            </AdminSettingsLayout>
        </AdminLayout>
    );
}
