import { cn } from '@/lib/utils';

interface NavBadgeProps {
    count?: number;
    attention?: boolean;
    className?: string;
}

// quiet sidebar indicator: a muted tabular count when count > 0, a small dot when
// only attention is set. renders nothing when there is nothing to show.
export function NavBadge({ count, attention, className }: NavBadgeProps) {
    const hasCount = typeof count === 'number' && count > 0;

    if (!hasCount && !attention) {
        return null;
    }

    if (hasCount) {
        return (
            <span className={cn('ml-auto shrink-0 text-xs font-medium tabular-nums text-muted-foreground', className)}>
                {count > 99 ? '99+' : count}
            </span>
        );
    }

    return <span className={cn('ml-auto size-1.5 shrink-0 rounded-full bg-sidebar-foreground', className)} />;
}

// dot anchored to the top-right of an icon, used in collapsed (icon-only) sidebar.
export function NavBadgeDot({ count, attention, className }: NavBadgeProps) {
    const show = (typeof count === 'number' && count > 0) || attention;
    if (!show) {
        return null;
    }
    return (
        <span className={cn('absolute right-1 top-1 size-1.5 rounded-full bg-sidebar-foreground', className)} />
    );
}
