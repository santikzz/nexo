import { ChevronDown, ChevronUp, ChevronsUp, Equal, type LucideIcon } from 'lucide-react';

import { cn, readableInk } from '@/lib/utils';
import type { IssueTag } from './types';

// solid fill per status; closed falls back to the muted surface
const statusFill: Record<string, string> = {
    open: 'bg-lozenge-open text-white',
    in_progress: 'bg-lozenge-progress text-white',
    pending_review: 'bg-lozenge-review text-white',
    resolved: 'bg-lozenge-resolved text-white',
    closed: 'bg-muted text-muted-foreground ring-1 ring-inset ring-border',
};

const statusDot: Record<string, string> = {
    open: 'bg-lozenge-open',
    in_progress: 'bg-lozenge-progress',
    pending_review: 'bg-lozenge-review',
    resolved: 'bg-lozenge-resolved',
    closed: 'bg-muted-foreground',
};

export const isOpenStatus = (status: string) => status !== 'resolved' && status !== 'closed';

export function IssueStatusDot({ status, className }: { status: string; className?: string }) {
    return <span aria-hidden className={cn('size-2 shrink-0 rounded-full', statusDot[status] ?? 'bg-muted-foreground', className)} />;
}

// jira-style lozenge: solid, uppercase, compact
export function IssueStatusLozenge({ status, className }: { status: string; className?: string }) {
    return (
        <span
            className={cn(
                'inline-flex h-5 items-center rounded-[3px] px-1.5 text-[11px] leading-none font-bold tracking-wide whitespace-nowrap uppercase',
                statusFill[status] ?? statusFill.closed,
                className,
            )}
        >
            {t(`issues:status_${status}`)}
        </span>
    );
}

const priorityStyle: Record<string, { icon: LucideIcon; className: string }> = {
    low: { icon: ChevronDown, className: 'text-sky-600 dark:text-sky-400' },
    medium: { icon: Equal, className: 'text-amber-600 dark:text-amber-400' },
    high: { icon: ChevronUp, className: 'text-rose-600 dark:text-rose-400' },
    urgent: { icon: ChevronsUp, className: 'text-red-600 dark:text-red-400' },
};

// glyph + label; the glyph shape differs per tier so color is never alone
export function IssuePriority({ priority, iconOnly = false, className }: { priority: string; iconOnly?: boolean; className?: string }) {
    const style = priorityStyle[priority] ?? priorityStyle.medium;
    const Icon = style.icon;
    const label = t(`tasks:priority_${priority}`);

    return (
        <span className={cn('inline-flex items-center gap-1.5 text-sm', className)} title={label}>
            <Icon className={cn('size-4 shrink-0', style.className)} strokeWidth={2.5} aria-hidden />
            {iconOnly ? <span className="sr-only">{label}</span> : <span className={cn(priority === 'urgent' && 'font-semibold text-red-600 dark:text-red-400')}>{label}</span>}
        </span>
    );
}

export function TagBadge({ tag }: { tag: IssueTag }) {
    return (
        <span className="inline-flex h-5 items-center rounded-[3px] px-1.5 text-[11px] font-medium" style={{ backgroundColor: tag.color, color: readableInk(tag.color) }}>
            {tag.name}
        </span>
    );
}

// plain-text snippet from rich-text html, for compact previews (tables)
export function stripHtml(html: string | null | undefined): string {
    if (!html) return '';
    if (typeof document === 'undefined') return html.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
    // DOMParser builds an inert document: unlike innerHTML, no handler or image load runs
    const parsed = new DOMParser().parseFromString(html, 'text/html');
    return (parsed.body.textContent ?? '').replace(/\s+/g, ' ').trim();
}
