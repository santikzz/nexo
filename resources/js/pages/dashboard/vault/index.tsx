import { Link, router } from '@inertiajs/react';
import { KeyRound, Lock, Plus, Users, Vault as VaultIcon } from 'lucide-react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import type { BreadcrumbItem } from '@/types';

interface VaultSummary {
    uuid: string;
    name: string;
    description: string | null;
    items_count: number;
    is_owner: boolean;
    owner: string;
    updated_at: string;
}

interface Props {
    vaults: VaultSummary[];
}

export default function VaultIndex({ vaults }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:vault'), href: '/dashboard/vault' },
    ];

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('dashboard:vault')}>
            <div className="space-y-6">
                <div className="flex items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">{t('dashboard:vault')}</h1>
                        <p className="text-sm text-muted-foreground">{t('vault:index_subtitle')}</p>
                    </div>
                    <div className="flex shrink-0 gap-2">
                        <Button variant="outline" onClick={() => router.post('/dashboard/vault/lock')}>
                            <Lock className="size-4" />
                            {t('vault:lock')}
                        </Button>
                        <Link href="/dashboard/vault/create">
                            <Button>
                                <Plus className="size-4" />
                                {t('vault:create')}
                            </Button>
                        </Link>
                    </div>
                </div>

                {vaults.length === 0 ? (
                    <EmptyState />
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {vaults.map((vault) => (
                            <VaultCard key={vault.uuid} vault={vault} />
                        ))}
                    </div>
                )}
            </div>
        </AdminLayout>
    );
}

function VaultCard({ vault }: { vault: VaultSummary }) {
    return (
        <Link href={`/dashboard/vault/${vault.uuid}`} className="group">
            <Card className="h-full transition-colors hover:border-input hover:bg-accent">
                <CardContent className="flex h-full flex-col gap-4">
                    <div className="flex items-start gap-3">
                        <div className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-input text-primary">
                            <VaultIcon className="size-5" />
                        </div>
                        <div className="min-w-0 flex-1">
                            <p className="truncate font-medium">{vault.name}</p>
                            {vault.description ? (
                                <p className="line-clamp-1 text-sm text-muted-foreground">{vault.description}</p>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    {vault.is_owner ? t('vault:owned_by_you') : t('vault:shared_by', { name: vault.owner })}
                                </p>
                            )}
                        </div>
                    </div>

                    <div className="mt-auto flex items-center justify-between border-t pt-3 text-sm text-muted-foreground">
                        <span className="flex items-center gap-1.5">
                            <KeyRound className="size-4" />
                            {t('vault:items_count', { count: vault.items_count })}
                        </span>
                        {!vault.is_owner && (
                            <span className="flex items-center gap-1.5">
                                <Users className="size-4" />
                                {t('vault:shared')}
                            </span>
                        )}
                    </div>
                </CardContent>
            </Card>
        </Link>
    );
}

function EmptyState() {
    return (
        <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed py-20 text-center">
            <div className="flex size-12 items-center justify-center rounded-full bg-muted">
                <VaultIcon className="size-6 text-muted-foreground" />
            </div>
            <div>
                <p className="font-medium">{t('vault:empty')}</p>
                <p className="text-sm text-muted-foreground">{t('vault:empty_hint')}</p>
            </div>
            <Link href="/dashboard/vault/create" className="mt-1">
                <Button>
                    <Plus className="size-4" />
                    {t('vault:create')}
                </Button>
            </Link>
        </div>
    );
}
