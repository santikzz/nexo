import { router, useForm } from '@inertiajs/react';
import { usePasskeyRegister } from '@laravel/passkeys/react';
import { REGEXP_ONLY_DIGITS } from 'input-otp';
import { LoaderCircle } from 'lucide-react';
import { QRCodeSVG } from 'qrcode.react';
import { useState, type FormEvent, type ReactNode } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { InputOTP, InputOTPGroup, InputOTPSlot } from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';

export interface TotpSetup {
    secret: string;
    url: string;
}

// the qr code and the first code that proves the app holds the secret.
// open while a setup is pending; cancel throws the secret away
export function TotpSetupDialog({ setup }: { setup: TotpSetup }) {
    const form = useForm({ code: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/settings/two-factor/totp/confirm', { preserveScroll: true, onError: () => form.setData('code', '') });
    };

    const cancel = () => router.delete('/settings/two-factor/totp', { preserveScroll: true });

    return (
        <Dialog open onOpenChange={(open) => !open && cancel()}>
            <DialogContent className="sm:max-w-md">
                <form onSubmit={submit} className="space-y-5">
                    <DialogHeader>
                        <DialogTitle>{t('settings:two_factor.totp_setup_title')}</DialogTitle>
                        <DialogDescription>{t('settings:two_factor.totp_setup_description')}</DialogDescription>
                    </DialogHeader>

                    {/* white in both themes: a scanner reads dark modules on a light ground */}
                    <div className="flex justify-center rounded-md border bg-white p-4">
                        <QRCodeSVG value={setup.url} size={176} marginSize={0} aria-label={t('settings:two_factor.totp_setup_title')} />
                    </div>

                    <div className="space-y-1 text-sm">
                        <p className="text-muted-foreground">{t('settings:two_factor.totp_secret_hint')}</p>
                        <code className="block rounded-md border bg-muted px-3 py-2 font-mono text-[13px] break-all select-all">{setup.secret}</code>
                    </div>

                    <div className="space-y-2">
                        <Label>{t('settings:two_factor.totp_code')}</Label>
                        <InputOTP
                            maxLength={6}
                            pattern={REGEXP_ONLY_DIGITS}
                            value={form.data.code}
                            onChange={(code) => form.setData('code', code)}
                            autoFocus
                            // w-fit: the hidden input of input-otp is 40px wider than its container, which would scroll the dialog
                            containerClassName="w-fit"
                            aria-invalid={Boolean(form.errors.code)}
                            disabled={form.processing}
                        >
                            <InputOTPGroup>
                                {[0, 1, 2, 3, 4, 5].map((index) => (
                                    <InputOTPSlot key={index} index={index} />
                                ))}
                            </InputOTPGroup>
                        </InputOTP>
                        <InputError message={form.errors.code ? t(form.errors.code, { defaultValue: form.errors.code }) : undefined} />
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={cancel}>
                            {t('common:cancel')}
                        </Button>
                        <Button type="submit" disabled={form.processing || form.data.code.length < 6}>
                            {form.processing && <LoaderCircle className="size-4 animate-spin" aria-hidden />}
                            {t('settings:two_factor.confirm_totp')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

const PASSKEY_ROUTES = { options: '/settings/passkeys/options', submit: '/settings/passkeys' };

// a name, then the browser ceremony (touch id, windows hello, a phone, a key)
export function PasskeyDialog({ children }: { children: ReactNode }) {
    const [open, setOpen] = useState(false);
    const [name, setName] = useState('');
    const { register, isLoading, error, isSupported } = usePasskeyRegister({
        routes: PASSKEY_ROUTES,
        onSuccess: () => {
            setOpen(false);
            setName('');
            // the server flashed the toast and, for a first method, the recovery codes
            router.reload();
        },
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        void register(name.trim());
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{children}</DialogTrigger>
            <DialogContent className="sm:max-w-md">
                <form onSubmit={submit} className="space-y-5">
                    <DialogHeader>
                        <DialogTitle>{t('settings:two_factor.add_passkey')}</DialogTitle>
                        <DialogDescription>{t('settings:two_factor.add_passkey_description')}</DialogDescription>
                    </DialogHeader>

                    {isSupported ? (
                        <div className="space-y-2">
                            <Label htmlFor="passkey-name">{t('settings:two_factor.passkey_name')}</Label>
                            <Input
                                id="passkey-name"
                                value={name}
                                onChange={(event) => setName(event.target.value)}
                                placeholder={t('settings:two_factor.passkey_name_placeholder')}
                                maxLength={60}
                                required
                                autoFocus
                            />
                            <InputError message={error ?? undefined} />
                        </div>
                    ) : (
                        <p className="text-sm text-muted-foreground">{t('settings:two_factor.passkey_unsupported')}</p>
                    )}

                    <DialogFooter>
                        <DialogClose asChild>
                            <Button type="button" variant="outline">
                                {t('common:cancel')}
                            </Button>
                        </DialogClose>
                        {isSupported && (
                            <Button type="submit" disabled={isLoading || name.trim() === ''}>
                                {isLoading && <LoaderCircle className="size-4 animate-spin" aria-hidden />}
                                {t('settings:two_factor.add_passkey_confirm')}
                            </Button>
                        )}
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

interface ConfirmPasswordDialogProps {
    title: string;
    description: string;
    confirmLabel: string;
    method: 'post' | 'delete';
    url: string;
    // a google-only account has no password: the dialog only asks yes or no
    needsPassword: boolean;
    destructive?: boolean;
    children: ReactNode;
}

// the changes that weaken the account ask for the password again, in the same dialog
export function ConfirmPasswordDialog({ title, description, confirmLabel, method, url, needsPassword, destructive, children }: ConfirmPasswordDialogProps) {
    const [open, setOpen] = useState(false);
    const form = useForm({ current_password: '' });

    const onOpenChange = (next: boolean) => {
        setOpen(next);
        if (!next) {
            form.reset();
            form.clearErrors();
        }
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => onOpenChange(false) };
        if (method === 'delete') form.delete(url, options);
        else form.post(url, options);
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogTrigger asChild>{children}</DialogTrigger>
            <DialogContent className="sm:max-w-md">
                <form onSubmit={submit} className="space-y-5">
                    <DialogHeader>
                        <DialogTitle>{title}</DialogTitle>
                        <DialogDescription>{description}</DialogDescription>
                    </DialogHeader>

                    {needsPassword && (
                        <div className="space-y-2">
                            <Label htmlFor="confirm-password">{t('settings:two_factor.confirm_password')}</Label>
                            <Input
                                id="confirm-password"
                                type="password"
                                value={form.data.current_password}
                                onChange={(event) => form.setData('current_password', event.target.value)}
                                autoComplete="current-password"
                                required
                                autoFocus
                            />
                            <InputError message={form.errors.current_password} />
                        </div>
                    )}

                    <DialogFooter>
                        <DialogClose asChild>
                            <Button type="button" variant="outline">
                                {t('common:cancel')}
                            </Button>
                        </DialogClose>
                        <Button type="submit" variant={destructive ? 'destructive' : 'default'} disabled={form.processing}>
                            {form.processing && <LoaderCircle className="size-4 animate-spin" aria-hidden />}
                            {confirmLabel}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
