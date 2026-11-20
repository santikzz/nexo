import axios from 'axios';
import { Link2, Mail } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import toast from 'react-hot-toast';

import { RoleBadge, type RoleOption } from '@/components/admin/role-badge';
import { CopyLink } from '@/components/documents/document-share-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';

interface Props {
    roles: RoleOption[];
    children: ReactNode;
}

type Errors = Partial<Record<'role' | 'email', string>>;

/**
 * Makes a single-use registration link with a role. The account it creates
 * skips the approval. The link can also go out by email.
 */
export function UserInviteDialog({ roles, children }: Props) {
    // the super admin role never goes out through a link; the server refuses it too
    const options = roles.filter((role) => role.assignable && role.name !== 'admin');

    const [open, setOpen] = useState(false);
    const [role, setRole] = useState('');
    const [email, setEmail] = useState('');
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);
    const [invite, setInvite] = useState<{ url: string; emailed: boolean } | null>(null);

    const reset = () => {
        setRole('');
        setEmail('');
        setErrors({});
        setInvite(null);
    };

    const changeOpen = (next: boolean) => {
        setOpen(next);
        if (!next) reset();
    };

    const submit = async (event: FormEvent) => {
        event.preventDefault();
        setProcessing(true);
        setErrors({});

        try {
            const { data } = await axios.post('/dashboard/users/invitations', { role, email: email.trim().toLowerCase() || null });
            setInvite(data);
        } catch (error) {
            if (axios.isAxiosError(error) && error.response?.status === 422) {
                const fields = error.response.data?.errors ?? {};
                setErrors({ role: fields.role?.[0], email: fields.email?.[0] });
            } else {
                toast.error(t('common:error'));
            }
        } finally {
            setProcessing(false);
        }
    };

    return (
        <Dialog open={open} onOpenChange={changeOpen}>
            <DialogTrigger asChild>{children}</DialogTrigger>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{t('users:invite_title')}</DialogTitle>
                    <DialogDescription>{t('users:invite_description')}</DialogDescription>
                </DialogHeader>

                {invite ? (
                    <>
                        <div className="space-y-2">
                            <Label>{t('users:invite_link')}</Label>
                            <CopyLink url={invite.url} />
                            {invite.emailed && (
                                <p className="flex items-center gap-1.5 text-sm text-muted-foreground">
                                    <Mail className="size-4 shrink-0" aria-hidden />
                                    {t('users:invite_sent', { email: email.trim() })}
                                </p>
                            )}
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={reset}>
                                {t('users:invite_another')}
                            </Button>
                            <Button type="button" onClick={() => changeOpen(false)}>
                                {t('common:close')}
                            </Button>
                        </DialogFooter>
                    </>
                ) : (
                    <form onSubmit={submit} className="space-y-4">
                        <div className="space-y-2">
                            <Label htmlFor="invite-role">{t('common:role')}</Label>
                            <Select value={role} onValueChange={setRole}>
                                <SelectTrigger id="invite-role" className="w-full" aria-invalid={!!errors.role}>
                                    <SelectValue placeholder={t('users:invite_pick_role')} />
                                </SelectTrigger>
                                <SelectContent>
                                    {options.map((option) => (
                                        <SelectItem key={option.name} value={option.name}>
                                            <RoleBadge name={option.name} color={option.color} />
                                            <span className="text-xs text-muted-foreground">
                                                {option.is_client ? t('admin:roles.kind_client') : t('admin:roles.kind_team')}
                                            </span>
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.role} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="invite-email">{t('users:invite_email')}</Label>
                            <Input
                                id="invite-email"
                                type="email"
                                value={email}
                                maxLength={255}
                                placeholder="email@example.com"
                                aria-invalid={!!errors.email}
                                onChange={(event) => setEmail(event.target.value)}
                            />
                            <p className="text-xs text-muted-foreground">{t('users:invite_email_hint')}</p>
                            <InputError message={errors.email} />
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => changeOpen(false)}>
                                {t('common:cancel')}
                            </Button>
                            <Button type="submit" disabled={!role || processing}>
                                <Link2 className="size-4" />
                                {t('users:invite_create')}
                            </Button>
                        </DialogFooter>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}
