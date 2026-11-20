import { router } from '@inertiajs/react';
import { CircleCheck, CircleX } from 'lucide-react';
import { useState } from 'react';

import { ButtonLoader } from '@/components/nebula/button-loader';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';

interface Props {
    url: string;
}

// shown to the reporter while the issue is resolved: confirm closes it,
// reject sends it back to in progress with a public message
export function IssueReviewBanner({ url }: Props) {
    const [rejecting, setRejecting] = useState(false);
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);

    const submit = (decision: 'confirm' | 'reject') => {
        setBusy(true);
        router.post(
            url,
            { decision, reason: decision === 'reject' ? `<p>${reason.trim()}</p>` : null },
            {
                preserveScroll: true,
                preserveState: true,
                only: ['issues'],
                onSuccess: () => {
                    setRejecting(false);
                    setReason('');
                },
                onFinish: () => setBusy(false),
            },
        );
    };

    return (
        <div className="space-y-3 rounded-md border bg-muted p-4">
            <div>
                <p className="text-sm font-medium">{t('issues:review_title')}</p>
                <p className="text-sm text-muted-foreground">{t('issues:review_description')}</p>
            </div>

            {rejecting ? (
                <div className="space-y-2">
                    <Textarea
                        value={reason}
                        onChange={(e) => setReason(e.target.value)}
                        placeholder={t('issues:review_reason_placeholder')}
                        rows={3}
                        autoFocus
                    />
                    <div className="flex justify-end gap-2">
                        <Button variant="ghost" size="sm" onClick={() => setRejecting(false)} disabled={busy}>
                            {t('common:cancel')}
                        </Button>
                        <ButtonLoader size="sm" variant="destructive" loading={busy} icon={CircleX} disabled={reason.trim() === ''} onClick={() => submit('reject')}>
                            {t('issues:review_reject_submit')}
                        </ButtonLoader>
                    </div>
                </div>
            ) : (
                <div className="flex flex-wrap gap-2">
                    <ButtonLoader size="sm" loading={busy} icon={CircleCheck} onClick={() => submit('confirm')}>
                        {t('issues:review_confirm')}
                    </ButtonLoader>
                    <Button size="sm" variant="outline" onClick={() => setRejecting(true)} disabled={busy}>
                        <CircleX className="size-4" />
                        {t('issues:review_reject')}
                    </Button>
                </div>
            )}
        </div>
    );
}
