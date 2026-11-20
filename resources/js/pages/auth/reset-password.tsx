import TextLink from '@/components/text-link';
import { SchemaForm } from '@/components/nebula/schema-form';
import AuthLayout from '@/layouts/auth-layout';
import { login } from '@/routes';
import { type SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { KeyRound, Lock } from 'lucide-react';
import { useState } from 'react';
import { z } from 'zod';

const schema = z
    .object({
        password: z.string().min(8, 'Password must be at least 8 characters.'),
        password_confirmation: z.string().min(1, 'Please confirm your password.'),
    })
    .refine((data) => data.password === data.password_confirmation, {
        message: 'Passwords do not match.',
        path: ['password_confirmation'],
    });

export default function ResetPassword({ token, email }: { token: string; email: string }) {
    const { flash, errors } = usePage<SharedData>().props;
    const [processing, setProcessing] = useState(false);

    const handleSubmit = (data: z.infer<typeof schema>) => {
        router.post(
            '/reset-password',
            { ...data, token, email },
            {
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <AuthLayout
            title={t('auth:reset_password_title')}
            description={t('auth:reset_password_description', { email })}
        >
            <Head title={t('auth:reset_password_title')} />

            <div className="flex flex-col gap-6">
                {flash?.error && (
                    <div role="alert" className="rounded-md border border-destructive px-4 py-3 text-sm text-destructive">
                        {t(flash.error)}{' '}
                        <TextLink href="/forgot-password" className="text-destructive">
                            {t('auth:request_new_link')}
                        </TextLink>
                    </div>
                )}

                <SchemaForm
                    schema={schema}
                    layout="stack"
                    defaultValues={{ password: '', password_confirmation: '' }}
                    serverErrors={errors as Record<string, string>}
                    loading={processing}
                    submitLabel={t('auth:reset_password')}
                    submitIcon={KeyRound}
                    actionsClassName="[&>button]:w-full"
                    onSubmit={handleSubmit}
                    fields={[
                        {
                            name: 'password',
                            component: 'password',
                            label: t('auth:new_password'),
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

                <div className="text-center text-sm text-muted-foreground">
                    <TextLink href={login()}>{t('auth:back_to_login')}</TextLink>
                </div>
            </div>
        </AuthLayout>
    );
}
