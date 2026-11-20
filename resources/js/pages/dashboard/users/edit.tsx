import { z } from 'zod';
import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { AdminLayout } from '@/components/admin/admin-layout';
import { adminBreadcrumb } from '@/components/admin/admin-settings-layout';
import { type RoleOption } from '@/components/admin/role-badge';
import { RolePicker } from '@/components/admin/role-picker';
import { fileFieldValue, SchemaForm, toFormData } from '@/components/nebula/schema-form';
import type { FieldConfig } from '@/components/nebula/schema-form/types';
import type { BreadcrumbItem, SharedData } from '@/types';
import { currencyOptions } from '@/lib/money';
import { Save } from 'lucide-react';
import { Card, CardContent } from '@/components/ui/card';
import { FeaturePermissionsCard } from '@/components/admin/feature-permissions-card';

interface UserData {
    id: number;
    uuid: string;
    name: string;
    email: string;
    avatar?: string | null;
    roles: string[];
    price_per_hour?: number | null;
    currency?: string | null;
    custom_permissions?: string[] | null;
    role_permissions: string[];
}

interface Props {
    user: UserData;
    roles: RoleOption[];
    permissionCatalog: string[];
}

// password optional on edit: blank leaves it unchanged
const schema = z.object({
    name: z.string().min(2),
    email: z.string().email(),
    password: z.string().min(8).optional().or(z.literal('')),
    roles: z.array(z.string()),
    avatar: z.any().optional(),
    price_per_hour: z.number().min(0).optional(),
    currency: z.string().optional(),
});

export default function EditUser({ user, roles, permissionCatalog }: Props) {
    
    const { errors } = usePage<SharedData>().props;
    const [loading, setLoading] = useState(false);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        adminBreadcrumb(),
        { title: t('dashboard:users'), href: '/dashboard/admin/users' },
        { title: user.name, href: `/dashboard/users/${user.uuid}/edit` },
    ];

    const fields: FieldConfig[] = [
        { name: 'name', component: 'input', label: t('common:name'), required: true },
        { name: 'email', component: 'input', type: 'email', label: t('common:email'), required: true },
        { name: 'password', component: 'password', label: t('auth:password'), showStrength: false },
        {
            name: 'roles',
            component: 'custom',
            label: t('admin:roles.title'),
            description: t('admin:roles.picker_hint'),
            colSpan: 2,
            render: (field) => <RolePicker roles={roles} value={field.value ?? []} onChange={field.onChange} />,
        },
        { name: 'price_per_hour', component: 'input', type: 'number', label: t('users:price_per_hour'), min: 0, step: 0.01 },
        { name: 'currency', component: 'select', label: t('users:currency'), options: currencyOptions() },
        { name: 'avatar', component: 'file', label: t('users:avatar'), accept: 'image/*', maxSizeMb: 5, colSpan: 2 },
    ];

    const onSubmit = (data: z.infer<typeof schema>) => {
        setLoading(true);
        // an empty list still has to reach the server as "no roles"
        router.post(`/dashboard/users/${user.uuid}`, toFormData({ ...data, avatar: fileFieldValue(data.avatar), roles: data.roles.length ? data.roles : '' }), {
            onFinish: () => setLoading(false),
        });
    };

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={user.name}>
            <div className="mx-auto w-full max-w-2xl space-y-6">
            <Card>
                <CardContent>
                    <SchemaForm
                        schema={schema}
                        fields={fields}
                        defaultValues={{
                            name: user.name,
                            email: user.email,
                            password: '',
                            roles: user.roles,
                            avatar: user.avatar ?? undefined,
                            price_per_hour: user.price_per_hour ?? undefined,
                            currency: user.currency ?? '',
                        }}
                        serverErrors={errors}
                        loading={loading}
                        onSubmit={onSubmit}
                        submitLabel={t('common:save')}
                        submitIcon={Save}
                        onCancel={() => router.get('/dashboard/admin/users')}
                        cancelLabel={t('common:cancel')}
                    />
                </CardContent>
            </Card>

            {!user.roles.includes('admin') && (
                <FeaturePermissionsCard
                    userUuid={user.uuid}
                    value={user.custom_permissions ?? null}
                    catalog={permissionCatalog}
                    defaults={user.role_permissions}
                />
            )}
            </div>
        </AdminLayout>
    );
}
