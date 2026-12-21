import { Link, router } from '@inertiajs/react';
import { format } from 'date-fns';
import { Check, ExternalLink, FileText, Pencil, RotateCw, Trash2, X } from 'lucide-react';
import { useState } from 'react';

import { ConfirmDeleteSimpleDialog } from '@/components/nebula/confirm-delete-simple';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

import { type Publication, type PublicationStatus, PROVIDER_LABELS } from './types';

const STATUS_STYLE: Record<PublicationStatus, string> = {
    pending_approval: 'border-amber-500/40 bg-amber-500/10 text-amber-700 dark:text-amber-400',
    rejected: 'border-destructive/40 bg-destructive/10 text-destructive',
    scheduled: 'border-sky-500/40 bg-sky-500/10 text-sky-700 dark:text-sky-400',
    publishing: 'border-sky-500/40 bg-sky-500/10 text-sky-700 dark:text-sky-400',
    published: 'border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400',
    failed: 'border-destructive/40 bg-destructive/10 text-destructive',
};

const EDITABLE: PublicationStatus[] = ['pending_approval', 'rejected', 'scheduled', 'failed'];

interface Props {
    publication: Publication;
    base: string;
    canManage: boolean;
    canApprove: boolean;
    onReject: (url: string) => void;
}

export function PublicationItem({ publication, base, canManage, canApprove, onReject }: Props) {
    const [deleting, setDeleting] = useState(false);
    const url = `${base}/publications/${publication.uuid}`;
    const cover = publication.media[0];
    const editable = EDITABLE.includes(publication.status);

    const when = publication.scheduled_at ? format(new Date(publication.scheduled_at), 'dd/MM/yyyy HH:mm') : t('marketing:publication_asap');

    return (
        <li className="flex gap-4 p-4">
            <div className="relative size-20 shrink-0 overflow-hidden rounded-md bg-muted">
                {cover?.type === 'image' && <img src={cover.url} alt="" className="size-full object-cover" />}
                {cover?.type === 'video' && <video src={cover.url} muted className="size-full object-cover" />}
                {cover?.type === 'document' && (
                    <span className="flex size-full items-center justify-center">
                        <FileText className="size-8 text-muted-foreground" />
                    </span>
                )}
                {publication.media.length > 1 && (
                    <span className="absolute right-1 bottom-1 rounded bg-black/60 px-1 text-[10px] text-white">{publication.media.length}</span>
                )}
            </div>

            <div className="min-w-0 flex-1 space-y-1.5">
                <div className="flex flex-wrap items-center gap-2 text-xs">
                    <Badge variant="outline" className={cn(STATUS_STYLE[publication.status])}>
                        {t(`marketing:publication_status_${publication.status}`)}
                    </Badge>
                    <Badge variant="secondary">{t(`marketing:publication_type_${publication.type}`)}</Badge>
                    <span className="text-muted-foreground">{when}</span>
                </div>

                <p className="line-clamp-2 text-sm">
                    {publication.caption || <span className="text-muted-foreground">{t('marketing:publication_no_caption')}</span>}
                </p>

                <div className="flex flex-wrap gap-x-3 gap-y-1 text-xs text-muted-foreground">
                    {publication.targets.map((target) => (
                        <span key={target.account_id} className="inline-flex items-center gap-1">
                            {target.provider ? PROVIDER_LABELS[target.provider] : '?'} · {target.name}
                            {target.status === 'published' && target.permalink && (
                                <a
                                    href={target.permalink}
                                    target="_blank"
                                    rel="noreferrer"
                                    aria-label={t('marketing:post_open')}
                                    className="hover:text-foreground"
                                >
                                    <ExternalLink className="size-3" />
                                </a>
                            )}
                        </span>
                    ))}
                </div>

                {publication.status === 'rejected' && publication.review_note && (
                    <p className="rounded-md bg-destructive/10 px-2 py-1 text-xs text-destructive">
                        {t('marketing:publication_rejected_by', {
                            name: publication.reviewed_by ?? '',
                        })}
                        : {publication.review_note}
                    </p>
                )}

                {publication.targets
                    .filter((target) => target.status === 'failed' && target.error)
                    .map((target) => (
                        <p key={target.account_id} className="rounded-md bg-destructive/10 px-2 py-1 text-xs text-destructive">
                            {target.name}: {target.error}
                        </p>
                    ))}
            </div>

            <div className="flex shrink-0 flex-col items-end gap-1">
                {canApprove && publication.status === 'pending_approval' && (
                    <div className="flex gap-1">
                        <Button size="sm" onClick={() => router.post(`${url}/approve`, {}, { preserveScroll: true })}>
                            <Check className="size-4" />
                            {t('marketing:publication_approve')}
                        </Button>
                        <Button size="sm" variant="outline" onClick={() => onReject(`${url}/reject`)}>
                            <X className="size-4" />
                            {t('marketing:publication_reject')}
                        </Button>
                    </div>
                )}

                {canManage && (
                    <div className="flex gap-1">
                        {publication.status === 'failed' && (
                            <Button size="sm" variant="outline" onClick={() => router.post(`${url}/retry`, {}, { preserveScroll: true })}>
                                <RotateCw className="size-4" />
                                {t('marketing:publication_retry')}
                            </Button>
                        )}
                        {editable && (
                            <>
                                <Button size="icon" variant="ghost" className="size-8" asChild aria-label={t('common:edit')}>
                                    <Link href={`${url}/edit`}>
                                        <Pencil className="size-4" />
                                    </Link>
                                </Button>
                                <Button
                                    size="icon"
                                    variant="ghost"
                                    className="size-8"
                                    aria-label={t('common:delete')}
                                    onClick={() => setDeleting(true)}
                                >
                                    <Trash2 className="size-4" />
                                </Button>
                            </>
                        )}
                    </div>
                )}
            </div>

            <ConfirmDeleteSimpleDialog
                open={deleting}
                onOpenChange={setDeleting}
                onConfirm={() => router.delete(url, { preserveScroll: true })}
                title={t('marketing:publication_delete_title')}
                description={t('marketing:publication_delete_description')}
            />
        </li>
    );
}
