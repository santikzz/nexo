import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import type { DocumentResource } from '@/components/documents/types';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';

interface Props {
    // the document being renamed; null keeps the dialog closed.
    document: DocumentResource | null;
    onOpenChange: (open: boolean) => void;
}

export function DocumentRenameDialog({ document, onOpenChange }: Props) {
    const [title, setTitle] = useState('');
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        if (document) setTitle(document.title);
    }, [document]);

    const submit = () => {
        if (!document || !title.trim()) return;
        setLoading(true);

        router.post(
            `/dashboard/documents/${document.uuid}/rename`,
            { title: title.trim() },
            {
                preserveScroll: true,
                onSuccess: () => onOpenChange(false),
                onFinish: () => setLoading(false),
            },
        );
    };

    return (
        <Dialog open={!!document} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>{t('documents:rename_document')}</DialogTitle>
                </DialogHeader>

                <Input
                    value={title}
                    onChange={(e) => setTitle(e.target.value)}
                    onKeyDown={(e) => e.key === 'Enter' && submit()}
                    placeholder={t('documents:title')}
                    autoFocus
                />

                <DialogFooter>
                    <Button variant="outline" onClick={() => onOpenChange(false)} disabled={loading}>
                        {t('common:cancel')}
                    </Button>
                    <Button onClick={submit} disabled={loading || !title.trim()}>
                        {t('common:save')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
