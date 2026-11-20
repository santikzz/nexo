import { cn, readableInk } from '@/lib/utils';

export interface RoleOption {
    name: string;
    color?: string | null;
    is_client: boolean;
    // the current user may hand this role out
    assignable?: boolean;
}

// built-in roles are translated; custom roles show the name the admin gave them
export const roleLabel = (name: string) => t(`roles:${name}`, { defaultValue: name });

/**
 * A role as a 20 px tag: solid fill in the role color with readable ink, or a
 * neutral outline when the role has no color.
 */
export function RoleBadge({ name, color, className }: { name: string; color?: string | null; className?: string }) {
    return (
        <span
            className={cn(
                'inline-flex h-5 shrink-0 items-center rounded-[3px] px-1.5 text-[11px] font-medium whitespace-nowrap',
                !color && 'border text-foreground',
                className,
            )}
            style={color ? { backgroundColor: color, color: readableInk(color) } : undefined}
        >
            {roleLabel(name)}
        </span>
    );
}
