import { Link, router } from '@inertiajs/react';
import { ChevronLeft, Lock, Plus, Search, SquarePen, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { ConfirmDeleteDialog } from '@/components/nebula/confirm-delete-dialog';
import { VaultItemDialog, type VaultItem } from '@/components/vault/vault-item-dialog';
import { VaultItemRow } from '@/components/vault/vault-item-row';
import { VaultMembers, type VaultMember } from '@/components/vault/vault-members';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Separator } from '@/components/ui/separator';
import type { BreadcrumbItem } from '@/types';

interface VaultData {
    uuid: string;
    name: string;
    description: string | null;
    is_owner: boolean;
    members: VaultMember[];
}

interface Props {
    vault: VaultData;
    items: VaultItem[];
}

export default function VaultShow({ vault, items }: Props) {
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<VaultItem | undefined>(undefined);
    const [query, setQuery] = useState('');

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:vault'), href: '/dashboard/vault' },
        { title: vault.name, href: `/dashboard/vault/${vault.uuid}` },
    ];

    const filtered = useMemo(() => {
        const q = query.trim().toLowerCase();
        if (!q) return items;
        return items.filter((item) => item.name.toLowerCase().includes(q));
    }, [items, query]);

    const openCreate = () => {
        setEditing(undefined);
        setDialogOpen(true);
    };

    const openEdit = (item: VaultItem) => {
        setEditing(item);
        setDialogOpen(true);
    };

    const deleteItem = (item: VaultItem) => router.delete(`/dashboard/vault/items/${item.uuid}`);

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={vault.name}>
            <div className="mx-auto w-full max-w-3xl space-y-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div className="min-w-0 space-y-2">
                        <div className="flex items-center gap-2">
                            <Button variant="outline" size="icon" className="size-6" asChild>
                                <Link href="/dashboard/vault">
                                    <ChevronLeft className="size-4" />
                                </Link>
                            </Button>
                            <h1 className="truncate text-2xl font-semibold tracking-tight">{vault.name}</h1>
                        </div>
                        {vault.description && <p className="text-sm text-muted-foreground">{vault.description}</p>}
                        <VaultMembers members={vault.members} />
                    </div>

                    <div className="flex shrink-0 items-center gap-1">
                        <Button variant="outline" size="sm" onClick={() => router.post('/dashboard/vault/lock')}>
                            <Lock className="size-4" />
                            {t('vault:lock')}
                        </Button>
                        {vault.is_owner && (
                            <>
                                <Link href={`/dashboard/vault/${vault.uuid}/edit`}>
                                    <Button variant="outline" size="icon" className="size-9" aria-label={t('common:edit')}>
                                        <SquarePen className="size-4" />
                                    </Button>
                                </Link>
                                <ConfirmDeleteDialog
                                    onConfirm={() => router.delete(`/dashboard/vault/${vault.uuid}`)}
                                    title={t('vault:delete_title')}
                                    description={t('vault:delete_description')}
                                    confirmationText={t('vault:delete_confirm_word')}
                                >
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        className="size-9 text-muted-foreground hover:text-destructive"
                                        aria-label={t('vault:delete_title')}
                                    >
                                        <Trash2 className="size-4" />
                                    </Button>
                                </ConfirmDeleteDialog>
                            </>
                        )}
                    </div>
                </div>

                <Separator />

                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="relative w-full sm:max-w-xs">
                        <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            className="pl-9"
                            placeholder={t('vault:search_items')}
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                        />
                    </div>
                    <Button onClick={openCreate} className="shrink-0">
                        <Plus className="size-4" />
                        {t('vault:add_item')}
                    </Button>
                </div>

                {items.length === 0 ? (
                    <EmptyState onAdd={openCreate} />
                ) : filtered.length === 0 ? (
                    <p className="py-12 text-center text-sm text-muted-foreground">{t('vault:no_search_results')}</p>
                ) : (
                    <div className="space-y-2">
                        {filtered.map((item) => (
                            <VaultItemRow key={item.uuid} item={item} onEdit={openEdit} onDelete={deleteItem} />
                        ))}
                    </div>
                )}
            </div>

            <VaultItemDialog vaultUuid={vault.uuid} item={editing} open={dialogOpen} onOpenChange={setDialogOpen} />
        </AdminLayout>
    );
}

function EmptyState({ onAdd }: { onAdd: () => void }) {
    return (
        <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed py-16 text-center">
            <div className="flex size-12 items-center justify-center rounded-full bg-muted">
                <Plus className="size-5 text-muted-foreground" />
            </div>
            <div>
                <p className="font-medium">{t('vault:no_items')}</p>
                <p className="text-sm text-muted-foreground">{t('vault:no_items_hint')}</p>
            </div>
            <Button onClick={onAdd} className="mt-1">
                <Plus className="size-4" />
                {t('vault:add_item')}
            </Button>
        </div>
    );
}
