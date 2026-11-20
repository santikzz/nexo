import { useState } from 'react';
import { router } from '@inertiajs/react';
import { AdminLayout } from '@/components/admin/admin-layout';
import { AdminSettingsLayout, adminBreadcrumb } from '@/components/admin/admin-settings-layout';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ConfirmDeleteDialog } from '@/components/nebula/confirm-delete-dialog';
import { TagManageDialog, type TagData } from '@/components/admin/tag-manage-dialog';
import type { BreadcrumbItem } from '@/types';
import { SquarePen, Plus, Trash2 } from 'lucide-react';

interface Tag extends TagData {
    id: number;
    tasks_count: number;
}

interface Props {
    tags: Tag[];
}

export default function TagsSettings({ tags }: Props) {
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<Tag | null>(null);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        adminBreadcrumb(),
        { title: t('dashboard:tags'), href: '/dashboard/admin/tags' },
    ];

    const openCreate = () => {
        setEditing(null);
        setDialogOpen(true);
    };

    const openEdit = (tag: Tag) => {
        setEditing(tag);
        setDialogOpen(true);
    };

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('dashboard:tags')}>
            <AdminSettingsLayout activeTab="tags">
                <div className="space-y-4">
                    <div className="flex items-center justify-between">
                        <h2 className="text-lg font-semibold">{t('dashboard:tags')}</h2>
                        <Button size="sm" onClick={openCreate}>
                            <Plus className="size-4" />
                            {t('tags:create')}
                        </Button>
                    </div>

                    <Card className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('tags:color')}</TableHead>
                                    <TableHead>{t('common:name')}</TableHead>
                                    <TableHead>{t('dashboard:tasks')}</TableHead>
                                    <TableHead />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {tags.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={4} className="h-24 text-center text-muted-foreground">
                                            {t('tags:empty')}
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    tags.map((tag) => (
                                        <TableRow key={tag.uuid}>
                                            <TableCell>
                                                <span className="flex items-center gap-2">
                                                    <span className="size-5 rounded border" style={{ backgroundColor: tag.color }} />
                                                    <span className="text-xs text-muted-foreground">{tag.color}</span>
                                                </span>
                                            </TableCell>
                                            <TableCell className="font-medium">{tag.name}</TableCell>
                                            <TableCell className="text-muted-foreground">{tag.tasks_count}</TableCell>
                                            <TableCell>
                                                <div className="flex justify-end gap-1">
                                                    <Button variant="ghost" size="sm" onClick={() => openEdit(tag)}>
                                                        <SquarePen className="size-4" />
                                                    </Button>
                                                    <ConfirmDeleteDialog
                                                        onConfirm={() => router.delete(`/dashboard/tags/${tag.uuid}`, { preserveScroll: true })}
                                                        title={t('tags:delete_title')}
                                                        description={t('tags:delete_description')}
                                                    >
                                                        <Button variant="ghost" size="sm" className="text-destructive">
                                                            <Trash2 className="size-4" />
                                                        </Button>
                                                    </ConfirmDeleteDialog>
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </Card>
                </div>
            </AdminSettingsLayout>

            <TagManageDialog open={dialogOpen} onOpenChange={setDialogOpen} tag={editing} />
        </AdminLayout>
    );
}
