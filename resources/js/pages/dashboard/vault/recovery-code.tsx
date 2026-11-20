import { router } from '@inertiajs/react';
import { Download, ShieldCheck } from 'lucide-react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { CopyButton } from '@/components/nebula/copy-button';
import { HoldButton } from '@/components/nebula/hold-button';
import { Button } from '@/components/ui/button';
import type { BreadcrumbItem } from '@/types';

interface Props {
    recoveryCode: string;
}

export default function VaultRecoveryCode({ recoveryCode }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:vault'), href: '/dashboard/vault' },
    ];

    const download = () => {
        const body = `${t('vault:recovery_code_file_header')}\n\n${recoveryCode}\n`;
        const url = URL.createObjectURL(new Blob([body], { type: 'text/plain' }));
        const link = document.createElement('a');
        link.href = url;
        link.download = 'vault-recovery-code.txt';
        link.click();
        URL.revokeObjectURL(url);
    };

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('vault:recovery_code_title')}>
            <div className="mx-auto flex w-full max-w-md flex-1 flex-col justify-center">
                <div className="mb-6 flex flex-col items-center text-center">
                    <ShieldCheck className="mb-3 size-10 text-emerald-500" />
                    <h1 className="text-xl font-semibold">{t('vault:recovery_code_title')}</h1>
                    <p className="mt-1 text-sm text-muted-foreground">{t('vault:recovery_code_description')}</p>
                </div>

                <div className="space-y-4">
                    <div className="flex items-center justify-between gap-4 rounded-lg border bg-muted p-4 font-mono text-lg tracking-wider">
                        <span>{recoveryCode}</span>
                        <CopyButton value={recoveryCode}>
                            <span className="sr-only">{t('common:copy')}</span>
                        </CopyButton>
                    </div>

                    <Button variant="outline" className="w-full" onClick={download}>
                        <Download className="size-4" />
                        {t('vault:recovery_code_download')}
                    </Button>

                    <p className="text-center text-sm text-destructive">{t('vault:recovery_code_warning')}</p>

                    <HoldButton className="w-full" onHoldComplete={() => router.get('/dashboard/vault')}>
                        {t('vault:recovery_code_saved')}
                    </HoldButton>
                </div>
            </div>
        </AdminLayout>
    );
}
