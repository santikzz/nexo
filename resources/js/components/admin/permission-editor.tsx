import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { cn } from '@/lib/utils';
import { useId } from 'react';

interface Props {
    // permission values, e.g. "tasks.view"; labels resolve to t(`permissions:${value}`)
    catalog: string[];
    // what the role grants when there is no override
    defaults: string[];
    // stored override; null = follow the role defaults
    value: string[] | null;
    onChange: (value: string[] | null) => void;
    disabled?: boolean;
}

// groups "tasks.view" / "tasks.manage" under "tasks"
const groupOf = (permission: string) => permission.split('.')[0];

/**
 * Checkbox matrix for a permission override. With the switch off the list
 * mirrors the role defaults read-only; turning it on copies them into an
 * editable override. Used for both global features and project permissions.
 */
export function PermissionEditor({ catalog, defaults, value, onChange, disabled = false }: Props) {
    const id = useId();
    const custom = value !== null;
    const effective = value ?? defaults;

    const toggle = (permission: string, checked: boolean) => {
        if (!custom) return;
        onChange(checked ? [...effective, permission] : effective.filter((p) => p !== permission));
    };

    return (
        <div className="space-y-4">
            <div className="flex items-center justify-between gap-4 rounded-md border px-3 py-2.5">
                <div className="space-y-0.5">
                    <Label htmlFor={`${id}-custom`} className="cursor-pointer">
                        {t('permissions:custom')}
                    </Label>
                    <p className="text-xs text-muted-foreground">{t('permissions:custom_hint')}</p>
                </div>
                <Switch id={`${id}-custom`} checked={custom} disabled={disabled} onCheckedChange={(on) => onChange(on ? [...defaults] : null)} />
            </div>

            <PermissionChecklist catalog={catalog} value={effective} onToggle={toggle} isLocked={() => !custom || disabled} />
        </div>
    );
}

interface ChecklistProps {
    catalog: string[];
    value: string[];
    onToggle: (permission: string, checked: boolean) => void;
    // a locked permission keeps its state and cannot be toggled
    isLocked?: (permission: string) => boolean;
    // shown next to a locked permission, e.g. why it is locked
    lockedHint?: (permission: string) => string | null;
}

/**
 * The grouped checkbox list of a permission catalog, with a label and a hint
 * per permission. Shared by the override editor and the role form.
 */
export function PermissionChecklist({ catalog, value, onToggle, isLocked = () => false, lockedHint = () => null }: ChecklistProps) {
    const groups = Object.entries(
        catalog.reduce<Record<string, string[]>>((acc, permission) => {
            (acc[groupOf(permission)] ??= []).push(permission);
            return acc;
        }, {}),
    );

    const item = (permission: string) => {
        const checked = value.includes(permission);
        const locked = isLocked(permission);
        const hint = locked ? lockedHint(permission) : null;
        return (
            <label
                key={permission}
                className={cn('flex cursor-pointer items-start gap-2.5 text-sm', locked && 'cursor-default', !checked && 'text-muted-foreground')}
            >
                <Checkbox className="mt-0.5" checked={checked} disabled={locked} onCheckedChange={(state) => onToggle(permission, state === true)} />
                <span>
                    <span className="block leading-tight">{t(`permissions:${permission}`)}</span>
                    <span className="block text-xs text-muted-foreground">{hint ?? t(`permissions:${permission}_hint`)}</span>
                </span>
            </label>
        );
    };

    // a heading only helps when it groups several permissions among other groups;
    // one-permission groups and a single group render as a plain two-column list
    if (groups.length === 1 || groups.every(([, permissions]) => permissions.length === 1)) {
        return <div className="grid gap-x-4 gap-y-3 sm:grid-cols-2">{catalog.map(item)}</div>;
    }

    return (
        <div className="grid gap-4 sm:grid-cols-2">
            {groups.map(([group, permissions]) => (
                <fieldset key={group} className="space-y-2">
                    <legend className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">{t(`permissions:group_${group}`)}</legend>
                    {permissions.map(item)}
                </fieldset>
            ))}
        </div>
    );
}
