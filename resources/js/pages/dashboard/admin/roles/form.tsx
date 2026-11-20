import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Building2, Save, Users } from 'lucide-react';
import type { FormEvent } from 'react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { AdminSettingsLayout, adminBreadcrumb } from '@/components/admin/admin-settings-layout';
import { PermissionChecklist } from '@/components/admin/permission-editor';
import { RoleBadge, roleLabel } from '@/components/admin/role-badge';
import { ColorSwatches } from '@/components/color-swatches';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';
import type { RoleData } from './index';

interface Props {
    role?: RoleData;
    // client: the feature permissions a client role may hold
    catalog: { features: string[]; client: string[]; admin: string[]; project: string[] };
    // what the current user may hand out; the rest shows locked
    grantable: { features: string[]; project: string[] };
}

interface FormData {
    name: string;
    color: string | null;
    is_client: boolean;
    feature_permissions: string[];
    project_permissions: string[];
}

export default function RoleForm({ role, catalog, grantable }: Props) {
    const isEdit = !!role;
    const builtIn = role?.is_built_in ?? false;

    const form = useForm<FormData>({
        name: role?.name ?? '',
        color: role?.color ?? null,
        is_client: role?.is_client ?? false,
        feature_permissions: role?.feature_permissions ?? [],
        project_permissions: role?.project_permissions ?? [],
    });
    const { data, setData, errors, processing } = form;

    const title = isEdit ? roleLabel(role!.name) : t('admin:roles.create');
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        adminBreadcrumb(),
        { title: t('admin:tabs.roles'), href: '/dashboard/admin/roles' },
        { title, href: isEdit ? `/dashboard/admin/roles/${role!.id}/edit` : '/dashboard/admin/roles/create' },
    ];

    const toggle = (key: 'feature_permissions' | 'project_permissions') => (permission: string, checked: boolean) =>
        setData(key, checked ? [...data[key], permission] : data[key].filter((value) => value !== permission));

    // a client role can never open the administration or use the api: switching to client drops them
    const setKind = (client: boolean) => {
        setData((current) => ({
            ...current,
            is_client: client,
            feature_permissions: client ? current.feature_permissions.filter((permission) => catalog.client.includes(permission)) : current.feature_permissions,
        }));
    };

    const notYours = (pool: string[]) => (permission: string) => !pool.includes(permission);
    const notYoursHint = () => t('admin:roles.not_yours');

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (isEdit) {
            form.put(`/dashboard/admin/roles/${role!.id}`);
            return;
        }
        form.post('/dashboard/admin/roles');
    };

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={title}>
            <AdminSettingsLayout activeTab="roles">
                <form onSubmit={submit} className="max-w-3xl space-y-6">
                    <div className="flex items-center gap-2">
                        <Button variant="ghost" size="sm" asChild>
                            <Link href="/dashboard/admin/roles" aria-label={t('common:back')}>
                                <ArrowLeft className="size-4" />
                            </Link>
                        </Button>
                        <h2 className="text-lg font-semibold">{title}</h2>
                        {(data.name || isEdit) && <RoleBadge name={data.name || role!.name} color={data.color} />}
                    </div>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('admin:roles.details')}</CardTitle>
                            <CardDescription>{builtIn ? t('admin:roles.built_in_hint') : t('admin:roles.details_hint')}</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-6">
                            <div className="space-y-2">
                                <Label htmlFor="role-name">{t('common:name')}</Label>
                                <Input
                                    id="role-name"
                                    value={builtIn ? roleLabel(data.name) : data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    disabled={builtIn}
                                    maxLength={40}
                                    placeholder={t('admin:roles.name_placeholder')}
                                    className="max-w-sm"
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="space-y-2">
                                <Label>{t('admin:roles.color')}</Label>
                                <ColorSwatches value={data.color} onChange={(color) => setData('color', color)} label={t('admin:roles.color')} />
                                <InputError message={errors.color} />
                            </div>

                            <div className="space-y-2">
                                <Label>{t('admin:roles.kind')}</Label>
                                <div className="grid gap-2 sm:grid-cols-2" role="radiogroup" aria-label={t('admin:roles.kind')}>
                                    <KindOption
                                        icon={Users}
                                        title={t('admin:roles.kind_team')}
                                        hint={t('admin:roles.kind_team_hint')}
                                        selected={!data.is_client}
                                        disabled={builtIn}
                                        onSelect={() => setKind(false)}
                                    />
                                    <KindOption
                                        icon={Building2}
                                        title={t('admin:roles.kind_client')}
                                        hint={t('admin:roles.kind_client_hint')}
                                        selected={data.is_client}
                                        disabled={builtIn}
                                        onSelect={() => setKind(true)}
                                    />
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('admin:roles.section_features')}</CardTitle>
                            <CardDescription>{t('admin:roles.section_features_hint')}</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <PermissionChecklist
                                catalog={catalog.features}
                                value={data.feature_permissions}
                                onToggle={toggle('feature_permissions')}
                                isLocked={(permission) => (data.is_client && !catalog.client.includes(permission)) || notYours(grantable.features)(permission)}
                                lockedHint={(permission) => (data.is_client && !catalog.client.includes(permission) ? t('admin:roles.not_for_clients') : t('admin:roles.not_yours'))}
                            />
                            <InputError message={errors.feature_permissions} className="mt-3" />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('admin:roles.section_admin')}</CardTitle>
                            <CardDescription>{data.is_client ? t('admin:roles.section_admin_client') : t('admin:roles.section_admin_hint')}</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <PermissionChecklist
                                catalog={catalog.admin}
                                value={data.feature_permissions}
                                onToggle={toggle('feature_permissions')}
                                isLocked={(permission) => data.is_client || notYours(grantable.features)(permission)}
                                lockedHint={() => (data.is_client ? null : t('admin:roles.not_yours'))}
                            />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('admin:roles.section_project')}</CardTitle>
                            <CardDescription>{t('admin:roles.section_project_hint')}</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <PermissionChecklist
                                catalog={catalog.project}
                                value={data.project_permissions}
                                onToggle={toggle('project_permissions')}
                                isLocked={notYours(grantable.project)}
                                lockedHint={notYoursHint}
                            />
                        </CardContent>
                    </Card>

                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="outline" asChild>
                            <Link href="/dashboard/admin/roles">{t('common:cancel')}</Link>
                        </Button>
                        <Button type="submit" disabled={processing}>
                            <Save className="size-4" />
                            {t('common:save')}
                        </Button>
                    </div>
                </form>
            </AdminSettingsLayout>
        </AdminLayout>
    );
}

interface KindOptionProps {
    icon: typeof Users;
    title: string;
    hint: string;
    selected: boolean;
    disabled: boolean;
    onSelect: () => void;
}

function KindOption({ icon: Icon, title, hint, selected, disabled, onSelect }: KindOptionProps) {
    return (
        <button
            type="button"
            role="radio"
            aria-checked={selected}
            disabled={disabled}
            onClick={onSelect}
            className={cn(
                'flex items-start gap-3 rounded-md border p-3 text-left transition-colors',
                selected ? 'border-primary bg-accent' : 'hover:bg-accent',
                disabled && 'cursor-not-allowed',
                disabled && !selected && 'text-muted-foreground hover:bg-transparent',
            )}
        >
            <Icon className={cn('mt-0.5 size-4 shrink-0', selected ? 'text-primary' : 'text-muted-foreground')} aria-hidden />
            <span className="space-y-0.5">
                <span className="block text-sm font-medium">{title}</span>
                <span className="block text-xs text-muted-foreground">{hint}</span>
            </span>
        </button>
    );
}
