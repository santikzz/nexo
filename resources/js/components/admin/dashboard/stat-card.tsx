import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

import { cn } from '@/lib/utils';

interface StatCardProps {
    icon: LucideIcon;
    label: string;
    value: string | number;
    hint?: string;
    href?: string;
}

// one bordered panel; cells are separated by 1px hairlines (gap-px over the border color)
export function StatStrip({ children, className }: { children: ReactNode; className?: string }) {
    return <div className={cn('grid gap-px overflow-hidden rounded-lg border bg-border', className)}>{children}</div>;
}

// a cell of the strip: small uppercase label, tabular value, neutral glyph
export function StatCard({ icon: Icon, label, value, hint, href }: StatCardProps) {
    const body = (
        <>
            <span className="flex items-center gap-1.5 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">
                <Icon className="size-3.5" />
                <span className="truncate">{label}</span>
            </span>
            <span className="text-2xl font-semibold tracking-tight tabular-nums">{value}</span>
            {hint && <span className="truncate text-xs text-muted-foreground">{hint}</span>}
        </>
    );

    const cell = 'flex min-w-0 flex-col gap-1 bg-card px-4 py-3';

    if (href) {
        return (
            <Link href={href} className={cn(cell, 'transition-colors hover:bg-accent focus-visible:bg-accent focus-visible:outline-none')}>
                {body}
            </Link>
        );
    }

    return <div className={cell}>{body}</div>;
}
