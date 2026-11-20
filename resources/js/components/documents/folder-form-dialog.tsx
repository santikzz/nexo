import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import type { FolderResource } from '@/components/documents/types';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    // create mode: posts to storeUrl with the current folder as parent.
    storeUrl?: string;
    parentUuid?: string | null;
    // rename mode: when a folder is given the dialog renames it instead.
    folder?: FolderResource | null;
}

export function FolderFormDialog({ open, onOpenChange, storeUrl, parentUuid = null, folder = null }: Props) {
    const [name, setName] = useState('');
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        if (open) setName(folder?.name ?? '');
    }, [open, folder]);

    const submit = () => {
        if (!name.trim()) return;
        setLoading(true);

        const options = {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
            onFinish: () => setLoading(false),
        };

        if (folder) {
            router.put(`/dashboard/folders/${folder.uuid}`, { name: name.trim() }, options);
        } else if (storeUrl) {
            router.post(storeUrl, { name: name.trim(), parent: parentUuid }, options);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>{folder ? t('documents:rename_folder') : t('documents:new_folder')}</DialogTitle>
                </DialogHeader>

                <Input
                    value={name}
                    onChange={(e) => setName(e.target.value)}
                    onKeyDown={(e) => e.key === 'Enter' && submit()}
                    placeholder={t('documents:folder_name')}
                    autoFocus
                />

                <DialogFooter>
                    <Button variant="outline" onClick={() => onOpenChange(false)} disabled={loading}>
                        {t('common:cancel')}
                    </Button>
                    <Button onClick={submit} disabled={loading || !name.trim()}>
                        {t('common:save')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
