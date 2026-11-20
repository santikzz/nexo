import { useState } from 'react';

import { cn, readableInk } from '@/lib/utils';

interface AvatarProject {
    name: string;
    color: string;
    logo?: string | null;
}

/**
 * The project's logo on a canvas tile, or its color with the first letter when
 * there is no logo (or it fails to load). Size it with className (default 32px).
 */
export function ProjectAvatar({ project, className }: { project: AvatarProject; className?: string }) {
    const [broken, setBroken] = useState(false);
    const base = 'inline-flex size-8 shrink-0 items-center justify-center overflow-hidden rounded-md select-none';

    if (project.logo && !broken) {
        return (
            <span className={cn(base, 'border bg-card', className)}>
                <img src={project.logo} alt="" className="size-full object-contain" onError={() => setBroken(true)} />
            </span>
        );
    }

    return (
        <span
            aria-hidden
            className={cn(base, 'text-sm font-semibold', className)}
            style={{ backgroundColor: project.color, color: readableInk(project.color) }}
        >
            {project.name.trim().charAt(0).toUpperCase()}
        </span>
    );
}

// same solid lozenge grammar as issues: active work, waiting, finished, closed
const statusFill: Record<string, string> = {
    active: 'bg-lozenge-progress text-white',
    on_hold: 'bg-lozenge-open text-white',
    completed: 'bg-lozenge-resolved text-white',
    archived: 'bg-muted text-muted-foreground ring-1 ring-inset ring-border',
};

export function ProjectStatusLozenge({ status, className }: { status: string; className?: string }) {
    return (
        <span
            className={cn(
                'inline-flex h-5 items-center rounded-[3px] px-1.5 text-[11px] leading-none font-bold tracking-wide whitespace-nowrap uppercase',
                statusFill[status] ?? statusFill.archived,
                className,
            )}
        >
            {t(`projects:status_${status}`)}
        </span>
    );
}
