import { Link, router, usePage } from '@inertiajs/react';
import { Save, Unlink, Vault } from 'lucide-react';
import { useState } from 'react';
import { z } from 'zod';

import { AdminLayout } from '@/components/admin/admin-layout';
import { SchemaForm } from '@/components/nebula/schema-form';
import type { FieldConfig } from '@/components/nebula/schema-form/types';
import { RecoveryCodes, TwoFactorCard, type TwoFactorState } from '@/components/settings/two-factor-card';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import SettingsLayout, { settingsBreadcrumb } from '@/layouts/settings/layout';
import { hasPermission } from '@/lib/utils';
import { GoogleIcon } from '@/pages/auth/google-login-button';
import { type BreadcrumbItem, type SharedData } from '@/types';

const makeSchema = () =>
    z
        .object({
            current_password: z.string().min(1),
            password: z.string().min(8),
            password_confirmation: z.string().min(8),
        })
        .refine((data) => data.password === data.password_confirmation, {
            message: t('settings:security.mismatch'),
            path: ['password_confirmation'],
        });

type SecurityProps = SharedData & {
    google: { linked: boolean; only: boolean };
    twoFactor: TwoFactorState;
    // flashed once: after the first method goes on, or when the person shows or remakes them
    recoveryCodes: string[] | null;
};

export default function Security() {
    const schema = makeSchema();
    const { auth, errors, google, twoFactor, recoveryCodes } = usePage<SecurityProps>().props;
    const [loading, setLoading] = useState(false);
    const [unlinking, setUnlinking] = useState(false);
    const [formKey, setFormKey] = useState(0);
    const [dismissedCodes, setDismissedCodes] = useState<string[] | null>(null);

    const googleDescription = google.only
        ? 'settings:security.google_only_description'
        : google.linked
          ? 'settings:security.google_linked_description'
          : 'settings:security.google_description';

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        settingsBreadcrumb(),
        { title: t('settings:personal.security'), href: '/settings/security' },
    ];

    const fields: FieldConfig[] = [
        { name: 'current_password', component: 'password', label: t('settings:security.current'), required: true, colSpan: 2 },
        { name: 'password', component: 'password', label: t('settings:security.new'), required: true, showStrength: false },
        { name: 'password_confirmation', component: 'password', label: t('settings:security.confirm'), required: true },
    ];

    const onSubmit = (data: z.infer<ReturnType<typeof makeSchema>>) => {
        setLoading(true);
        router.put('/settings/password', data, {
            preserveScroll: true,
            onSuccess: () => setFormKey((key) => key + 1),
            onFinish: () => setLoading(false),
        });
    };

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('settings:personal.security')}>
            <SettingsLayout>
                {recoveryCodes && recoveryCodes !== dismissedCodes && <RecoveryCodes codes={recoveryCodes} onDone={() => setDismissedCodes(recoveryCodes)} />}

                <Card>
                    <CardHeader>
                        <CardTitle>{t('settings:security.password_title')}</CardTitle>
                        <CardDescription>{t('settings:security.password_description')}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <SchemaForm
                            key={formKey}
                            schema={schema}
                            fields={fields}
                            serverErrors={errors}
                            loading={loading}
                            onSubmit={onSubmit}
                            submitLabel={t('settings:security.save')}
                            submitIcon={Save}
                        />
                    </CardContent>
                </Card>

                <TwoFactorCard state={twoFactor} email={auth.user.email} />

                <Card>
                    <CardHeader className="flex flex-row items-start justify-between gap-4">
                        <div className="space-y-1.5">
                            <CardTitle>{t('settings:security.google_title')}</CardTitle>
                            <CardDescription>{t(googleDescription)}</CardDescription>
                        </div>
                        {!google.linked && (
                            <Button variant="outline" size="sm" asChild className="shrink-0">
                                {/* a full page visit: the server sends the browser on to google */}
                                <a href="/settings/google/link">
                                    <GoogleIcon />
                                    {t('settings:security.google_link')}
                                </a>
                            </Button>
                        )}
                        {google.linked && !google.only && (
                            <Button
                                variant="outline"
                                size="sm"
                                className="shrink-0"
                                disabled={unlinking}
                                onClick={() =>
                                    router.delete('/settings/google', {
                                        preserveScroll: true,
                                        onStart: () => setUnlinking(true),
                                        onFinish: () => setUnlinking(false),
                                    })
                                }
                            >
                                <Unlink className="size-4" />
                                {t('settings:security.google_unlink')}
                            </Button>
                        )}
                    </CardHeader>
                </Card>

                {hasPermission(auth.user, 'vault.use') && (
                    <Card>
                        <CardHeader className="flex flex-row items-start justify-between gap-4">
                            <div className="space-y-1.5">
                                <CardTitle>{t('settings:security.vault_title')}</CardTitle>
                                <CardDescription>{t('settings:security.vault_description')}</CardDescription>
                            </div>
                            <Button variant="outline" size="sm" asChild className="shrink-0">
                                <Link href="/dashboard/vault">
                                    <Vault className="size-4" />
                                    {t('settings:security.vault_open')}
                                </Link>
                            </Button>
                        </CardHeader>
                    </Card>
                )}
            </SettingsLayout>
        </AdminLayout>
    );
}
