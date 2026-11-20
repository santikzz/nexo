import { router } from '@inertiajs/react';
import { formatDistanceToNow } from 'date-fns';
import { User } from 'lucide-react';

import { DocumentItemActions, FolderItemActions } from '@/components/documents/browser-item-actions';
import { DocumentVisibilityLabel } from '@/components/documents/document-access';
import { FolderShareLabel } from '@/components/documents/folder-share-dialog';
import { DocumentItemIcon, FolderItemIcon } from '@/components/documents/item-icon';
import type { DocumentResource, FolderResource } from '@/components/documents/types';
import { HighlightText } from '@/components/nebula/highlight-text';
import { UserAvatar } from '@/components/nebula/user-avatar';
import { Card, CardContent } from '@/components/ui/card';

interface Props {
    documents: DocumentResource[];
    folders: FolderResource[];
    showLocation?: boolean;
    searchQuery?: string | null;
    onOpenFolder: (uuid: string) => void;
    onRenameDocument: (document: DocumentResource) => void;
    onMoveDocument: (document: DocumentResource) => void;
    onRenameFolder: (folder: FolderResource) => void;
    onMoveFolder: (folder: FolderResource) => void;
}

// cards view of the documents browser: a compact folders section on top, then
// the document cards. same data and actions as the table view.
export function DocumentsGrid({
    documents,
    folders,
    showLocation = false,
    searchQuery = null,
    onOpenFolder,
    onRenameDocument,
    onMoveDocument,
    onRenameFolder,
    onMoveFolder,
}: Props) {
    return (
        <div className="space-y-6">
            {folders.length > 0 && (
                <section className="space-y-2">
                    <h3 className="text-xs font-medium uppercase tracking-wide text-muted-foreground">{t('documents:folders')}</h3>
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        {folders.map((folder) => (
                            <FolderCard
                                key={folder.uuid}
                                folder={folder}
                                showLocation={showLocation}
                                onOpen={() => onOpenFolder(folder.uuid)}
                                onRename={onRenameFolder}
                                onMove={onMoveFolder}
                            />
                        ))}
                    </div>
                </section>
            )}

            {documents.length > 0 && (
                <section className="space-y-2">
                    {folders.length > 0 && (
                        <h3 className="text-xs font-medium uppercase tracking-wide text-muted-foreground">{t('documents:files')}</h3>
                    )}
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        {documents.map((document) => (
                            <DocumentCard
                                key={document.uuid}
                                document={document}
                                showLocation={showLocation}
                                searchQuery={searchQuery}
                                onRename={onRenameDocument}
                                onMove={onMoveDocument}
                            />
                        ))}
                    </div>
                </section>
            )}
        </div>
    );
}

function FolderCard({
    folder,
    showLocation,
    onOpen,
    onRename,
    onMove,
}: {
    folder: FolderResource;
    showLocation: boolean;
    onOpen: () => void;
    onRename: (folder: FolderResource) => void;
    onMove: (folder: FolderResource) => void;
}) {
    return (
        <Card onClick={onOpen} className="cursor-pointer transition-all hover:border-input hover:bg-muted">
            <CardContent className="flex items-center gap-3 p-3">
                <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted">
                    <FolderItemIcon className="size-5" />
                </span>
                <span className="min-w-0 flex-1 space-y-1">
                    <span className="block truncate text-sm font-medium">{folder.name}</span>
                    <span className="block truncate text-xs text-muted-foreground">
                        {folder.children_count + folder.documents_count} {t('documents:items')}
                        {showLocation && <> - {folder.project?.name ?? t('documents:personal')}</>}
                    </span>
                    <FolderShareLabel folder={folder} />
                </span>
                <FolderItemActions folder={folder} onRename={onRename} onMove={onMove} />
            </CardContent>
        </Card>
    );
}

function DocumentCard({
    document,
    showLocation,
    searchQuery,
    onRename,
    onMove,
}: {
    document: DocumentResource;
    showLocation: boolean;
    searchQuery: string | null;
    onRename: (document: DocumentResource) => void;
    onMove: (document: DocumentResource) => void;
}) {
    return (
        <Card
            onClick={() => router.visit(`/dashboard/documents/${document.uuid}`)}
            className="cursor-pointer transition-all hover:border-input hover:bg-muted"
        >
            <CardContent className="flex h-full flex-col gap-3 p-3">
                <div className="flex items-start gap-3">
                    <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted">
                        <DocumentItemIcon document={document} className="size-5" />
                    </span>
                    <span className="min-w-0 flex-1 pt-0.5">
                        <span className="line-clamp-2 text-sm font-medium">
                            <HighlightText text={document.title} query={searchQuery} />
                        </span>
                    </span>
                    <DocumentItemActions document={document} onRename={onRename} onMove={onMove} />
                </div>

                {document.snippet && (
                    <p className="line-clamp-2 text-xs text-muted-foreground">
                        <HighlightText text={document.snippet} query={searchQuery} />
                    </p>
                )}

                <DocumentVisibilityLabel document={document} compact />

                <div className="mt-auto flex items-center justify-between gap-2 pt-1">
                    {document.creator ? (
                        <span className="flex min-w-0 items-center gap-1.5">
                            <UserAvatar
                                user={{ name: document.creator.name, avatar: document.creator.avatar ?? undefined }}
                                className="size-5 text-[9px]"
                            />
                            <span className="truncate text-xs text-muted-foreground">{document.creator.name}</span>
                        </span>
                    ) : (
                        <span />
                    )}
                    <span className="shrink-0 text-xs text-muted-foreground">
                        {formatDistanceToNow(new Date(document.updated_at), { addSuffix: true })}
                    </span>
                </div>

                {showLocation && (
                    <div className="flex items-center gap-1.5 text-xs text-muted-foreground">
                        {document.project ? (
                            <>
                                <span className="size-2 shrink-0 rounded-full" style={{ backgroundColor: document.project.color }} />
                                {document.project.name}
                            </>
                        ) : (
                            <>
                                <User className="size-3" />
                                {t('documents:personal')}
                            </>
                        )}
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
