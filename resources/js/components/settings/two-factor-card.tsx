import { router } from '@inertiajs/react';
import { format, formatDistanceToNow } from 'date-fns';
import { Circle, CircleCheck, Fingerprint, KeyRound, Mail, Plus, ShieldCheck, Smartphone, Trash2, type LucideIcon } from 'lucide-react';
import { useState, type ReactNode } from 'react';

import { CopyAction } from '@/components/api-tokens/agent-setup';
import { ConfirmPasswordDialog, PasskeyDialog, TotpSetupDialog, type TotpSetup } from '@/components/settings/two-factor-dialogs';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import i18n from '@/i18n';
import { getDateFnsLocale } from '@/lib/date-locale';
import { cn } from '@/lib/utils';

export interface Passkey {
    id: number;
    name: string;
    authenticator: string | null;
    last_used_at: string | null;
    created_at: string;
}

export interface TwoFactorState {
    hasPassword: boolean;
    totp: boolean;
    email: boolean;
    passkeys: Passkey[];
    hasRecoveryCodes: boolean;
    setup: TotpSetup | null;
}

// one row per method with its state in words, and the recovery codes once a method is on
export function TwoFactorCard({ state, email }: { state: TwoFactorState; email: string }) {
    const [busy, setBusy] = useState(false);
    const enabled = state.totp || state.email || state.passkeys.length > 0;
    const activeMethods = Number(state.totp) + Number(state.email) + Number(state.passkeys.length > 0);
    // turning off the only method also drops the recovery codes: the dialog says so
    const lastMethodNote = activeMethods === 1 ? ` ${t('settings:two_factor.last_method_warning')}` : '';

    const post = (url: string) =>
        router.post(url, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('settings:two_factor.title')}</CardTitle>
                <CardDescription>{t('settings:two_factor.description')}</CardDescription>
            </CardHeader>
            <CardContent>
                <ul className="divide-y rounded-md border">
                    <MethodRow icon={Smartphone} title={t('settings:two_factor.totp')} description={t('settings:two_factor.totp_description')} on={state.totp}>
                        {state.totp ? (
                            <ConfirmPasswordDialog
                                title={t('settings:two_factor.turn_off_totp_title')}
                                description={t('settings:two_factor.turn_off_totp_description') + lastMethodNote}
                                confirmLabel={t('settings:two_factor.turn_off')}
                                method="delete"
                                url="/settings/two-factor/totp"
                                needsPassword={state.hasPassword}
                                destructive
                            >
                                <Button variant="outline" size="sm">
                                    {t('settings:two_factor.turn_off')}
                                </Button>
                            </ConfirmPasswordDialog>
                        ) : (
                            <Button variant="outline" size="sm" disabled={busy} onClick={() => post('/settings/two-factor/totp')}>
                                {t('settings:two_factor.set_up')}
                            </Button>
                        )}
                    </MethodRow>

                    <MethodRow
                        icon={Fingerprint}
                        title={t('settings:two_factor.passkeys')}
                        description={t('settings:two_factor.passkeys_description')}
                        on={state.passkeys.length > 0}
                        below={state.passkeys.length > 0 && <PasskeyList passkeys={state.passkeys} needsPassword={state.hasPassword} lastMethodNote={lastMethodNote} />}
                    >
                        <PasskeyDialog>
                            <Button variant="outline" size="sm">
                                <Plus className="size-4" aria-hidden />
                                {t('settings:two_factor.add_passkey')}
                            </Button>
                        </PasskeyDialog>
                    </MethodRow>

                    <MethodRow icon={Mail} title={t('settings:two_factor.email')} description={t('settings:two_factor.email_description', { email })} on={state.email}>
                        {state.email ? (
                            <ConfirmPasswordDialog
                                title={t('settings:two_factor.turn_off_email_title')}
                                description={t('settings:two_factor.turn_off_email_description') + lastMethodNote}
                                confirmLabel={t('settings:two_factor.turn_off')}
                                method="delete"
                                url="/settings/two-factor/email"
                                needsPassword={state.hasPassword}
                                destructive
                            >
                                <Button variant="outline" size="sm">
                                    {t('settings:two_factor.turn_off')}
                                </Button>
                            </ConfirmPasswordDialog>
                        ) : (
                            <Button variant="outline" size="sm" disabled={busy} onClick={() => post('/settings/two-factor/email')}>
                                {t('settings:two_factor.turn_on')}
                            </Button>
                        )}
                    </MethodRow>

                    {enabled && state.hasRecoveryCodes && (
                        <li className="flex flex-col gap-3 px-3 py-3 sm:flex-row sm:items-start sm:justify-between">
                            <div className="flex min-w-0 gap-3">
                                <KeyRound className="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden />
                                <div className="min-w-0 space-y-0.5">
                                    <p className="text-sm font-medium">{t('settings:two_factor.recovery')}</p>
                                    <p className="text-xs text-muted-foreground">{t('settings:two_factor.recovery_description')}</p>
                                </div>
                            </div>
                            <div className="flex shrink-0 gap-2 sm:pl-4">
                                <ConfirmPasswordDialog
                                    title={t('settings:two_factor.show_title')}
                                    description={t('settings:two_factor.show_description')}
                                    confirmLabel={t('settings:two_factor.show_codes')}
                                    method="post"
                                    url="/settings/two-factor/recovery-codes/show"
                                    needsPassword={state.hasPassword}
                                >
                                    <Button variant="outline" size="sm">
                                        {t('settings:two_factor.show_codes')}
                                    </Button>
                                </ConfirmPasswordDialog>
                                <ConfirmPasswordDialog
                                    title={t('settings:two_factor.regenerate_title')}
                                    description={t('settings:two_factor.regenerate_description')}
                                    confirmLabel={t('settings:two_factor.regenerate')}
                                    method="post"
                                    url="/settings/two-factor/recovery-codes"
                                    needsPassword={state.hasPassword}
                                >
                                    <Button variant="outline" size="sm">
                                        {t('settings:two_factor.regenerate')}
                                    </Button>
                                </ConfirmPasswordDialog>
                            </div>
                        </li>
                    )}
                </ul>
            </CardContent>

            {state.setup && <TotpSetupDialog setup={state.setup} />}
        </Card>
    );
}

interface MethodRowProps {
    icon: LucideIcon;
    title: string;
    description: string;
    on: boolean;
    children: ReactNode;
    below?: ReactNode;
}

function MethodRow({ icon: Icon, title, description, on, children, below }: MethodRowProps) {
    const StateIcon = on ? CircleCheck : Circle;

    return (
        <li className="px-3 py-3">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div className="flex min-w-0 gap-3">
                    <Icon className="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden />
                    <div className="min-w-0 space-y-0.5">
                        <p className="flex flex-wrap items-center gap-x-2 text-sm font-medium">
                            {title}
                            <span className={cn('inline-flex items-center gap-1 text-xs font-medium', on ? 'text-success' : 'text-muted-foreground')}>
                                <StateIcon className="size-3.5" aria-hidden />
                                {t(on ? 'settings:two_factor.on' : 'settings:two_factor.off')}
                            </span>
                        </p>
                        <p className="text-xs text-muted-foreground">{description}</p>
                    </div>
                </div>
                <div className="flex shrink-0 gap-2 sm:pl-4">{children}</div>
            </div>
            {below}
        </li>
    );
}

function PasskeyList({ passkeys, needsPassword, lastMethodNote }: { passkeys: Passkey[]; needsPassword: boolean; lastMethodNote: string }) {
    const locale = getDateFnsLocale(i18n.language);
    // the codes go only with the last passkey, when it is the last method
    const note = passkeys.length === 1 ? lastMethodNote : '';

    return (
        <ul className="mt-3 divide-y rounded-md border sm:ml-7">
            {passkeys.map((passkey) => (
                <li key={passkey.id} className="flex items-start justify-between gap-4 px-3 py-2">
                    <div className="min-w-0 space-y-0.5">
                        <p className="truncate text-sm font-medium">{passkey.name}</p>
                        <p className="flex flex-wrap gap-x-3 text-xs text-muted-foreground tabular-nums">
                            {passkey.authenticator && <span>{passkey.authenticator}</span>}
                            <span>
                                {t('settings:two_factor.passkey_added_on')} {format(new Date(passkey.created_at), 'd MMM yyyy', { locale })}
                            </span>
                            <span>
                                {passkey.last_used_at
                                    ? `${t('settings:two_factor.passkey_last_used')} ${formatDistanceToNow(new Date(passkey.last_used_at), { addSuffix: true, locale })}`
                                    : t('settings:two_factor.passkey_never_used')}
                            </span>
                        </p>
                    </div>
                    <ConfirmPasswordDialog
                        title={t('settings:two_factor.remove_passkey_title', { name: passkey.name })}
                        description={t('settings:two_factor.remove_passkey_description') + note}
                        confirmLabel={t('settings:two_factor.remove')}
                        method="delete"
                        url={`/settings/passkeys/${passkey.id}`}
                        needsPassword={needsPassword}
                        destructive
                    >
                        <Button variant="ghost" size="sm" className="shrink-0 text-muted-foreground hover:text-destructive">
                            <Trash2 className="size-4" aria-hidden />
                            <span className="sr-only sm:not-sr-only">{t('settings:two_factor.remove')}</span>
                        </Button>
                    </ConfirmPasswordDialog>
                </li>
            ))}
        </ul>
    );
}

// a warning edge, no tinted fill: the codes show only until the person dismisses them
export function RecoveryCodes({ codes, onDone }: { codes: string[]; onDone: () => void }) {
    return (
        <Card className="border-warning">
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <ShieldCheck className="size-4 text-warning-ink" aria-hidden />
                    {t('settings:two_factor.new_codes_title')}
                </CardTitle>
                <CardDescription>{t('settings:two_factor.new_codes_description')}</CardDescription>
            </CardHeader>
            <CardContent className="space-y-3">
                <ol className="grid grid-cols-1 gap-x-6 gap-y-1 rounded-md border bg-muted px-4 py-3 font-mono text-[13px] tabular-nums select-all sm:grid-cols-2">
                    {codes.map((code) => (
                        <li key={code}>{code}</li>
                    ))}
                </ol>
                <div className="flex justify-end gap-2">
                    <CopyAction value={codes.join('\n')} label={t('settings:two_factor.copy')} />
                    <Button variant="ghost" size="sm" onClick={onDone} className="h-8">
                        {t('settings:two_factor.done')}
                    </Button>
                </div>
            </CardContent>
        </Card>
    );
}
