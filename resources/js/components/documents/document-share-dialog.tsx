import { router } from '@inertiajs/react';
import { Check, Copy, Globe, Lock, Share2 } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import toast from 'react-hot-toast';

import { DocumentGeneralAccess } from '@/components/documents/document-access';
import { ShareManager } from '@/components/share-manager';
import type { DocumentResource, InvitableUser, ProjectClient } from '@/components/documents/types';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { Switch } from '@/components/ui/switch';

interface Props {
    document: DocumentResource;
    invitableUsers: InvitableUser[];
    // project members holding a client role; named in the client access row.
    clients?: ProjectClient[];
}

const origin = () => (typeof window !== 'undefined' ? window.location.origin : '');

export function DocumentShareDialog({ document, invitableUsers, clients = [] }: Props) {
    const appUrl = `${origin()}/dashboard/documents/${document.uuid}`;
    const publicUrl = `${origin()}/share/${document.uuid}`;
    const { manage, change_access: changeAccess } = document.can;

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="ghost" size="sm" className="shrink-0">
                    <Share2 className="size-4" />
                    {t('documents:share')}
                </Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{t('documents:share_title')}</DialogTitle>
                    <DialogDescription>{t('documents:share_link_description')}</DialogDescription>
                </DialogHeader>

                <CopyLink url={appUrl} />

                {document.is_personal && manage && (
                    <Section title={t('documents:people_with_access')}>
                        <ShareManager baseUrl={`/dashboard/documents/${document.uuid}/invites`} entries={document.invitees} people={invitableUsers} />
                    </Section>
                )}

                {!document.is_personal && changeAccess && (
                    <>
                        <Section title={t('documents:general_access')}>
                            <DocumentGeneralAccess document={document} clients={clients} />
                        </Section>
                        <Section title={t('documents:people_with_access')} hint={t('documents:people_with_access_hint')}>
                            <ShareManager
                                baseUrl={`/dashboard/documents/${document.uuid}/invites`}
                                entries={document.invitees}
                                people={invitableUsers}
                                allowNone
                            />
                        </Section>
                    </>
                )}

                {/* a client's own upload: they cannot hide it from the team, so say who sees it */}
                {!document.is_personal && manage && !changeAccess && (
                    <p className="flex items-start gap-2 rounded-md bg-muted px-3 py-2.5 text-sm">
                        <Lock className="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden />
                        {t('documents:client_upload_access', { project: document.project?.name ?? '' })}
                    </p>
                )}

                {manage && (
                    <>
                        <Separator />
                        <PublicShare document={document} publicUrl={publicUrl} />
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}

function Section({ title, hint, children }: { title: string; hint?: string; children: ReactNode }) {
    return (
        <div className="space-y-2">
            <div>
                <p className="text-[13px] font-semibold">{title}</p>
                {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            </div>
            {children}
        </div>
    );
}

function PublicShare({ document, publicUrl }: { document: DocumentResource; publicUrl: string }) {
    const [isPublic, setIsPublic] = useState(document.is_public);

    const toggle = (next: boolean) => {
        setIsPublic(next);
        router.post(
            `/dashboard/documents/${document.uuid}/public`,
            { is_public: next },
            {
                preserveScroll: true,
                preserveState: true,
                onError: () => setIsPublic(!next),
            },
        );
    };

    return (
        <div className="space-y-3">
            <div className="flex items-start justify-between gap-3">
                <div className="space-y-0.5">
                    <Label className="flex items-center gap-1.5 text-sm font-medium">
                        <Globe className="size-4" />
                        {t('documents:public_share')}
                    </Label>
                    <p className="text-xs text-muted-foreground">{t('documents:public_share_description')}</p>
                </div>
                <Switch checked={isPublic} onCheckedChange={toggle} />
            </div>
            {isPublic && <CopyLink url={publicUrl} />}
        </div>
    );
}

export function CopyLink({ url }: { url: string }) {
    const [copied, setCopied] = useState(false);

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(url);
            setCopied(true);
            toast.success(t('documents:link_copied'));
            setTimeout(() => setCopied(false), 2000);
        } catch {
            toast.error(t('common:error'));
        }
    };

    return (
        <div className="flex items-center gap-2">
            <Input readOnly value={url} className="flex-1 text-sm" onFocus={(e) => e.target.select()} />
            <Button type="button" variant="outline" size="icon" className="shrink-0" onClick={copy} aria-label={t('documents:copy_link')}>
                {copied ? <Check className="size-4" /> : <Copy className="size-4" />}
            </Button>
        </div>
    );
}
