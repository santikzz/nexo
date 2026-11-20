import { useEffect, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { ColorPicker, ColorPickerHue, ColorPickerSelection } from '@/components/nebula/color-picker';
import type { SharedData } from '@/types';

export interface TagData {
    uuid: string;
    name: string;
    color: string;
}

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    tag?: TagData | null;
}

const DEFAULT_COLOR = '#64748b';

export function TagManageDialog({ open, onOpenChange, tag }: Props) {
    const { errors } = usePage<SharedData>().props;
    const isEdit = !!tag;

    const [name, setName] = useState('');
    const [color, setColor] = useState(DEFAULT_COLOR);
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        if (open) {
            setName(tag?.name ?? '');
            setColor(tag?.color ?? DEFAULT_COLOR);
        }
    }, [open, tag]);

    const submit = () => {
        setLoading(true);
        const payload = { name, color };
        const onSuccess = () => onOpenChange(false);
        const onFinish = () => setLoading(false);

        if (isEdit) {
            router.put(`/dashboard/tags/${tag!.uuid}`, payload, { preserveScroll: true, onSuccess, onFinish });
            return;
        }

        router.post('/dashboard/tags', payload, { preserveScroll: true, onSuccess, onFinish });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{isEdit ? t('tags:edit') : t('tags:create')}</DialogTitle>
                </DialogHeader>

                <div className="space-y-4">
                    <div className="space-y-2">
                        <Label htmlFor="tag-name">{t('common:name')}</Label>
                        <Input id="tag-name" value={name} onChange={(e) => setName(e.target.value)} autoFocus />
                        {errors.name && <p className="text-sm text-destructive">{errors.name}</p>}
                    </div>

                    <div className="space-y-2">
                        <Label>{t('tags:color')}</Label>
                        <div className="flex items-center gap-2">
                            <Popover>
                                <PopoverTrigger asChild>
                                    <button
                                        type="button"
                                        className="size-9 shrink-0 rounded-md border"
                                        style={{ backgroundColor: color }}
                                        aria-label={t('tags:color')}
                                    />
                                </PopoverTrigger>
                                <PopoverContent className="w-64 space-y-3" align="start">
                                    <ColorPicker value={color} onChange={setColor} className="gap-3">
                                        <ColorPickerSelection className="h-32" />
                                        <ColorPickerHue />
                                    </ColorPicker>
                                </PopoverContent>
                            </Popover>
                            <Input value={color} onChange={(e) => setColor(e.target.value)} placeholder={DEFAULT_COLOR} />
                        </div>
                        {errors.color && <p className="text-sm text-destructive">{errors.color}</p>}
                    </div>
                </div>

                <DialogFooter>
                    <Button variant="outline" onClick={() => onOpenChange(false)} disabled={loading}>
                        {t('common:cancel')}
                    </Button>
                    <Button onClick={submit} disabled={loading || !name.trim()}>
                        {t('common:save')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
