import { formatDistanceToNowStrict } from 'date-fns';
import { ArrowRightLeft, Flag, Lock, Trash2, UserRoundCheck, type LucideIcon } from 'lucide-react';

import { ConfirmDeleteSimpleDialog } from '@/components/nebula/confirm-delete-simple';
import { RichTextContent } from '@/components/nebula/rich-text';
import { UserAvatar } from '@/components/nebula/user-avatar';
import { cn } from '@/lib/utils';
import type { IssueComment } from './types';

export type ActivityFilter = 'all' | 'comments' | 'history';

interface Props {
    comments: IssueComment[];
    filter: ActivityFilter;
    currentUserId: number;
    canModerate: boolean; // may delete any post
    onDelete: (uuid: string) => void;
}

export const isPost = (comment: IssueComment) => comment.type === 'message' || comment.type === 'note';

const ago = (date: string) => formatDistanceToNowStrict(new Date(date), { addSuffix: true });

// the issue's history: posts as full entries, system events as one-line rows
export function IssueTimeline({ comments, filter, currentUserId, canModerate, onDelete }: Props) {
    const visible = comments.filter((c) => (filter === 'all' ? true : filter === 'comments' ? isPost(c) : !isPost(c)));

    if (visible.length === 0) {
        return <p className="py-6 text-center text-sm text-muted-foreground">{t('issues:no_activity')}</p>;
    }

    return (
        <ol className="flex flex-col gap-5">
            {visible.map((comment) => (
                <li key={comment.uuid}>
                    {isPost(comment) ? (
                        <Post comment={comment} canDelete={canModerate || comment.user?.id === currentUserId} onDelete={() => onDelete(comment.uuid)} />
                    ) : (
                        <HistoryRow comment={comment} />
                    )}
                </li>
            ))}
        </ol>
    );
}

function Post({ comment, canDelete, onDelete }: { comment: IssueComment; canDelete: boolean; onDelete: () => void }) {
    return (
        <article className="group flex gap-3">
            <UserAvatar user={{ name: comment.user?.name ?? '?', avatar: comment.user?.avatar ?? undefined }} className="size-8 shrink-0 text-[11px]" />
            <div className="min-w-0 flex-1">
                <header className="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                    <span className="text-sm font-semibold">{comment.user?.name ?? '-'}</span>
                    <time className="text-xs text-muted-foreground" dateTime={comment.created_at}>
                        {ago(comment.created_at)}
                    </time>
                    {comment.is_internal && (
                        <span className="inline-flex h-5 items-center gap-1 rounded-[3px] border border-note-border bg-note px-1.5 text-[11px] font-bold tracking-wide text-note-foreground uppercase">
                            <Lock className="size-3" />
                            {t('issues:internal_note')}
                        </span>
                    )}
                    {canDelete && (
                        <ConfirmDeleteSimpleDialog onConfirm={onDelete}>
                            <button
                                type="button"
                                aria-label={t('common:delete')}
                                className="ml-auto rounded-sm p-1 text-muted-foreground opacity-0 transition group-hover:opacity-100 hover:bg-muted hover:text-destructive focus-visible:opacity-100"
                            >
                                <Trash2 className="size-3.5" />
                            </button>
                        </ConfirmDeleteSimpleDialog>
                    )}
                </header>
                <div className={cn('mt-1.5', comment.is_internal && 'rounded-md border border-note-border bg-note px-3 py-2.5')}>
                    <RichTextContent html={comment.body} />
                </div>
            </div>
        </article>
    );
}

const rowIcon: Record<string, LucideIcon> = {
    status_changed: ArrowRightLeft,
    priority_changed: Flag,
    assigned: UserRoundCheck,
};

function HistoryRow({ comment }: { comment: IssueComment }) {
    const Icon = rowIcon[comment.type] ?? ArrowRightLeft;
    const actor = comment.user?.name ?? t('issues:system');
    const meta = comment.meta ?? {};

    const text = (() => {
        switch (comment.type) {
            case 'status_changed':
                return t('issues:event_status_changed', { actor, from: t(`issues:status_${meta.from}`), to: t(`issues:status_${meta.to}`) });
            case 'priority_changed':
                return t('issues:event_priority_changed', { actor, from: t(`tasks:priority_${meta.from}`), to: t(`tasks:priority_${meta.to}`) });
            case 'assigned':
                return meta.to ? t('issues:event_assigned', { actor, to: meta.to }) : t('issues:event_unassigned', { actor });
            default:
                return actor;
        }
    })();

    return (
        <div className="flex items-center gap-3 text-[13px] text-muted-foreground">
            <span className="flex size-8 shrink-0 items-center justify-center">
                <span className="flex size-6 items-center justify-center rounded-full bg-muted">
                    <Icon className="size-3.5" />
                </span>
            </span>
            <span className="min-w-0 flex-1">{text}</span>
            <time className="shrink-0 text-xs" dateTime={comment.created_at}>
                {ago(comment.created_at)}
            </time>
        </div>
    );
}
