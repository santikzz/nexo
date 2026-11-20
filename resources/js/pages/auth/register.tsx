import { RoleBadge } from '@/components/admin/role-badge';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { SchemaForm } from '@/components/nebula/schema-form';
import { Turnstile } from '@/components/nebula/turnstile';
import AuthLayout from '@/layouts/auth-layout';
import { login } from '@/routes';
import { type SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { Link2, Lock, Mail, User, UserPlus } from 'lucide-react';
import { useState } from 'react';
import { z } from 'zod';
import { GoogleLoginButton } from './google-login-button';

const schema = z
    .object({
        name: z
            .string()
            .min(3, 'Name must be at least 3 characters.')
            .max(30, 'Name must be at most 30 characters.')
            .regex(/^[a-zA-Z0-9_\-\s]+$/, 'Name contains invalid characters.'),
        email: z.email('Please enter a valid email address.'),
        password: z.string().min(8, 'Password must be at least 8 characters.'),
        password_confirmation: z.string().min(1, 'Please confirm your password.'),
    })
    .refine((data) => data.password === data.password_confirmation, {
        message: 'Passwords do not match.',
        path: ['password_confirmation'],
    });

interface Props {
    // null when the captcha is off (local dev, keys not set)
    turnstileSiteKey: string | null;
    // a link from an admin: the account skips the approval and gets this role
    invitation: { token: string; role: string; color: string | null } | null;
}

export default function Register({ turnstileSiteKey, invitation }: Props) {
    const { errors } = usePage<SharedData>().props;
    const [processing, setProcessing] = useState(false);
    const [turnstileToken, setTurnstileToken] = useState('');
    const [turnstileReset, setTurnstileReset] = useState(0);

    const handleSubmit = (data: z.infer<typeof schema>) => {
        router.post(
            '/register',
            { ...data, turnstile_token: turnstileToken, invite: invitation?.token ?? null },
            {
                onStart: () => setProcessing(true),
                // the captcha token was spent on this attempt; ask the widget for a new one
                onError: () => setTurnstileReset((count) => count + 1),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <AuthLayout
            title={t('auth:register_title')}
            description={t('auth:register_description')}
        >
            <Head title="Register" />

            <div className="flex flex-col gap-6">
                {invitation && (
                    <div className="flex items-start gap-3 rounded-md border px-3 py-2.5 text-sm">
                        <Link2 className="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden />
                        <div className="space-y-1">
                            <p className="flex flex-wrap items-center gap-1.5">
                                {t('auth:invited_as')}
                                <RoleBadge name={invitation.role} color={invitation.color} />
                            </p>
                            <p className="text-muted-foreground">{t('auth:invited_hint')}</p>
                        </div>
                    </div>
                )}

                <SchemaForm
                    schema={schema}
                    layout="stack"
                    defaultValues={{ name: '', email: '', password: '', password_confirmation: '' }}
                    serverErrors={errors as Record<string, string>}
                    loading={processing}
                    submitLabel={t('auth:register')}
                    submitIcon={UserPlus}
                    actionsClassName="[&>button]:w-full"
                    onSubmit={handleSubmit}
                    after={
                        turnstileSiteKey ? (
                            <div className="grid gap-2">
                                <Turnstile
                                    siteKey={turnstileSiteKey}
                                    action="register"
                                    onVerify={setTurnstileToken}
                                    onExpire={() => setTurnstileToken('')}
                                    resetKey={turnstileReset}
                                />
                                <InputError message={(errors as Record<string, string>).turnstile_token} />
                            </div>
                        ) : null
                    }
                    fields={[
                        {
                            name: 'name',
                            component: 'input',
                            label: t('auth:name'),
                            placeholder: t('auth:name'),
                            icon: User,
                            required: true,
                        },
                        {
                            name: 'email',
                            component: 'input',
                            type: 'email',
                            label: t('auth:email_address'),
                            placeholder: 'email@example.com',
                            icon: Mail,
                            required: true,
                        },
                        {
                            name: 'password',
                            component: 'password',
                            label: t('auth:password'),
                            icon: Lock,
                            showStrength: true,
                            required: true,
                        },
                        {
                            name: 'password_confirmation',
                            component: 'password',
                            label: t('auth:confirm_password'),
                            icon: Lock,
                            required: true,
                        },
                    ]}
                />

                {/* ponytail: google sign-up skips the invitation, wire the token through the oauth state if asked */}
                {!invitation && <GoogleLoginButton className="w-full" label={t('auth:register_with_google')} />}

                <div className="text-center text-sm text-muted-foreground">
                    {t('auth:already_have_account')}{' '}
                    <TextLink href={login()}>{t('auth:login')}</TextLink>
                </div>
            </div>
        </AuthLayout>
    );
}
