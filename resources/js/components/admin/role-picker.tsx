import { Lock } from 'lucide-react';

import { RoleBadge, type RoleOption } from '@/components/admin/role-badge';
import { Checkbox } from '@/components/ui/checkbox';
import { cn } from '@/lib/utils';

interface Props {
    roles: RoleOption[];
    value: string[];
    onChange: (value: string[]) => void;
}

/**
 * Pick any number of roles; their permissions add up. A role the current user
 * cannot hand out (it holds more than they do) is shown locked.
 */
export function RolePicker({ roles, value, onChange }: Props) {
    const toggle = (name: string, checked: boolean) => onChange(checked ? [...value, name] : value.filter((role) => role !== name));

    return (
        <div className="divide-y rounded-md border">
            {roles.map((role) => {
                const id = `role-${role.name}`;
                const locked = role.assignable === false;

                return (
                    <label key={role.name} htmlFor={id} className={cn('flex items-center gap-3 px-3 py-2', locked ? 'cursor-not-allowed' : 'cursor-pointer hover:bg-muted')}>
                        <Checkbox id={id} checked={value.includes(role.name)} disabled={locked} onCheckedChange={(checked) => toggle(role.name, checked === true)} />
                        <RoleBadge name={role.name} color={role.color} />
                        <span className="flex-1 text-xs text-muted-foreground">{role.is_client ? t('admin:roles.kind_client') : t('admin:roles.kind_team')}</span>
                        {locked && (
                            <span className="flex items-center gap-1 text-xs text-muted-foreground">
                                <Lock className="size-3" aria-hidden />
                                {t('admin:roles.locked_for_you')}
                            </span>
                        )}
                    </label>
                );
            })}
        </div>
    );
}
