import { router } from '@inertiajs/react';
import { Check, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { UserAvatar } from '@/components/nebula/user-avatar';
import { ConfirmDeleteDialog } from '@/components/nebula/confirm-delete-dialog';
import { type User } from '@/types';

interface Props {
    users: User[];
}

export function PendingUsers({ users }: Props) {
    if (!users.length) return null;

    return (
        <div className="mb-6 rounded-lg border border-warning bg-card">
            <div className="border-b border-warning px-4 py-3">
                <h3 className="text-sm font-medium">{t('users:pending_title')}</h3>
                <p className="text-sm text-muted-foreground">{t('users:pending_description')}</p>
            </div>
            <ul className="divide-y divide-border">
                {users.map((user) => (
                    <li key={user.uuid} className="flex items-center gap-3 px-4 py-3">
                        <UserAvatar user={user} />
                        <div className="min-w-0 flex-1">
                            <p className="truncate font-medium">{user.name}</p>
                            <p className="truncate text-sm text-muted-foreground">{user.email}</p>
                        </div>
                        <div className="flex gap-1">
                            <Button
                                variant="ghost"
                                size="sm"
                                className="text-emerald-600 hover:text-emerald-600"
                                onClick={() => router.post(`/dashboard/users/${user.uuid}/accept`)}
                            >
                                <Check className="size-4" />
                                {t('users:pending_accept')}
                            </Button>
                            <ConfirmDeleteDialog
                                onConfirm={() => router.delete(`/dashboard/users/${user.uuid}/reject`)}
                                title={t('users:reject_title')}
                                description={t('users:reject_description')}
                            >
                                <Button variant="ghost" size="sm" className="text-destructive">
                                    <Trash2 className="size-4" />
                                    {t('users:pending_reject')}
                                </Button>
                            </ConfirmDeleteDialog>
                        </div>
                    </li>
                ))}
            </ul>
        </div>
    );
}
