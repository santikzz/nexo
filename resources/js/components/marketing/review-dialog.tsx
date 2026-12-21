import { router } from '@inertiajs/react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

interface Props {
    url: string | null;
    onClose: () => void;
}

// rejecting asks for a note so the team knows what to change
export function RejectDialog({ url, onClose }: Props) {
    const [note, setNote] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [sending, setSending] = useState(false);

    const submit = () => {
        if (!url) return;
        setSending(true);
        router.post(
            url,
            { note },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNote('');
                    setError(null);
                    onClose();
                },
                onError: (errors) => setError(errors.note ?? null),
                onFinish: () => setSending(false),
            },
        );
    };

    return (
        <Dialog open={url !== null} onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{t('marketing:publication_reject_title')}</DialogTitle>
                    <DialogDescription>{t('marketing:publication_reject_description')}</DialogDescription>
                </DialogHeader>
                <div className="space-y-2">
                    <Label htmlFor="reject-note">{t('marketing:publication_reject_note')}</Label>
                    <Textarea id="reject-note" rows={4} value={note} maxLength={2000} onChange={(event) => setNote(event.target.value)} />
                    {error && <p className="text-sm text-destructive">{t(error)}</p>}
                </div>
                <DialogFooter>
                    <Button variant="outline" onClick={onClose}>
                        {t('common:cancel')}
                    </Button>
                    <Button variant="destructive" onClick={submit} disabled={sending || note.trim() === ''}>
                        {t('marketing:publication_reject')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
