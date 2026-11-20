import TextLink from '@/components/text-link';
import { SchemaForm } from '@/components/nebula/schema-form';
import AuthLayout from '@/layouts/auth-layout';
import { login } from '@/routes';
import { type SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { Mail, Send } from 'lucide-react';
import { useState } from 'react';
import { z } from 'zod';

const schema = z.object({
    email: z.email('Please enter a valid email address.').max(255),
});

export default function ForgotPassword() {
    const { flash, errors } = usePage<SharedData>().props;
    const [processing, setProcessing] = useState(false);

    const handleSubmit = (data: z.infer<typeof schema>) => {
        router.post('/forgot-password', data, {
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
        });
    };

    return (
        <AuthLayout
            title={t('auth:forgot_password_title')}
            description={t('auth:forgot_password_description')}
        >
            <Head title={t('auth:forgot_password_title')} />

            <div className="flex flex-col gap-6">
                {flash?.success && (
                    <div role="status" className="rounded-md border border-success px-4 py-3 text-center text-sm font-medium text-success">
                        {t(flash.success)}
                    </div>
                )}

                <SchemaForm
                    schema={schema}
                    layout="stack"
                    defaultValues={{ email: '' }}
                    serverErrors={errors as Record<string, string>}
                    loading={processing}
                    submitLabel={t('auth:send_reset_link')}
                    submitIcon={Send}
                    actionsClassName="[&>button]:w-full"
                    onSubmit={handleSubmit}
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
                    ]}
                />

                <div className="text-center text-sm text-muted-foreground">
                    <TextLink href={login()}>{t('auth:back_to_login')}</TextLink>
                </div>
            </div>
        </AuthLayout>
    );
}
