import { router } from '@inertiajs/react';
import { differenceInDays, format, formatDistanceToNow } from 'date-fns';
import { Plug, Plus, RefreshCw, X } from 'lucide-react';
import { useState } from 'react';

import { ConfirmDeleteSimpleDialog } from '@/components/nebula/confirm-delete-simple';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import i18n from '@/i18n';
import { getDateFnsLocale } from '@/lib/date-locale';

import { MetaConnections } from './meta-connections';
import { type LinkedInState, type MetaState, type SocialAccount, PROVIDER_LABELS } from './types';

interface Props {
    projectUuid: string;
    accounts: SocialAccount[];
    availableAccounts: SocialAccount[];
    meta: MetaState;
    linkedin: LinkedInState;
    canManage: boolean;
}

const label = (account: SocialAccount) =>
    `${PROVIDER_LABELS[account.provider]} · ${account.username ? `@${account.username}` : (account.name ?? '?')}`;

// linkedin access lasts about 60 days; warn a week before it runs out
const EXPIRY_WARNING_DAYS = 7;

const expiresSoon = (account: SocialAccount) =>
    account.linked && account.token_expires_at !== null && differenceInDays(new Date(account.token_expires_at), new Date()) < EXPIRY_WARNING_DAYS;

// what the second line says: metrics for meta accounts, the access expiry for linkedin
const details = (account: SocialAccount) => {
    if (account.provider === 'linkedin') {
        return account.token_expires_at
            ? t('marketing:linkedin_expires', { date: format(new Date(account.token_expires_at), 'dd/MM/yyyy') })
            : t('marketing:linkedin_publish_only');
    }

    return [
        account.username && `@${account.username}`,
        account.followers !== null && t('marketing:followers', { count: account.followers.toLocaleString() }),
        account.last_synced_at
            ? t('marketing:synced_ago', {
                  time: formatDistanceToNow(new Date(account.last_synced_at), { addSuffix: true, locale: getDateFnsLocale(i18n.language) }),
              })
            : t('marketing:never_synced'),
        account.history_pending && t('marketing:history_pending'),
    ]
        .filter(Boolean)
        .join(' · ');
};

export function SocialAccountsCard({ projectUuid, accounts, availableAccounts, meta, linkedin, canManage }: Props) {
    const [selected, setSelected] = useState('');
    const [detaching, setDetaching] = useState<SocialAccount | null>(null);
    const [syncing, setSyncing] = useState(false);
    const base = `/dashboard/projects/${projectUuid}/marketing/accounts`;

    const attach = () => {
        if (!selected) return;
        router.post(base, { social_account_id: Number(selected) }, { preserveScroll: true, onSuccess: () => setSelected('') });
    };

    // runs on the queue; the numbers show up on the next visit
    const syncNow = () => {
        setSyncing(true);
        router.post(`/dashboard/projects/${projectUuid}/marketing/sync`, {}, { preserveScroll: true, onFinish: () => setSyncing(false) });
    };

    const detach = () => {
        if (!detaching) return;
        router.delete(`${base}/${detaching.id}`, { preserveScroll: true });
        setDetaching(null);
    };

    return (
        <Card>
            <CardHeader className="flex flex-row items-start justify-between gap-4 space-y-0">
                <div className="space-y-1.5">
                    <CardTitle>{t('marketing:accounts_title')}</CardTitle>
                    <CardDescription>{t('marketing:accounts_description')}</CardDescription>
                </div>
                {canManage && accounts.some((account) => account.linked && account.provider !== 'linkedin') && (
                    <Button variant="outline" size="sm" onClick={syncNow} disabled={syncing}>
                        <RefreshCw className={syncing ? 'size-4 animate-spin' : 'size-4'} />
                        {t('marketing:sync_now')}
                    </Button>
                )}
            </CardHeader>
            <CardContent className="space-y-4">
                {accounts.length === 0 ? (
                    <p className="text-sm text-muted-foreground">{t('marketing:accounts_empty')}</p>
                ) : (
                    <ul className="divide-y rounded-md border">
                        {accounts.map((account) => (
                            <li key={account.id} className="flex items-center gap-3 p-3">
                                <Avatar className="size-8">
                                    {account.picture_url && <AvatarImage src={account.picture_url} alt="" />}
                                    <AvatarFallback>{(account.name ?? '?').charAt(0).toUpperCase()}</AvatarFallback>
                                </Avatar>
                                <div className="min-w-0 flex-1">
                                    <div className="truncate font-medium">{account.name ?? account.username}</div>
                                    <div className="truncate text-xs text-muted-foreground">{details(account)}</div>
                                </div>
                                <Badge variant="secondary">{PROVIDER_LABELS[account.provider]}</Badge>
                                {expiresSoon(account) && <Badge variant="outline">{t('marketing:linkedin_expires_soon')}</Badge>}
                                {(!account.linked || account.sync_error === 'token_invalid') && (
                                    <Badge variant="destructive">{t('marketing:account_unlinked')}</Badge>
                                )}
                                {account.linked && account.sync_error === 'failed' && <Badge variant="outline">{t('marketing:sync_failed')}</Badge>}
                                {canManage && (
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        className="size-8"
                                        aria-label={t('marketing:account_detach')}
                                        onClick={() => setDetaching(account)}
                                    >
                                        <X className="size-4" />
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}

                {canManage && availableAccounts.length > 0 && (
                    <div className="flex flex-wrap gap-2">
                        <Select value={selected} onValueChange={setSelected}>
                            <SelectTrigger className="w-full sm:w-80">
                                <SelectValue placeholder={t('marketing:account_pick')} />
                            </SelectTrigger>
                            <SelectContent>
                                {availableAccounts.map((account) => (
                                    <SelectItem key={account.id} value={String(account.id)}>
                                        {label(account)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <Button onClick={attach} disabled={!selected}>
                            <Plus className="size-4" />
                            {t('marketing:account_attach')}
                        </Button>
                    </div>
                )}

                {canManage && (
                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-md border bg-muted/30 p-3 text-sm">
                        <span className="text-muted-foreground">
                            {linkedin.configured ? t('marketing:linkedin_connect_hint') : t('marketing:linkedin_not_configured')}
                        </span>
                        {linkedin.configured && (
                            <Button variant="outline" size="sm" asChild>
                                <a href={`/dashboard/projects/${projectUuid}/marketing/linkedin/connect`}>
                                    <Plug className="size-4" />
                                    {t('marketing:linkedin_connect')}
                                </a>
                            </Button>
                        )}
                    </div>
                )}

                <MetaConnections meta={meta} projectUuid={projectUuid} />

                <ConfirmDeleteSimpleDialog
                    open={detaching !== null}
                    onOpenChange={(open) => !open && setDetaching(null)}
                    onConfirm={detach}
                    title={t('marketing:account_detach_title')}
                    description={t('marketing:account_detach_description')}
                />
            </CardContent>
        </Card>
    );
}
