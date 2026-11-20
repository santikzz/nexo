import { z } from 'zod';
import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { AdminLayout } from '@/components/admin/admin-layout';
import { adminBreadcrumb } from '@/components/admin/admin-settings-layout';
import { type RoleOption } from '@/components/admin/role-badge';
import { RolePicker } from '@/components/admin/role-picker';
import { SchemaForm, toFormData } from '@/components/nebula/schema-form';
import type { FieldConfig } from '@/components/nebula/schema-form/types';
import type { BreadcrumbItem, SharedData } from '@/types';
import { currencyOptions } from '@/lib/money';
import { Save } from 'lucide-react';
import { Card, CardContent } from '@/components/ui/card';

interface Props {
    roles: RoleOption[];
}

const schema = z.object({
    name: z.string().min(2),
    email: z.string().email(),
    password: z.string().min(8),
    roles: z.array(z.string()),
    avatar: z.any().optional(),
    price_per_hour: z.number().min(0).optional(),
    currency: z.string().optional(),
});

export default function CreateUser({ roles }: Props) {

    const { errors } = usePage<SharedData>().props;
    const [loading, setLoading] = useState(false);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        adminBreadcrumb(),
        { title: t('dashboard:users'), href: '/dashboard/admin/users' },
        { title: t('users:create'), href: '/dashboard/users/create' },
    ];

    const fields: FieldConfig[] = [
        { name: 'name', component: 'input', label: t('common:name'), required: true },
        { name: 'email', component: 'input', type: 'email', label: t('common:email'), required: true },
        { name: 'password', component: 'password', label: t('auth:password'), required: true, showStrength: false },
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
        router.post('/dashboard/users', toFormData({ ...data, roles: data.roles.length ? data.roles : '' }), {
            onFinish: () => setLoading(false),
        });
    };

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('users:create')}>
            <Card className="max-w-2xl mx-auto w-full">
                <CardContent>
                    <SchemaForm
                        schema={schema}
                        fields={fields}
                        defaultValues={{ roles: [] }}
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
        </AdminLayout>
    );
}
