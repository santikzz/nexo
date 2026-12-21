import { Bookmark, ChevronLeft, ChevronRight, FileText, Heart, MessageCircle, Send } from 'lucide-react';
import { useState } from 'react';

import { cn } from '@/lib/utils';

import type { PublicationMedia, PublicationType, SocialAccount } from '../types';

interface Props {
    type: PublicationType;
    media: PublicationMedia[];
    caption: string;
    account: SocialAccount | null;
}

// an approximation of how instagram shows the publication; meta has the last word
export function PublicationPreview({ type, media, caption, account }: Props) {
    const name = account?.username ?? account?.name ?? t('marketing:composer_preview_account');

    return (
        <div className="mx-auto w-full max-w-[320px] overflow-hidden rounded-[2rem] border-[6px] border-foreground/90 bg-background shadow-lg">
            {type === 'post' || type === 'document' ? (
                <FeedPreview media={media} caption={caption} name={name} avatar={account?.picture_url ?? null} />
            ) : (
                <VerticalPreview type={type} media={media[0]} caption={caption} name={name} avatar={account?.picture_url ?? null} />
            )}
        </div>
    );
}

function Avatar({ url, className }: { url: string | null; className?: string }) {
    return url ? (
        <img src={url} alt="" className={cn('size-7 rounded-full object-cover', className)} />
    ) : (
        <span className={cn('size-7 rounded-full bg-gradient-to-tr from-amber-400 via-pink-500 to-purple-600', className)} />
    );
}

function MediaView({ item, className }: { item: PublicationMedia | undefined; className?: string }) {
    if (!item) {
        return (
            <div className={cn('flex items-center justify-center bg-muted text-xs text-muted-foreground', className)}>
                {t('marketing:composer_preview_empty')}
            </div>
        );
    }

    if (item.type === 'document') {
        return (
            <div className={cn('flex flex-col items-center justify-center gap-2 bg-muted p-4 text-center', className)}>
                <FileText className="size-10 text-muted-foreground" />
                <span className="line-clamp-2 text-sm font-medium">{item.title || 'PDF'}</span>
                <span className="text-xs text-muted-foreground">{t('marketing:composer_document_preview')}</span>
            </div>
        );
    }

    return item.type === 'image' ? (
        <img src={item.url} alt="" className={cn('object-cover', className)} />
    ) : (
        <video src={item.url} muted autoPlay loop playsInline className={cn('object-cover', className)} />
    );
}

function FeedPreview({ media, caption, name, avatar }: { media: PublicationMedia[]; caption: string; name: string; avatar: string | null }) {
    const [index, setIndex] = useState(0);
    const current = Math.min(index, Math.max(0, media.length - 1));

    return (
        <div className="text-sm">
            <div className="flex items-center gap-2 px-3 py-2.5">
                <Avatar url={avatar} />
                <span className="font-semibold">{name}</span>
            </div>

            <div className="relative">
                <MediaView item={media[current]} className="aspect-[4/5] w-full" />
                {media.length > 1 && (
                    <>
                        {current > 0 && (
                            <button
                                type="button"
                                onClick={() => setIndex(current - 1)}
                                className="absolute top-1/2 left-2 -translate-y-1/2 rounded-full bg-white/80 p-1 text-black"
                                aria-label={t('common:previous')}
                            >
                                <ChevronLeft className="size-4" />
                            </button>
                        )}
                        {current < media.length - 1 && (
                            <button
                                type="button"
                                onClick={() => setIndex(current + 1)}
                                className="absolute top-1/2 right-2 -translate-y-1/2 rounded-full bg-white/80 p-1 text-black"
                                aria-label={t('common:next')}
                            >
                                <ChevronRight className="size-4" />
                            </button>
                        )}
                        <span className="absolute top-2 right-2 rounded-full bg-black/60 px-2 text-[11px] text-white tabular-nums">
                            {current + 1}/{media.length}
                        </span>
                    </>
                )}
            </div>

            <div className="flex items-center gap-3 px-3 pt-2.5">
                <Heart className="size-5" />
                <MessageCircle className="size-5" />
                <Send className="size-5" />
                {media.length > 1 && (
                    <div className="flex flex-1 justify-center gap-1">
                        {media.map((item, dot) => (
                            <span
                                key={item.path}
                                className={cn('size-1.5 rounded-full', dot === current ? 'bg-sky-500' : 'bg-muted-foreground/40')}
                            />
                        ))}
                    </div>
                )}
                <Bookmark className="ml-auto size-5" />
            </div>

            <p className="line-clamp-4 px-3 pt-2 pb-4 whitespace-pre-line">
                <span className="font-semibold">{name}</span> {caption}
            </p>
        </div>
    );
}

function VerticalPreview({
    type,
    media,
    caption,
    name,
    avatar,
}: {
    type: PublicationType;
    media: PublicationMedia | undefined;
    caption: string;
    name: string;
    avatar: string | null;
}) {
    return (
        <div className="relative aspect-[9/16] bg-black text-white">
            <MediaView item={media} className="absolute inset-0 size-full" />

            {type === 'story' ? (
                <div className="absolute inset-x-0 top-0 space-y-2 bg-gradient-to-b from-black/50 to-transparent p-3">
                    <div className="h-0.5 rounded-full bg-white/80" />
                    <div className="flex items-center gap-2 text-sm">
                        <Avatar url={avatar} className="size-6" />
                        <span className="font-semibold">{name}</span>
                    </div>
                </div>
            ) : (
                <div className="absolute inset-x-0 bottom-0 space-y-2 bg-gradient-to-t from-black/70 to-transparent p-3 text-sm">
                    <div className="flex items-center gap-2">
                        <Avatar url={avatar} className="size-6" />
                        <span className="font-semibold">{name}</span>
                    </div>
                    {caption && <p className="line-clamp-2 whitespace-pre-line">{caption}</p>}
                </div>
            )}
        </div>
    );
}
