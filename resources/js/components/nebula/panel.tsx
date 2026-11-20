import type { ReactNode } from 'react';

import { cn } from '@/lib/utils';

/**
 * A flat bordered panel: 40px header with a 13px title (and optional actions),
 * then a padded body. Pass flush to let a list run edge to edge.
 */
export function Panel({
    title,
    actions,
    flush = false,
    className,
    children,
}: {
    title: ReactNode;
    actions?: ReactNode;
    flush?: boolean;
    className?: string;
    children: ReactNode;
}) {
    return (
        <section className={cn('rounded-md border bg-card', className)}>
            <header className="flex h-10 items-center gap-2 border-b px-4">
                <h2 className="min-w-0 flex-1 truncate text-[13px] font-semibold">{title}</h2>
                {actions}
            </header>
            <div className={flush ? undefined : 'p-4'}>{children}</div>
        </section>
    );
}

// a label column beside a value; wrap rows in a <dl>
export function DetailRow({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid grid-cols-[104px_1fr] gap-3 py-1.5 text-sm">
            <dt className="text-[13px] font-semibold text-muted-foreground">{label}</dt>
            <dd className="min-w-0 wrap-break-word">{children}</dd>
        </div>
    );
}
