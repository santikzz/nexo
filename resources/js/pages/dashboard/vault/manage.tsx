import { router, usePage } from '@inertiajs/react';
import { Save } from 'lucide-react';
import { useState } from 'react';
import { z } from 'zod';

import { AdminLayout } from '@/components/admin/admin-layout';
import { SchemaForm } from '@/components/nebula/schema-form';
import type { FieldConfig } from '@/components/nebula/schema-form/types';
import { Card, CardContent } from '@/components/ui/card';
import { VaultPeopleField, type VaultPerson, type VaultTeam } from '@/components/vault/vault-people-field';
import type { BreadcrumbItem, SharedData } from '@/types';

interface VaultData {
    uuid: string;
    name: string;
    description?: string | null;
    user_ids: number[];
}

interface Props {
    vault?: VaultData;
    assignableUsers: VaultPerson[];
    projectTeams: VaultTeam[];
}

const schema = z.object({
    name: z.string().min(2),
    description: z.string().optional().or(z.literal('')),
    user_ids: z.array(z.number()).optional(),
});

export default function ManageVault({ vault, assignableUsers, projectTeams }: Props) {
    const { errors } = usePage<SharedData>().props;
    const [loading, setLoading] = useState(false);

    const isEdit = !!vault;
    const title = isEdit ? vault!.name : t('vault:create');

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:vault'), href: '/dashboard/vault' },
        { title, href: isEdit ? `/dashboard/vault/${vault!.uuid}/edit` : '/dashboard/vault/create' },
    ];

    const fields: FieldConfig[] = [
        { name: 'name', component: 'input', label: t('common:name'), required: true, colSpan: 2 },
        { name: 'description', component: 'textarea', label: t('vault:description'), rows: 3, colSpan: 2 },
        {
            name: 'user_ids',
            component: 'custom',
            label: t('vault:members'),
            description: t('vault:members_privacy'),
            colSpan: 2,
            render: (field) => (
                <VaultPeopleField
                    people={assignableUsers}
                    teams={projectTeams}
                    value={field.value ?? []}
                    onChange={field.onChange}
                    initial={vault?.user_ids ?? []}
                />
            ),
        },
    ];

    const onSubmit = (data: z.infer<typeof schema>) => {
        setLoading(true);
        const onFinish = () => setLoading(false);

        if (isEdit) {
            router.put(`/dashboard/vault/${vault!.uuid}`, data, { onFinish });
            return;
        }

        router.post('/dashboard/vault', data, { onFinish });
    };

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={title}>
            <div className="mx-auto w-full max-w-2xl space-y-6">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">
                        {isEdit ? t('vault:edit_vault') : t('vault:create_vault')}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {isEdit ? t('vault:edit_vault_hint') : t('vault:create_vault_hint')}
                    </p>
                </div>
                <Card>
                    <CardContent>
                    <SchemaForm
                        schema={schema}
                        fields={fields}
                        defaultValues={
                            isEdit
                                ? {
                                      name: vault!.name,
                                      description: vault!.description ?? '',
                                      user_ids: vault!.user_ids ?? [],
                                  }
                                : { user_ids: [] }
                        }
                        serverErrors={errors}
                        loading={loading}
                        onSubmit={onSubmit}
                        submitLabel={t('common:save')}
                        submitIcon={Save}
                        onCancel={() => router.get('/dashboard/vault')}
                        cancelLabel={t('common:cancel')}
                        />
                    </CardContent>
                </Card>
            </div>
        </AdminLayout>
    );
}
