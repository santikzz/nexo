import { router } from '@inertiajs/react';
import { Copy, Mail, MessageCircle } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import toast from 'react-hot-toast';

import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';

export interface ProjectClient {
    id: number;
    name: string;
}

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    sendUrl: string;
    clients: ProjectClient[];
    message: string;
    onMessageChange: (message: string) => void;
    children?: ReactNode;
}

// an editable message for the project's clients: emailed from nexo, opened in whatsapp or copied
export function NotifyClientDialog({ open, onOpenChange, sendUrl, clients, message, onMessageChange, children }: Props) {
    const [sending, setSending] = useState(false);

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(message);
            toast.success(t('common:notify_client_copied'));
        } catch {
            toast.error(t('common:notify_client_copy_failed'));
        }
    };

    const send = () =>
        router.post(
            sendUrl,
            { message },
            {
                preserveScroll: true,
                onStart: () => setSending(true),
                onFinish: () => setSending(false),
                onSuccess: () => onOpenChange(false),
            },
        );

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{t('common:notify_client_title')}</DialogTitle>
                    <DialogDescription>
                        {clients.length > 0
                            ? t('common:notify_client_to', { names: clients.map((client) => client.name).join(', ') })
                            : t('common:notify_client_no_clients')}
                    </DialogDescription>
                </DialogHeader>

                {children}

                <Textarea rows={7} value={message} maxLength={2000} onChange={(event) => onMessageChange(event.target.value)} />

                <DialogFooter className="flex-wrap gap-2 sm:justify-between">
                    <div className="flex gap-2">
                        <Button variant="outline" size="sm" onClick={copy} disabled={message.trim() === ''}>
                            <Copy className="size-4" />
                            {t('common:notify_client_copy')}
                        </Button>
                        <Button variant="outline" size="sm" asChild>
                            <a href={`https://wa.me/?text=${encodeURIComponent(message)}`} target="_blank" rel="noreferrer">
                                <MessageCircle className="size-4" />
                                WhatsApp
                            </a>
                        </Button>
                    </div>
                    <Button size="sm" onClick={send} disabled={sending || clients.length === 0 || message.trim() === ''}>
                        <Mail className="size-4" />
                        {t('common:notify_client_send')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
