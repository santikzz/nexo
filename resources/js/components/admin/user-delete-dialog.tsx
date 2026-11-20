import { router } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useState, type ReactNode } from 'react';

import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';

const NOBODY = 'nobody';

interface Props {
    user: { id: number; uuid: string; name: string };
    // accepted accounts that can receive the private content
    people: { id: number; name: string }[];
    onDeleted?: () => void;
    children: ReactNode;
}

/**
 * Delete an account. Private documents, folders and prompts can only ever be
 * opened by their owner, so the admin can hand them to one person first.
 * Typing the name confirms, as for every destructive action.
 */
export function UserDeleteDialog({ user, people, onDeleted, children }: Props) {
    const [open, setOpen] = useState(false);
    const [heir, setHeir] = useState(NOBODY);
    const [typed, setTyped] = useState('');
    const [deleting, setDeleting] = useState(false);

    const reset = () => {
        setHeir(NOBODY);
        setTyped('');
    };

    const remove = () => {
        setDeleting(true);
        router.delete(`/dashboard/users/${user.uuid}`, {
            data: heir === NOBODY ? {} : { transfer_to: Number(heir) },
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                reset();
                onDeleted?.();
            },
            onFinish: () => setDeleting(false),
        });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                if (!next) reset();
            }}
        >
            <DialogTrigger asChild>{children}</DialogTrigger>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{t('users:delete_named_title', { name: user.name })}</DialogTitle>
                    <DialogDescription>{t('users:delete_named_description')}</DialogDescription>
                </DialogHeader>

                <div className="space-y-2">
                    <Label htmlFor="heir">{t('users:transfer_to')}</Label>
                    <Select value={heir} onValueChange={setHeir}>
                        <SelectTrigger id="heir" className="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={NOBODY}>{t('users:transfer_nobody')}</SelectItem>
                            {people
                                .filter((person) => person.id !== user.id)
                                .map((person) => (
                                    <SelectItem key={person.id} value={String(person.id)}>
                                        {person.name}
                                    </SelectItem>
                                ))}
                        </SelectContent>
                    </Select>
                    <p className="text-xs text-muted-foreground">{heir === NOBODY ? t('users:transfer_nobody_hint') : t('users:transfer_hint')}</p>
                </div>

                <div className="space-y-2">
                    <Label htmlFor="confirm-name">{t('users:delete_type_name', { name: user.name })}</Label>
                    <Input id="confirm-name" value={typed} onChange={(e) => setTyped(e.target.value)} autoComplete="off" />
                </div>

                <DialogFooter>
                    <DialogClose asChild>
                        <Button variant="outline">{t('common:cancel')}</Button>
                    </DialogClose>
                    <Button variant="destructive" onClick={remove} disabled={typed.trim() !== user.name || deleting}>
                        <Trash2 className="size-4" />
                        {t('common:delete')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
