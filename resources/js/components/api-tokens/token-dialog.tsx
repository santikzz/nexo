import { useForm } from '@inertiajs/react';
import { Plus, TriangleAlert } from 'lucide-react';
import { useState, type FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';

// a new token reads only by default: write access is a choice, never a default
export function TokenDialog({ lifetimes }: { lifetimes: string[] }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ name: '', write: false, expires_in: '30' });
    const { data, setData, errors, processing } = form;

    const onOpenChange = (next: boolean) => {
        setOpen(next);
        if (!next) form.clearErrors();
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/settings/api-tokens', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setOpen(false);
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogTrigger asChild>
                <Button size="sm" className="shrink-0 self-start">
                    <Plus className="size-4" />
                    {t('settings:api.new')}
                </Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-md">
                <form onSubmit={submit} className="space-y-5">
                    <DialogHeader>
                        <DialogTitle>{t('settings:api.create_title')}</DialogTitle>
                        <DialogDescription>{t('settings:api.create_description')}</DialogDescription>
                    </DialogHeader>

                    <div className="space-y-2">
                        <Label htmlFor="token-name">{t('settings:api.name')}</Label>
                        <Input
                            id="token-name"
                            value={data.name}
                            onChange={(event) => setData('name', event.target.value)}
                            placeholder={t('settings:api.name_placeholder')}
                            maxLength={100}
                            required
                            autoFocus
                        />
                        <InputError message={errors.name} />
                    </div>

                    <div className="flex items-start justify-between gap-4 rounded-md border px-3 py-3">
                        <label htmlFor="token-write" className="cursor-pointer space-y-0.5">
                            <span className="block text-sm font-medium">{t('settings:api.write_label')}</span>
                            <span className="block text-xs text-muted-foreground">{t('settings:api.write_hint')}</span>
                        </label>
                        <Switch id="token-write" checked={data.write} onCheckedChange={(on) => setData('write', on)} />
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="token-expires">{t('settings:api.expires')}</Label>
                        <Select value={data.expires_in} onValueChange={(value) => setData('expires_in', value)}>
                            <SelectTrigger id="token-expires" className="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {lifetimes.map((lifetime) => (
                                    <SelectItem key={lifetime} value={lifetime}>
                                        {t(`settings:api.expires_${lifetime}`)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {data.expires_in === 'never' && (
                            <p className="flex gap-2 text-xs text-warning-ink">
                                <TriangleAlert className="mt-px size-3.5 shrink-0" aria-hidden />
                                {t('settings:api.never_warning')}
                            </p>
                        )}
                        <InputError message={errors.expires_in} />
                    </div>

                    <DialogFooter>
                        <DialogClose asChild>
                            <Button type="button" variant="outline">
                                {t('common:cancel')}
                            </Button>
                        </DialogClose>
                        <Button type="submit" disabled={processing}>
                            {t('settings:api.create')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
