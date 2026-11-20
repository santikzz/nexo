import { Link, router } from '@inertiajs/react';
import { Lock, Plus, SquarePen, Trash2 } from 'lucide-react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { AdminSettingsLayout, adminBreadcrumb } from '@/components/admin/admin-settings-layout';
import { RoleBadge } from '@/components/admin/role-badge';
import { ConfirmDeleteDialog } from '@/components/nebula/confirm-delete-dialog';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import type { BreadcrumbItem } from '@/types';

export interface RoleData {
    id: number;
    name: string;
    color: string | null;
    is_client: boolean;
    is_super: boolean;
    is_built_in: boolean;
    users_count: number;
    feature_permissions: string[];
    project_permissions: string[];
    can: { update: boolean; delete: boolean };
}

interface Props {
    roles: RoleData[];
}

const isAdminPermission = (permission: string) => permission.startsWith('admin.');

// what a role opens, in one short line: areas, administration modules, project abilities
function accessSummary(role: RoleData): string {
    if (role.is_super) {
        return t('admin:roles.summary_super');
    }

    const admin = role.feature_permissions.filter(isAdminPermission).length;
    const parts = [
        t('admin:roles.summary_features', { count: role.feature_permissions.length - admin }),
        ...(admin > 0 ? [t('admin:roles.summary_admin', { count: admin })] : []),
        t('admin:roles.summary_project', { count: role.project_permissions.length }),
    ];

    return parts.join(' · ');
}

export default function RolesIndex({ roles }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        adminBreadcrumb(),
        { title: t('admin:tabs.roles'), href: '/dashboard/admin/roles' },
    ];

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('admin:tabs.roles')}>
            <AdminSettingsLayout activeTab="roles">
                <div className="space-y-4">
                    <div className="flex items-start justify-between gap-4">
                        <div>
                            <h2 className="text-lg font-semibold">{t('admin:tabs.roles')}</h2>
                            <p className="max-w-2xl text-sm text-muted-foreground">{t('admin:roles.description')}</p>
                        </div>
                        <Button size="sm" asChild>
                            <Link href="/dashboard/admin/roles/create">
                                <Plus className="size-4" />
                                {t('admin:roles.create')}
                            </Link>
                        </Button>
                    </div>

                    <Card className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('admin:roles.role')}</TableHead>
                                    <TableHead>{t('admin:roles.kind')}</TableHead>
                                    <TableHead className="text-right">{t('admin:roles.people')}</TableHead>
                                    <TableHead className="hidden md:table-cell">{t('admin:roles.access')}</TableHead>
                                    <TableHead />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {roles.map((role) => (
                                    <TableRow key={role.id}>
                                        <TableCell>
                                            <span className="flex items-center gap-2">
                                                <RoleBadge name={role.name} color={role.color} />
                                                {role.is_super && <Lock className="size-3.5 text-muted-foreground" aria-label={t('admin:roles.locked')} />}
                                                {role.is_built_in && !role.is_super && (
                                                    <span className="text-xs text-muted-foreground">{t('admin:roles.built_in')}</span>
                                                )}
                                            </span>
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {role.is_client ? t('admin:roles.kind_client') : t('admin:roles.kind_team')}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">{role.users_count}</TableCell>
                                        <TableCell className="hidden text-muted-foreground md:table-cell">{accessSummary(role)}</TableCell>
                                        <TableCell>
                                            <div className="flex justify-end gap-1">
                                                {role.can.update && (
                                                    <Button variant="ghost" size="sm" asChild>
                                                        <Link href={`/dashboard/admin/roles/${role.id}/edit`} aria-label={t('common:edit')}>
                                                            <SquarePen className="size-4" />
                                                        </Link>
                                                    </Button>
                                                )}
                                                {role.can.delete && (
                                                    <ConfirmDeleteDialog
                                                        onConfirm={() => router.delete(`/dashboard/admin/roles/${role.id}`, { preserveScroll: true })}
                                                        title={t('admin:roles.delete_title')}
                                                        description={t('admin:roles.delete_description', { count: role.users_count })}
                                                    >
                                                        <Button variant="ghost" size="sm" className="text-destructive" aria-label={t('common:delete')}>
                                                            <Trash2 className="size-4" />
                                                        </Button>
                                                    </ConfirmDeleteDialog>
                                                )}
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </Card>
                </div>
            </AdminSettingsLayout>
        </AdminLayout>
    );
}
