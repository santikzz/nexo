import { router, usePage } from '@inertiajs/react';
import { format, formatDistanceToNow, isPast } from 'date-fns';
import { Eye, KeyRound, PencilLine, Trash2, TriangleAlert } from 'lucide-react';
import { useState } from 'react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { AgentSetup, CopyAction, type ApiUrls } from '@/components/api-tokens/agent-setup';
import { TokenDialog } from '@/components/api-tokens/token-dialog';
import { ConfirmDeleteSimpleDialog } from '@/components/nebula/confirm-delete-simple';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import i18n from '@/i18n';
import SettingsLayout, { settingsBreadcrumb } from '@/layouts/settings/layout';
import { getDateFnsLocale } from '@/lib/date-locale';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';

interface Token {
    id: number;
    name: string;
    write: boolean;
    last_used_at: string | null;
    expires_at: string | null;
    created_at: string;
}

type Props = SharedData & {
    tokens: Token[];
    lifetimes: string[];
    // the plain token, flashed once right after it is made
    newToken: { id: number; token: string } | null;
    urls: ApiUrls;
};

export default function ApiTokens() {
    const { tokens, lifetimes, newToken, urls } = usePage<Props>().props;
    const [dismissed, setDismissed] = useState<number | null>(null);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        settingsBreadcrumb(),
        { title: t('settings:personal.api'), href: '/settings/api-tokens' },
    ];

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('settings:personal.api')}>
            <SettingsLayout>
                {newToken && newToken.id !== dismissed && <NewToken token={newToken.token} onDone={() => setDismissed(newToken.id)} />}

                <Card>
                    <CardHeader className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                        <div className="space-y-1.5">
                            <CardTitle>{t('settings:api.title')}</CardTitle>
                            <CardDescription>{t('settings:api.description')}</CardDescription>
                        </div>
                        <TokenDialog lifetimes={lifetimes} />
                    </CardHeader>
                    <CardContent>
                        {tokens.length === 0 ? (
                            <p className="rounded-md border px-3 py-6 text-center text-sm text-muted-foreground">{t('settings:api.empty')}</p>
                        ) : (
                            <ul className="divide-y rounded-md border">
                                {tokens.map((token) => (
                                    <TokenRow key={token.id} token={token} />
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>

                <AgentSetup urls={urls} />
            </SettingsLayout>
        </AdminLayout>
    );
}

// a warning edge, no tinted fill: the token shows only until the person dismisses it
function NewToken({ token, onDone }: { token: string; onDone: () => void }) {
    return (
        <Card className="border-warning">
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <KeyRound className="size-4 text-warning-ink" aria-hidden />
                    {t('settings:api.new_title')}
                </CardTitle>
                <CardDescription>{t('settings:api.new_description')}</CardDescription>
            </CardHeader>
            <CardContent className="space-y-3">
                <div className="flex gap-2">
                    <Input
                        readOnly
                        value={token}
                        aria-label={t('settings:api.new_title')}
                        onFocus={(event) => event.currentTarget.select()}
                        className="font-mono text-[13px]"
                    />
                    <CopyAction value={token} label={t('settings:api.copy')} />
                </div>
                <div className="flex justify-end">
                    <Button variant="ghost" size="sm" onClick={onDone}>
                        {t('settings:api.done')}
                    </Button>
                </div>
            </CardContent>
        </Card>
    );
}

function TokenRow({ token }: { token: Token }) {
    const locale = getDateFnsLocale(i18n.language);
    const expired = token.expires_at !== null && isPast(new Date(token.expires_at));
    const AccessIcon = token.write ? PencilLine : Eye;

    return (
        <li className="flex items-start justify-between gap-4 px-3 py-3">
            <div className="min-w-0 space-y-1">
                <p className="truncate text-sm font-medium">{token.name}</p>
                <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground tabular-nums">
                    <span className="inline-flex items-center gap-1">
                        <AccessIcon className="size-3.5" aria-hidden />
                        {token.write ? t('settings:api.write') : t('settings:api.read')}
                    </span>
                    <span>
                        {t('settings:api.col_last_used')}:{' '}
                        {token.last_used_at ? formatDistanceToNow(new Date(token.last_used_at), { addSuffix: true, locale }) : t('settings:api.never_used')}
                    </span>
                    {expired ? (
                        <span className="font-medium text-destructive">{t('settings:api.expired')}</span>
                    ) : (
                        <span className={cn('inline-flex items-center gap-1', !token.expires_at && 'text-warning-ink')}>
                            {!token.expires_at && <TriangleAlert className="size-3.5" aria-hidden />}
                            {t('settings:api.col_expires')}:{' '}
                            {token.expires_at ? format(new Date(token.expires_at), 'd MMM yyyy', { locale }) : t('settings:api.never_expires')}
                        </span>
                    )}
                </div>
            </div>
            <ConfirmDeleteSimpleDialog
                title={t('settings:api.revoke_title')}
                description={t('settings:api.revoke_description', { name: token.name })}
                onConfirm={() => router.delete(`/settings/api-tokens/${token.id}`, { preserveScroll: true })}
            >
                <Button variant="ghost" size="sm" className="shrink-0 text-muted-foreground hover:text-destructive">
                    <Trash2 className="size-4" />
                    <span className="sr-only sm:not-sr-only">{t('settings:api.revoke')}</span>
                </Button>
            </ConfirmDeleteSimpleDialog>
        </li>
    );
}
