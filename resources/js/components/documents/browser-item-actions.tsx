import { router } from '@inertiajs/react';
import { Copy, Download, EllipsisVertical, Eye, EyeOff, FolderInput, Pencil, Share2, SquarePen, Trash2 } from 'lucide-react';
import { useState } from 'react';

import { isClientVisible } from '@/components/documents/document-access';
import { FolderShareDialog } from '@/components/documents/folder-share-dialog';
import type { DocumentResource, FolderResource } from '@/components/documents/types';
import { ConfirmDeleteSimpleDialog } from '@/components/nebula/confirm-delete-simple';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

// one actions dropdown per browser item, shared by the table and grid views.
// the trigger stops propagation so it does not open the row it sits on.

function ActionsTrigger() {
    return (
        <DropdownMenuTrigger asChild>
            <Button variant="ghost" size="sm" className="text-muted-foreground" onClick={(e) => e.stopPropagation()}>
                <EllipsisVertical className="size-4" />
            </Button>
        </DropdownMenuTrigger>
    );
}

interface DocumentActionsProps {
    document: DocumentResource;
    onRename: (document: DocumentResource) => void;
    onMove: (document: DocumentResource) => void;
}

export function DocumentItemActions({ document, onRename, onMove }: DocumentActionsProps) {
    const { can } = document;

    if (!can.edit && !can.move && !can.duplicate && !can.delete && document.type !== 'file') {
        return null;
    }

    // quick client toggle: shows the document to the client read-only, or hides it again
    const clientVisible = isClientVisible(document.access);
    const toggleClient = () =>
        router.post(
            `/dashboard/documents/${document.uuid}/access`,
            { team: document.access.team, client: clientVisible ? 'none' : 'read' },
            { preserveScroll: true },
        );

    return (
        <DropdownMenu>
            <ActionsTrigger />
            <DropdownMenuContent align="end" onClick={(e) => e.stopPropagation()}>
                {can.edit && document.type === 'rich' && (
                    <DropdownMenuItem onSelect={() => router.visit(`/dashboard/documents/${document.uuid}/edit`)}>
                        <SquarePen className="size-4" />
                        {t('common:edit')}
                    </DropdownMenuItem>
                )}
                {document.type === 'file' && (
                    <DropdownMenuItem onSelect={() => window.open(`/dashboard/documents/${document.uuid}/download`, '_blank')}>
                        <Download className="size-4" />
                        {t('documents:download')}
                    </DropdownMenuItem>
                )}
                {can.edit && (
                    <DropdownMenuItem onSelect={() => onRename(document)}>
                        <Pencil className="size-4" />
                        {t('documents:rename')}
                    </DropdownMenuItem>
                )}
                {can.duplicate && (
                    <DropdownMenuItem
                        onSelect={() => router.post(`/dashboard/documents/${document.uuid}/duplicate`, {}, { preserveScroll: true })}
                    >
                        <Copy className="size-4" />
                        {t('documents:duplicate')}
                    </DropdownMenuItem>
                )}
                {can.move && (
                    <DropdownMenuItem onSelect={() => onMove(document)}>
                        <FolderInput className="size-4" />
                        {t('documents:move')}
                    </DropdownMenuItem>
                )}
                {can.change_access && (
                    <DropdownMenuItem onSelect={toggleClient}>
                        {clientVisible ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                        {clientVisible ? t('documents:hide_from_client') : t('documents:show_to_client')}
                    </DropdownMenuItem>
                )}
                {can.delete && (
                    <>
                        <DropdownMenuSeparator />
                        <ConfirmDeleteSimpleDialog
                            onConfirm={() => router.delete(`/dashboard/documents/${document.uuid}`, { preserveScroll: true })}
                            title={t('documents:delete_title')}
                            description={t('documents:delete_description')}
                        >
                            <DropdownMenuItem onSelect={(e) => e.preventDefault()} className="text-destructive focus:text-destructive">
                                <Trash2 className="size-4" />
                                {t('common:delete')}
                            </DropdownMenuItem>
                        </ConfirmDeleteSimpleDialog>
                    </>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

interface FolderActionsProps {
    folder: FolderResource;
    onRename: (folder: FolderResource) => void;
    onMove: (folder: FolderResource) => void;
}

export function FolderItemActions({ folder, onRename, onMove }: FolderActionsProps) {
    const [sharing, setSharing] = useState(false);

    if (!folder.can.manage) {
        return null;
    }

    return (
        <>
        <DropdownMenu>
            <ActionsTrigger />
            <DropdownMenuContent align="end" onClick={(e) => e.stopPropagation()}>
                {folder.can.share && (
                    <DropdownMenuItem onSelect={() => setSharing(true)}>
                        <Share2 className="size-4" />
                        {t('documents:share')}
                    </DropdownMenuItem>
                )}
                <DropdownMenuItem onSelect={() => onRename(folder)}>
                    <Pencil className="size-4" />
                    {t('documents:rename')}
                </DropdownMenuItem>
                <DropdownMenuItem onSelect={() => onMove(folder)}>
                    <FolderInput className="size-4" />
                    {t('documents:move')}
                </DropdownMenuItem>
                <DropdownMenuSeparator />
                <ConfirmDeleteSimpleDialog
                    onConfirm={() => router.delete(`/dashboard/folders/${folder.uuid}`, { preserveScroll: true })}
                    title={t('documents:delete_folder_title')}
                    description={t('documents:delete_folder_description')}
                >
                    <DropdownMenuItem onSelect={(e) => e.preventDefault()} className="text-destructive focus:text-destructive">
                        <Trash2 className="size-4" />
                        {t('common:delete')}
                    </DropdownMenuItem>
                </ConfirmDeleteSimpleDialog>
            </DropdownMenuContent>
        </DropdownMenu>
        {folder.can.share && <FolderShareDialog folder={folder} open={sharing} onOpenChange={setSharing} />}
        </>
    );
}
