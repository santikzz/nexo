import { Archive, Trash2 } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    count: number;
    onDelete: () => void;
    onArchive: () => void;
}

export function BulkDeleteDialog({ open, onOpenChange, count, onDelete, onArchive }: Props) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{t('tasks:bulk_delete_title', { count })}</DialogTitle>
                    <DialogDescription>{t('tasks:bulk_delete_description')}</DialogDescription>
                </DialogHeader>

                <DialogFooter className="flex-row justify-between gap-2 sm:justify-between">
                    <Button variant="outline" onClick={onArchive}>
                        <Archive className="size-4" />
                        {t('tasks:bulk_archive_instead')}
                    </Button>
                    <div className="flex gap-2">
                        <DialogClose asChild>
                            <Button variant="ghost">{t('common:cancel')}</Button>
                        </DialogClose>
                        <Button variant="destructive" onClick={onDelete}>
                            <Trash2 className="size-4" />
                            {t('common:delete')}
                        </Button>
                    </div>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
