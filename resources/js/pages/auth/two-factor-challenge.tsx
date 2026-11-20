import { Head, router, useForm, usePage } from '@inertiajs/react';
import { usePasskeyVerify } from '@laravel/passkeys/react';
import { REGEXP_ONLY_DIGITS } from 'input-otp';
import { Fingerprint, LoaderCircle } from 'lucide-react';
import { useState, type FormEvent } from 'react';

import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { InputOTP, InputOTPGroup, InputOTPSlot } from '@/components/ui/input-otp';
import AuthLayout from '@/layouts/auth-layout';
import { type SharedData } from '@/types';

type Method = 'totp' | 'email' | 'passkey' | 'recovery';

type Props = SharedData & {
    // the methods the person turned on, in the order the server lists them
    methods: Exclude<Method, 'recovery'>[];
    hasRecoveryCodes: boolean;
    email: string;
    emailSent: boolean;
};

const PASSKEY_ROUTES = { options: '/two-factor-challenge/passkey/options', submit: '/two-factor-challenge/passkey' };

// the second step of a login: one method at a time, the others one click away
export default function TwoFactorChallenge() {
    const { methods, hasRecoveryCodes, email, emailSent, flash } = usePage<Props>().props;
    const [method, setMethod] = useState<Method>(methods[0]);
    const form = useForm({ method: methods[0] as Method, code: '' });

    const choose = (next: Method) => {
        setMethod(next);
        form.setData({ method: next, code: '' });
        form.clearErrors();
    };

    // the last digit submits at once; the state is not updated yet, so the code travels through transform
    const submit = (code = form.data.code) => {
        form.transform((data) => ({ ...data, code }));
        form.post('/two-factor-challenge', { onError: () => form.setData('code', '') });
    };

    const onSubmit = (event: FormEvent) => {
        event.preventDefault();
        submit();
    };

    const others = [...methods, ...(hasRecoveryCodes ? (['recovery'] as const) : [])].filter((item) => item !== method);
    const error = form.errors.code ? t(form.errors.code, { defaultValue: form.errors.code }) : undefined;

    return (
        <AuthLayout title={t('auth:two_factor.title')} description={t('auth:two_factor.description')}>
            <Head title={t('auth:two_factor.title')} />

            <div className="flex flex-col gap-6">
                {flash?.error && (
                    <div className="rounded-md border border-destructive px-4 py-3 text-sm text-destructive">{t(flash.error, { defaultValue: flash.error })}</div>
                )}
                {flash?.success && (
                    <div className="rounded-md border border-success px-4 py-3 text-center text-sm font-medium text-success">{t(flash.success, { defaultValue: flash.success })}</div>
                )}

                {method === 'passkey' ? (
                    <PasskeyStep />
                ) : (
                    <form onSubmit={onSubmit} className="flex flex-col gap-5">
                        <p className="text-sm text-muted-foreground">
                            {method === 'totp' && t('auth:two_factor.totp_hint')}
                            {method === 'email' && t(emailSent ? 'auth:two_factor.email_hint' : 'auth:two_factor.email_hint_unsent', { email })}
                            {method === 'recovery' && t('auth:two_factor.recovery_hint')}
                        </p>

                        {method === 'recovery' ? (
                            <Input
                                value={form.data.code}
                                onChange={(event) => form.setData('code', event.target.value)}
                                placeholder="xxxxxxxxxx-xxxxxxxxxx"
                                autoComplete="off"
                                autoFocus
                                maxLength={64}
                                aria-label={t('auth:two_factor.method_recovery')}
                                aria-invalid={Boolean(error)}
                                className="font-mono"
                            />
                        ) : (
                            <InputOTP
                                maxLength={6}
                                pattern={REGEXP_ONLY_DIGITS}
                                value={form.data.code}
                                onChange={(code) => form.setData('code', code)}
                                onComplete={(code: string) => submit(code)}
                                autoFocus
                                // w-fit: the hidden input of input-otp is 40px wider than its container
                                containerClassName="mx-auto w-fit"
                                aria-label={t('auth:two_factor.verify')}
                                aria-invalid={Boolean(error)}
                                disabled={form.processing}
                            >
                                <InputOTPGroup>
                                    {[0, 1, 2, 3, 4, 5].map((index) => (
                                        <InputOTPSlot key={index} index={index} className="h-11 w-11 text-base" />
                                    ))}
                                </InputOTPGroup>
                            </InputOTP>
                        )}

                        <InputError message={error} className="text-center" />

                        <Button type="submit" className="w-full" disabled={form.processing || form.data.code.length === 0}>
                            {form.processing && <LoaderCircle className="size-4 animate-spin" aria-hidden />}
                            {t('auth:two_factor.verify')}
                        </Button>

                        {method === 'email' && (
                            <div className="text-center text-sm">
                                <TextLink href="/two-factor-challenge/email" method="post" as="button" type="button">
                                    {t(emailSent ? 'auth:two_factor.email_resend' : 'auth:two_factor.email_send')}
                                </TextLink>
                            </div>
                        )}
                    </form>
                )}

                {others.length > 0 && (
                    <div className="border-t pt-4 text-sm">
                        <p className="text-muted-foreground">{t('auth:two_factor.other_methods')}</p>
                        <ul className="mt-1 flex flex-wrap gap-x-4 gap-y-1">
                            {others.map((item) => (
                                <li key={item}>
                                    <button type="button" onClick={() => choose(item)} className="text-primary underline-offset-4 hover:underline">
                                        {t(`auth:two_factor.method_${item}`)}
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}

                <div className="text-center text-sm text-muted-foreground">
                    <TextLink href="/login">{t('auth:two_factor.back')}</TextLink>
                </div>
            </div>
        </AuthLayout>
    );
}

function PasskeyStep() {
    const { verify, isLoading, error, isSupported } = usePasskeyVerify({
        routes: PASSKEY_ROUTES,
        onSuccess: (response) => router.visit(response.redirect ?? '/dashboard'),
    });

    if (!isSupported) {
        return <p className="text-sm text-muted-foreground">{t('auth:two_factor.passkey_unsupported')}</p>;
    }

    return (
        <div className="flex flex-col gap-5">
            <p className="text-sm text-muted-foreground">{t('auth:two_factor.passkey_hint')}</p>
            <Button type="button" className="w-full" onClick={() => void verify()} disabled={isLoading}>
                {isLoading ? <LoaderCircle className="size-4 animate-spin" aria-hidden /> : <Fingerprint className="size-4" aria-hidden />}
                {t('auth:two_factor.passkey_button')}
            </Button>
            <InputError message={error ?? undefined} className="text-center" />
        </div>
    );
}
