import TextLink from '@/components/text-link';
import { SchemaForm } from '@/components/nebula/schema-form';
import AuthLayout from '@/layouts/auth-layout';
import { register } from '@/routes';
import { type SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { LogIn, Lock, Mail } from 'lucide-react';
import { useState } from 'react';
import { z } from 'zod';
import { GoogleLoginButton } from './google-login-button';

const schema = z.object({
    email: z.email('Please enter a valid email address.'),
    password: z.string().min(1, 'Password is required.'),
});

export default function Login({ status }: { status?: string }) {
    const { flash, errors } = usePage<SharedData>().props;
    const [processing, setProcessing] = useState(false);

    const handleSubmit = (data: z.infer<typeof schema>) => {
        router.post('/login', data, {
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
        });
    };

    return (
        <AuthLayout
            title={t('auth:login_title')}
            description={t('auth:login_description')}
        >
            <Head title="Log in" />

            <div className="flex flex-col gap-6">
                {flash?.error && (
                    <div className="rounded-md border border-danger bg-card px-4 py-3 text-sm text-destructive">
                        {flash.error}
                    </div>
                )}

                {flash?.success && (
                    <div className="rounded-md border border-success bg-card px-4 py-3 text-center text-sm font-medium text-success">
                        {t(flash.success)}
                    </div>
                )}

                {status && (
                    <div className="rounded-md border border-success bg-card px-4 py-3 text-center text-sm font-medium text-success">
                        {status}
                    </div>
                )}

                <SchemaForm
                    schema={schema}
                    layout="stack"
                    defaultValues={{ email: '', password: '' }}
                    serverErrors={errors as Record<string, string>}
                    loading={processing}
                    submitLabel={t('auth:login')}
                    submitIcon={LogIn}
                    actionsClassName="[&>button]:w-full"
                    onSubmit={handleSubmit}
                    after={
                        <div className="text-right text-sm">
                            <TextLink href="/forgot-password">{t('auth:forgot_password')}</TextLink>
                        </div>
                    }
                    fields={[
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
                            required: true,
                        },
                    ]}
                />

                <GoogleLoginButton className="w-full" />

                <div className="text-center text-sm text-muted-foreground">
                    {t('auth:dont_have_account')}{' '}
                    <TextLink href={register()}>{t('auth:sign_up')}</TextLink>
                </div>
            </div>
        </AuthLayout>
    );
}
