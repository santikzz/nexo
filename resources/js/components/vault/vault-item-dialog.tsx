import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { ButtonLoader } from '@/components/nebula/button-loader';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

export interface VaultItem {
    uuid: string;
    name: string;
    content: string;
}

interface Props {
    vaultUuid: string;
    item?: VaultItem;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

export function VaultItemDialog({ vaultUuid, item, open, onOpenChange }: Props) {
    const isEdit = !!item;
    const [loading, setLoading] = useState(false);
    const [name, setName] = useState('');
    const [content, setContent] = useState('');

    // reset fields whenever the dialog opens for a different item (or for create).
    useEffect(() => {
        if (!open) return;
        setName(item?.name ?? '');
        setContent(item?.content ?? '');
    }, [open, item]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        setLoading(true);

        const onFinish = () => setLoading(false);
        const onSuccess = () => onOpenChange(false);

        if (isEdit) {
            router.put(`/dashboard/vault/items/${item!.uuid}`, { name, content }, { onFinish, onSuccess });
            return;
        }

        router.post(`/dashboard/vault/${vaultUuid}/items`, { name, content }, { onFinish, onSuccess });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-4xl">
                <DialogHeader>
                    <DialogTitle>{isEdit ? t('vault:edit_item') : t('vault:add_item')}</DialogTitle>
                    <DialogDescription>{t('vault:item_dialog_hint')}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <div className="space-y-2">
                        <Label htmlFor="item_name">{t('vault:item_name')}</Label>
                        <Input
                            id="item_name"
                            placeholder={t('vault:item_name_placeholder')}
                            value={name}
                            onChange={(e) => setName(e.target.value)}
                            autoFocus
                            required
                        />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="item_content">{t('vault:item_content')}</Label>
                        <Textarea
                            id="item_content"
                            className="font-mono text-sm max-h-[70vh]"
                            placeholder={t('vault:item_content_placeholder')}
                            rows={6}
                            value={content}
                            onChange={(e) => setContent(e.target.value)}
                            required
                        />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            {t('common:cancel')}
                        </Button>
                        <ButtonLoader type="submit" loading={loading}>
                            {t('common:save')}
                        </ButtonLoader>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
