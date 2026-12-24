import { router } from '@inertiajs/react';
import { Copy, Mail, MessageCircle } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import toast from 'react-hot-toast';

import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useClipboard } from '@/hooks/use-clipboard';

import type { ClientFormSummary } from './types';

// the private link of a form: copied, sent on whatsapp or emailed from nexo
export function ShareFormDialog({ form, onClose }: { form: ClientFormSummary; onClose: () => void }) {
    const [message, setMessage] = useState(() => t('forms:share_message', { name: form.client_name }));
    const [email, setEmail] = useState('');
    const [sending, setSending] = useState(false);
    const [, copy] = useClipboard();

    const copyLink = async () => {
        if (await copy(form.url)) toast.success(t('forms:link_copied'));
        else toast.error(t('forms:copy_failed'));
    };

    const send = (event: FormEvent) => {
        event.preventDefault();
        router.post(
            `/dashboard/forms/${form.uuid}/send`,
            { email, message },
            { preserveScroll: true, onStart: () => setSending(true), onFinish: () => setSending(false), onSuccess: onClose },
        );
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{t('forms:share_title', { name: form.client_name })}</DialogTitle>
                    <DialogDescription>{t('forms:share_description')}</DialogDescription>
                </DialogHeader>

                <div className="flex gap-2">
                    <Input readOnly value={form.url} aria-label={t('forms:link')} onFocus={(event) => event.target.select()} />
                    <Button type="button" variant="outline" onClick={copyLink}>
                        <Copy className="size-4" />
                        {t('common:copy')}
                    </Button>
                </div>

                <form onSubmit={send} className="space-y-4">
                    <div className="space-y-2">
                        <Label htmlFor="share-message">{t('forms:message')}</Label>
                        <Textarea id="share-message" rows={4} maxLength={2000} value={message} onChange={(event) => setMessage(event.target.value)} />
                        <p className="text-xs text-muted-foreground">{t('forms:message_hint')}</p>
                    </div>
                    <Button type="button" variant="outline" className="w-full" asChild>
                        <a href={`https://wa.me/?text=${encodeURIComponent(`${message}\n\n${form.url}`)}`} target="_blank" rel="noreferrer">
                            <MessageCircle className="size-4" />
                            {t('forms:share_whatsapp')}
                        </a>
                    </Button>
                    <div className="space-y-2">
                        <Label htmlFor="share-email">{t('forms:client_email')}</Label>
                        <div className="flex gap-2">
                            <Input id="share-email" type="email" required value={email} onChange={(event) => setEmail(event.target.value)} />
                            <Button type="submit" disabled={sending || !email || !message.trim()}>
                                <Mail className="size-4" />
                                {t('forms:share_email')}
                            </Button>
                        </div>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
