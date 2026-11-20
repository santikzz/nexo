import { Link, router } from '@inertiajs/react';
import { formatDistanceToNow } from 'date-fns';
import { ArchiveRestore, ArrowLeft, FileText, FileUp, Folder as FolderIcon, Trash2, User } from 'lucide-react';

import { AdminLayout } from '@/components/admin/admin-layout';
import type { DocumentResource, FolderResource } from '@/components/documents/types';
import { ConfirmDeleteSimpleDialog } from '@/components/nebula/confirm-delete-simple';
import { Button } from '@/components/ui/button';
import type { BreadcrumbItem } from '@/types';

interface Props {
    documents: DocumentResource[];
    folders: FolderResource[];
}

// trash listing: trashed folders and documents the viewer may restore or
// permanently delete. items are purged automatically after 7 days.
export default function DocumentsTrash({ documents, folders }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:documents'), href: '/dashboard/documents' },
        { title: t('documents:trash'), href: '/dashboard/documents/trash' },
    ];

    const empty = documents.length === 0 && folders.length === 0;

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('documents:trash')}>
            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <Link href="/dashboard/documents">
                            <Button variant="ghost" size="sm">
                                <ArrowLeft className="size-4" />
                            </Button>
                        </Link>
                        <div>
                            <h1 className="text-xl font-semibold">{t('documents:trash')}</h1>
                            <p className="text-sm text-muted-foreground">{t('documents:trash_hint')}</p>
                        </div>
                    </div>

                    {!empty && (
                        <ConfirmDeleteSimpleDialog
                            onConfirm={() => router.delete('/dashboard/documents/trash/empty')}
                            title={t('documents:empty_trash')}
                            description={t('documents:empty_trash_description')}
                        >
                            <Button variant="outline" size="sm" className="text-destructive">
                                <Trash2 className="size-4" />
                                {t('documents:empty_trash')}
                            </Button>
                        </ConfirmDeleteSimpleDialog>
                    )}
                </div>

                {empty ? (
                    <p className="py-16 text-center text-sm text-muted-foreground">{t('documents:trash_empty')}</p>
                ) : (
                    <div className="space-y-1.5">
                        {folders.map((folder) => (
                            <TrashRow
                                key={`folder-${folder.uuid}`}
                                icon={<FolderIcon className="size-4 shrink-0 fill-muted text-muted-foreground" />}
                                title={folder.name}
                                subtitle={`${folder.children_count + folder.documents_count} ${t('documents:items')}`}
                                location={folder.project?.name ?? t('documents:personal')}
                                deletedAt={folder.deleted_at}
                                onRestore={() => router.post(`/dashboard/folders/${folder.uuid}/restore`, {}, { preserveScroll: true })}
                                onForce={() => router.delete(`/dashboard/folders/${folder.uuid}/force`, { preserveScroll: true })}
                            />
                        ))}
                        {documents.map((document) => (
                            <TrashRow
                                key={`document-${document.uuid}`}
                                icon={
                                    document.type === 'file' ? (
                                        <FileUp className="size-4 shrink-0 text-muted-foreground" />
                                    ) : (
                                        <FileText className="size-4 shrink-0 text-muted-foreground" />
                                    )
                                }
                                title={document.title}
                                subtitle={document.creator?.name}
                                location={document.project?.name ?? t('documents:personal')}
                                deletedAt={document.deleted_at}
                                onRestore={() => router.post(`/dashboard/documents/${document.uuid}/restore`, {}, { preserveScroll: true })}
                                onForce={() => router.delete(`/dashboard/documents/${document.uuid}/force`, { preserveScroll: true })}
                            />
                        ))}
                    </div>
                )}
            </div>
        </AdminLayout>
    );
}

function TrashRow({
    icon,
    title,
    subtitle,
    location,
    deletedAt,
    onRestore,
    onForce,
}: {
    icon: React.ReactNode;
    title: string;
    subtitle?: string | null;
    location: string;
    deletedAt: string | null;
    onRestore: () => void;
    onForce: () => void;
}) {
    return (
        <div className="flex items-center gap-3 rounded-md border px-3 py-2">
            {icon}
            <span className="min-w-0 flex-1">
                <span className="block truncate text-sm font-medium">{title}</span>
                {subtitle && <span className="block truncate text-xs text-muted-foreground">{subtitle}</span>}
            </span>
            <span className="hidden items-center gap-1.5 text-xs text-muted-foreground sm:flex">
                <User className="size-3" />
                {location}
            </span>
            {deletedAt && (
                <span className="hidden shrink-0 text-xs text-muted-foreground md:block">
                    {formatDistanceToNow(new Date(deletedAt), { addSuffix: true })}
                </span>
            )}
            <Button variant="ghost" size="sm" onClick={onRestore}>
                <ArchiveRestore className="size-4" />
                {t('documents:restore')}
            </Button>
            <ConfirmDeleteSimpleDialog
                onConfirm={onForce}
                title={t('documents:delete_forever')}
                description={t('documents:delete_forever_description')}
            >
                <Button variant="ghost" size="sm" className="text-destructive">
                    <Trash2 className="size-4" />
                </Button>
            </ConfirmDeleteSimpleDialog>
        </div>
    );
}
