import { router } from '@inertiajs/react';
import { Lock, MessageSquareText, Send } from 'lucide-react';
import { useState } from 'react';

import { ButtonLoader } from '@/components/nebula/button-loader';
import { RichTextEditor } from '@/components/nebula/rich-text';
import { UserAvatar } from '@/components/nebula/user-avatar';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

type Mode = 'message' | 'note';

interface Props {
    url: string;
    canNote: boolean;
    // staff can reopen a closed issue from the status control; reporters cannot
    canReopen?: boolean;
    disabled?: boolean;
}

// strips tags to tell an empty editor from a real draft
const isBlank = (html: string) => html.replace(/<[^>]*>/g, '').trim() === '' && !html.includes('<img');

/**
 * Comment box under the timeline. It rests as a one-line prompt and opens on
 * click. A public reply reaches the reporter; an internal note (staff only)
 * stays hidden from everyone without issues.internal and uses the note surface.
 */
export function IssueComposer({ url, canNote, canReopen = false, disabled = false }: Props) {
    const [open, setOpen] = useState(false);
    const [mode, setMode] = useState<Mode>('message');
    const [drafts, setDrafts] = useState<Record<Mode, string>>({ message: '', note: '' });
    const [sending, setSending] = useState(false);

    const draft = drafts[mode];
    const note = mode === 'note';

    if (disabled) {
        return (
            <p className="flex items-center gap-2 rounded-md bg-muted px-3 py-2.5 text-sm text-muted-foreground">
                <Lock className="size-4" />
                {t(canReopen ? 'issues:closed_hint' : 'issues:closed_hint_reporter')}
            </p>
        );
    }

    const send = () => {
        if (isBlank(draft) || sending) return;
        setSending(true);
        router.post(
            url,
            { body: draft, type: mode },
            {
                preserveScroll: true,
                preserveState: true,
                only: ['issues'],
                onSuccess: () => {
                    setDrafts((all) => ({ ...all, [mode]: '' }));
                    setOpen(false);
                },
                onFinish: () => setSending(false),
            },
        );
    };

    return (
        <div className="flex gap-3">
            <UserAvatar className="size-8 shrink-0 text-[11px]" />
            <div className="min-w-0 flex-1">
                {!open ? (
                    <button
                        type="button"
                        onClick={() => setOpen(true)}
                        className="h-10 w-full rounded-md border bg-background px-3 text-left text-sm text-muted-foreground transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        {t('issues:add_comment')}
                    </button>
                ) : (
                    <div className="flex flex-col gap-2">
                        {canNote && (
                            <div className="flex gap-1" role="tablist" aria-label={t('issues:activity')}>
                                {(['message', 'note'] as Mode[]).map((item) => (
                                    <button
                                        key={item}
                                        type="button"
                                        role="tab"
                                        aria-selected={mode === item}
                                        onClick={() => setMode(item)}
                                        className={cn(
                                            'flex h-7 items-center gap-1.5 rounded-md px-2.5 text-[13px] font-medium transition-colors',
                                            mode !== item && 'text-muted-foreground hover:bg-muted',
                                            mode === item && item === 'message' && 'bg-accent text-foreground',
                                            mode === item && item === 'note' && 'bg-note text-note-foreground ring-1 ring-note-border ring-inset',
                                        )}
                                    >
                                        {item === 'note' ? <Lock className="size-3.5" /> : <MessageSquareText className="size-3.5" />}
                                        {t(item === 'note' ? 'issues:internal_note' : 'issues:reply')}
                                    </button>
                                ))}
                            </div>
                        )}

                        <RichTextEditor
                            key={mode}
                            value={draft}
                            onChange={(html) => setDrafts((all) => ({ ...all, [mode]: html }))}
                            placeholder={t(note ? 'issues:note_placeholder' : 'issues:comment_placeholder')}
                            className={cn('max-h-80', note && 'border-note-border bg-note')}
                        />

                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <p className={cn('text-xs', note ? 'text-note-foreground' : 'text-muted-foreground')}>
                                {note ? t('issues:note_hint') : t('issues:reply_hint')}
                            </p>
                            <div className="flex gap-2">
                                <Button type="button" variant="ghost" size="sm" onClick={() => setOpen(false)} disabled={sending}>
                                    {t('common:cancel')}
                                </Button>
                                <ButtonLoader size="sm" loading={sending} icon={Send} disabled={isBlank(draft)} onClick={send}>
                                    {t(note ? 'issues:add_note' : 'issues:comment_submit')}
                                </ButtonLoader>
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </div>
    );
}
