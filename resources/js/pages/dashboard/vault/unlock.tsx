import { Link, useForm } from '@inertiajs/react';
import { LockOpen, Vault } from 'lucide-react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { ButtonLoader } from '@/components/nebula/button-loader';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { BreadcrumbItem } from '@/types';

export default function VaultUnlock() {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:vault'), href: '/dashboard/vault' },
    ];

    const { data, setData, post, processing, errors } = useForm({ passkey: '' });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/dashboard/vault/unlock');
    };

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('vault:unlock_title')}>
            <div className="mx-auto flex w-full max-w-md flex-1 flex-col justify-center">
                <div className="mb-6 flex flex-col items-center text-center">
                    <Vault className="mb-3 size-10 text-primary" />
                    <h1 className="text-xl font-semibold">{t('vault:unlock_title')}</h1>
                    <p className="mt-1 text-sm text-muted-foreground">{t('vault:unlock_description')}</p>
                </div>

                <form onSubmit={submit} className="space-y-4">
                    <div className="space-y-2">
                        <Label htmlFor="passkey">{t('vault:passkey')}</Label>
                        <Input
                            id="passkey"
                            type="password"
                            autoComplete="current-password"
                            autoFocus
                            value={data.passkey}
                            onChange={(e) => setData('passkey', e.target.value)}
                        />
                        {errors.passkey && <p className="text-sm text-destructive">{t(errors.passkey)}</p>}
                    </div>
                    <ButtonLoader type="submit" loading={processing} icon={LockOpen} className="w-full">
                        {t('vault:unlock')}
                    </ButtonLoader>
                    <Link
                        href="/dashboard/vault/recover"
                        className="block text-center text-sm text-muted-foreground hover:text-foreground"
                    >
                        {t('vault:forgot_passkey')}
                    </Link>
                </form>
            </div>
        </AdminLayout>
    );
}
