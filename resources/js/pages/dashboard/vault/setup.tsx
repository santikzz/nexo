import { router, usePage } from '@inertiajs/react';
import { KeyRound, Vault } from 'lucide-react';
import { useState } from 'react';
import { z } from 'zod';

import { AdminLayout } from '@/components/admin/admin-layout';
import { SchemaForm } from '@/components/nebula/schema-form';
import type { FieldConfig } from '@/components/nebula/schema-form/types';
import type { BreadcrumbItem, SharedData } from '@/types';

const schema = z
    .object({
        passkey: z.string().min(8),
        passkey_confirmation: z.string(),
    })
    .refine((data) => data.passkey === data.passkey_confirmation, {
        path: ['passkey_confirmation'],
        message: t('vault:passkey_mismatch'),
    });

export default function VaultSetup() {
    const { errors } = usePage<SharedData>().props;
    const [loading, setLoading] = useState(false);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:vault'), href: '/dashboard/vault' },
    ];

    const fields: FieldConfig[] = [
        { name: 'passkey', component: 'password', label: t('vault:passkey'), required: true, showStrength: false, colSpan: 2 },
        { name: 'passkey_confirmation', component: 'password', label: t('vault:passkey_confirm'), required: true, colSpan: 2 },
    ];

    const onSubmit = (data: z.infer<typeof schema>) => {
        setLoading(true);
        router.post('/dashboard/vault/setup', data, { onFinish: () => setLoading(false) });
    };

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('vault:setup_title')}>
            <div className="mx-auto flex w-full max-w-md flex-1 flex-col justify-center">
                <div className="mb-6 flex flex-col items-center text-center">
                    <Vault className="mb-3 size-10 text-primary" />
                    <h1 className="text-xl font-semibold">{t('vault:setup_title')}</h1>
                    <p className="mt-1 text-sm text-muted-foreground">{t('vault:setup_description')}</p>
                </div>
                <SchemaForm
                    schema={schema}
                    fields={fields}
                    serverErrors={errors}
                    loading={loading}
                    onSubmit={onSubmit}
                    submitLabel={t('vault:create_passkey')}
                    submitIcon={KeyRound}
                    actionsClassName="justify-center"
                    before={<p className="text-center text-sm text-muted-foreground">{t('vault:setup_warning')}</p>}
                />
            </div>
        </AdminLayout>
    );
}
