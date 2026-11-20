import { Link, router } from '@inertiajs/react';
import { ColumnDef } from '@tanstack/react-table';
import { formatDistanceToNow } from 'date-fns';
import { FlaskConical, Plus, SquarePen, Trash2, Users } from 'lucide-react';
import { useEffect, useState } from 'react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { DataTable } from '@/components/data-table/data-table';
import { ConfirmDeleteSimpleDialog } from '@/components/nebula/confirm-delete-simple';
import { UserAvatar } from '@/components/nebula/user-avatar';
import { PromptFormDialog, type EditablePrompt, type InvitableUser } from '@/components/prompts/prompt-form-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { BreadcrumbItem } from '@/types';
import type { PaginatedData, TableFilters } from '@/types/pagination';

export interface PromptResource extends EditablePrompt {
    updated_at: string;
    is_shared_with_me: boolean;
}

interface Props {
    prompts: PaginatedData<PromptResource>;
    filters: TableFilters;
    tagSuggestions: string[];
    invitableUsers: InvitableUser[];
}

export default function PromptsIndex({ prompts, filters, tagSuggestions, invitableUsers }: Props) {
    const [formOpen, setFormOpen] = useState(false);
    const [editingPrompt, setEditingPrompt] = useState<EditablePrompt | null>(null);

    const openCreate = () => {
        setEditingPrompt(null);
        setFormOpen(true);
    };

    // ?new=1 (from the command palette) opens the create dialog on load
    useEffect(() => {
        if (new URLSearchParams(window.location.search).get('new') === '1') {
            openCreate();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const openEdit = (prompt: EditablePrompt) => {
        setEditingPrompt(prompt);
        setFormOpen(true);
    };

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:prompts'), href: '/dashboard/prompts' },
    ];

    const columns: ColumnDef<PromptResource>[] = [
        {
            accessorKey: 'title',
            header: t('prompts:title'),
            meta: { sortKey: 'title' },
            cell: ({ row }) => (
                <div className="flex items-center gap-2">
                    <span className="font-medium">{row.original.title}</span>
                    {row.original.is_context && <Badge variant="outline">{t('prompts:is_context')}</Badge>}
                    {row.original.is_shared_with_me && (
                        <Badge variant="secondary">
                            <Users aria-hidden />
                            {t('prompts:shared_with_you')}
                        </Badge>
                    )}
                </div>
            ),
        },
        {
            accessorKey: 'tags',
            header: t('prompts:tags'),
            enableSorting: false,
            cell: ({ row }) =>
                row.original.tags.length ? (
                    <div className="flex flex-wrap gap-1">
                        {row.original.tags.map((tag) => (
                            <Badge key={tag} variant="secondary">
                                {tag}
                            </Badge>
                        ))}
                    </div>
                ) : (
                    <span className="text-muted-foreground">-</span>
                ),
        },
        {
            id: 'members',
            header: '',
            enableSorting: false,
            cell: ({ row }) =>
                row.original.members.length > 0 ? (
                    <div className="flex -space-x-2">
                        {row.original.members.slice(0, 4).map((member) => (
                            <UserAvatar
                                key={member.id}
                                user={{ name: member.name, avatar: member.avatar ?? undefined }}
                                className="size-6 text-[10px] ring-2 ring-background"
                            />
                        ))}
                    </div>
                ) : null,
        },
        {
            accessorKey: 'updated_at',
            header: t('prompts:updated'),
            meta: { sortKey: 'updated_at' },
            cell: ({ row }) => (
                <span className="text-muted-foreground">
                    {formatDistanceToNow(new Date(row.original.updated_at), { addSuffix: true })}
                </span>
            ),
        },
        {
            id: 'actions',
            header: '',
            cell: ({ row }) => (
                <div className="flex justify-end gap-1">
                    <Link href={`/dashboard/prompts/${row.original.uuid}`}>
                        <Button variant="ghost" size="sm">
                            <FlaskConical className="size-4" />
                        </Button>
                    </Link>
                    {row.original.can.update && (
                        <Button variant="ghost" size="sm" onClick={() => openEdit(row.original)}>
                            <SquarePen className="size-4" />
                        </Button>
                    )}
                    {row.original.can.delete && (
                        <ConfirmDeleteSimpleDialog
                            onConfirm={() => router.delete(`/dashboard/prompts/${row.original.uuid}`)}
                            title={t('prompts:delete_title')}
                            description={t('prompts:delete_description')}
                        >
                            <Button variant="ghost" size="sm" className="text-destructive">
                                <Trash2 className="size-4" />
                            </Button>
                        </ConfirmDeleteSimpleDialog>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('dashboard:prompts')}>
            <DataTable
                data={prompts}
                columns={columns}
                filters={filters}
                searchPlaceholder={t('prompts:search_placeholder')}
                emptyMessage={t('prompts:empty')}
                createButton={
                    <Button onClick={openCreate}>
                        <Plus className="size-4" />
                        {t('prompts:create')}
                    </Button>
                }
            />
            <PromptFormDialog open={formOpen} onOpenChange={setFormOpen} prompt={editingPrompt} tagSuggestions={tagSuggestions} invitableUsers={invitableUsers} />
        </AdminLayout>
    );
}
