import { Link, router, usePage } from '@inertiajs/react';
import { AdminLayout } from '@/components/admin/admin-layout';
import { adminBreadcrumb } from '@/components/admin/admin-settings-layout';
import { RoleBadge, type RoleOption } from '@/components/admin/role-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { UserAvatar } from '@/components/nebula/user-avatar';
import { UserDeleteDialog } from '@/components/admin/user-delete-dialog';
import { ConfirmDeleteSimpleDialog } from '@/components/nebula/confirm-delete-simple';
import type { BreadcrumbItem, SharedData } from '@/types';
import { formatMoney } from '@/lib/money';
import { format, formatDistanceToNowStrict } from 'date-fns';
import { KeyRound, ShieldOff, SquarePen, Trash2 } from 'lucide-react';
import { useState } from 'react';

interface UserData {
    id: number;
    uuid: string;
    name: string;
    email: string;
    avatar?: string | null;
    roles: string[];
    price_per_hour?: number | null;
    currency?: string | null;
    email_verified_at?: string | null;
    last_active_at?: string | null;
    two_factor_enabled: boolean;
    created_at: string;
}

interface Props {
    user: UserData;
    roles: RoleOption[];
    people: { id: number; name: string }[];
}

export default function ShowUser({ user, roles, people }: Props) {
    const colorOf = (name: string) => roles.find((role) => role.name === name)?.color;
    const [sendingReset, setSendingReset] = useState(false);
    const isSelf = usePage<SharedData>().props.auth.user.id === user.id;

    const sendResetLink = () => {
        router.post(`/dashboard/users/${user.uuid}/password-reset`, {}, {
            preserveScroll: true,
            onStart: () => setSendingReset(true),
            onFinish: () => setSendingReset(false),
        });
    };

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        adminBreadcrumb(),
        { title: t('dashboard:users'), href: '/dashboard/admin/users' },
        { title: user.name, href: `/dashboard/users/${user.uuid}` },
    ];

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={user.name}>
            <div className="mx-auto w-full max-w-2xl space-y-6">
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <CardTitle>{t('users:details')}</CardTitle>
                        <div className="flex flex-wrap justify-end gap-2">
                            <Link href={`/dashboard/users/${user.uuid}/edit`}>
                                <Button variant="outline" size="sm">
                                    <SquarePen className="size-4" />
                                    {t('common:edit')}
                                </Button>
                            </Link>
                            <Button variant="outline" size="sm" onClick={sendResetLink} disabled={sendingReset}>
                                <KeyRound className="size-4" />
                                {t('users:reset_password')}
                            </Button>
                            {!isSelf && user.two_factor_enabled && (
                                <ConfirmDeleteSimpleDialog
                                    title={t('users:reset_two_factor_title', { name: user.name })}
                                    description={t('users:reset_two_factor_description')}
                                    onConfirm={() => router.post(`/dashboard/users/${user.uuid}/two-factor-reset`, {}, { preserveScroll: true })}
                                >
                                    <Button variant="outline" size="sm">
                                        <ShieldOff className="size-4" />
                                        {t('users:reset_two_factor')}
                                    </Button>
                                </ConfirmDeleteSimpleDialog>
                            )}
                            <UserDeleteDialog user={user} people={people} onDeleted={() => router.get('/dashboard/admin/users')}>
                                <Button variant="destructive" size="sm">
                                    <Trash2 className="size-4" />
                                    {t('common:delete')}
                                </Button>
                            </UserDeleteDialog>
                        </div>
                    </CardHeader>
                    <CardContent className="space-y-6">
                        <div className="flex items-center gap-4">
                            <UserAvatar user={{ name: user.name, avatar: user.avatar ?? undefined }} className="size-16" />
                            <div>
                                <p className="text-lg font-medium">{user.name}</p>
                                <p className="text-muted-foreground">{user.email}</p>
                            </div>
                        </div>

                        <dl className="grid grid-cols-2 gap-4 text-sm">
                            <div>
                                <dt className="text-muted-foreground">{t('common:role')}</dt>
                                <dd className="mt-1">
                                    {user.roles.length > 0 ? (
                                        <span className="flex flex-wrap gap-1">
                                            {user.roles.map((role) => (
                                                <RoleBadge key={role} name={role} color={colorOf(role)} />
                                            ))}
                                        </span>
                                    ) : (
                                        <span className="text-muted-foreground">{t('admin:roles.none')}</span>
                                    )}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">{t('users:email_verified')}</dt>
                                <dd className="mt-1">
                                    {user.email_verified_at ? (
                                        <Badge variant="outline" className="border-success text-emerald-600">
                                            {t('users:verified')}
                                        </Badge>
                                    ) : (
                                        <Badge variant="outline" className="text-muted-foreground">
                                            {t('users:unverified')}
                                        </Badge>
                                    )}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">{t('dashboard:joined')}</dt>
                                <dd className="mt-1">{format(new Date(user.created_at), 'PPP')}</dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">{t('users:last_active')}</dt>
                                <dd className="mt-1">
                                    {user.last_active_at
                                        ? formatDistanceToNowStrict(new Date(user.last_active_at), { addSuffix: true })
                                        : t('users:never_active')}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">{t('users:price_per_hour')}</dt>
                                <dd className="mt-1">
                                    {user.price_per_hour != null ? formatMoney(user.price_per_hour, user.currency ?? 'USD') : '.'}
                                </dd>
                            </div>
                        </dl>
                    </CardContent>
                </Card>
            </div>
        </AdminLayout>
    );
}
