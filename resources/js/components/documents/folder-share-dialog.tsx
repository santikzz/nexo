import { usePage } from '@inertiajs/react';
import { Users } from 'lucide-react';

import type { FolderResource } from '@/components/documents/types';
import { ShareManager, type SharePerson } from '@/components/share-manager';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';

interface Props {
    folder: FolderResource;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

// share a personal folder: the level reaches every folder and document inside it
export function FolderShareDialog({ folder, open, onOpenChange }: Props) {
    const people = (usePage().props.invitableUsers ?? []) as SharePerson[];

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg" onClick={(e) => e.stopPropagation()}>
                <DialogHeader>
                    <DialogTitle>{t('documents:share_folder_title', { name: folder.name })}</DialogTitle>
                    <DialogDescription>{t('documents:share_folder_description')}</DialogDescription>
                </DialogHeader>
                <ShareManager baseUrl={`/dashboard/folders/${folder.uuid}/shares`} entries={folder.invitees} people={people} />
            </DialogContent>
        </Dialog>
    );
}

// "Shared" on folders you share, "Shared with you · owner" on folders someone shared with you
export function FolderShareLabel({ folder }: { folder: FolderResource }) {
    if (folder.shared_with_me) {
        return (
            <span className="inline-flex h-5 shrink-0 items-center gap-1 rounded-[3px] bg-muted px-1.5 text-xs whitespace-nowrap text-muted-foreground">
                <Users className="size-3" aria-hidden />
                {folder.creator ? t('documents:shared_by', { name: folder.creator.name }) : t('documents:shared_with_you')}
            </span>
        );
    }

    if (folder.invitees.length === 0) {
        return null;
    }

    return (
        <span className="inline-flex h-5 shrink-0 items-center gap-1 rounded-[3px] bg-muted px-1.5 text-xs whitespace-nowrap text-muted-foreground">
            <Users className="size-3" aria-hidden />
            {t('documents:shared_count', { count: folder.invitees.length })}
        </span>
    );
}
