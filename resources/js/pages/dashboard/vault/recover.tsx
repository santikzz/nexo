import { useForm } from '@inertiajs/react';
import { LifeBuoy } from 'lucide-react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { ButtonLoader } from '@/components/nebula/button-loader';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { BreadcrumbItem } from '@/types';

export default function VaultRecover() {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:vault'), href: '/dashboard/vault' },
    ];

    const { data, setData, post, processing, errors } = useForm({
        recovery_code: '',
        passkey: '',
        passkey_confirmation: '',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/dashboard/vault/recover');
    };

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('vault:recover_title')}>
            <div className="mx-auto flex w-full max-w-md flex-1 flex-col justify-center">
                <div className="mb-6 flex flex-col items-center text-center">
                    <LifeBuoy className="mb-3 size-10 text-primary" />
                    <h1 className="text-xl font-semibold">{t('vault:recover_title')}</h1>
                    <p className="mt-1 text-sm text-muted-foreground">{t('vault:recover_description')}</p>
                </div>

                <form onSubmit={submit} className="space-y-4">
                    <div className="space-y-2">
                        <Label htmlFor="recovery_code">{t('vault:recovery_code')}</Label>
                        <Input
                            id="recovery_code"
                            className="font-mono"
                            placeholder="XXXX-XXXX-XXXX-XXXX-XXXX"
                            value={data.recovery_code}
                            onChange={(e) => setData('recovery_code', e.target.value)}
                        />
                        {errors.recovery_code && <p className="text-sm text-destructive">{t(errors.recovery_code)}</p>}
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="passkey">{t('vault:new_passkey')}</Label>
                        <Input
                            id="passkey"
                            type="password"
                            autoComplete="new-password"
                            value={data.passkey}
                            onChange={(e) => setData('passkey', e.target.value)}
                        />
                        {errors.passkey && <p className="text-sm text-destructive">{errors.passkey}</p>}
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="passkey_confirmation">{t('vault:passkey_confirm')}</Label>
                        <Input
                            id="passkey_confirmation"
                            type="password"
                            autoComplete="new-password"
                            value={data.passkey_confirmation}
                            onChange={(e) => setData('passkey_confirmation', e.target.value)}
                        />
                    </div>
                    <ButtonLoader type="submit" loading={processing} icon={LifeBuoy} className="w-full">
                        {t('vault:reset_passkey')}
                    </ButtonLoader>
                </form>
            </div>
        </AdminLayout>
    );
}
