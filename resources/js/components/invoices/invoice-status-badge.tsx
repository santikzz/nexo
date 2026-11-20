import { cn } from '@/lib/utils';

// same solid lozenge grammar as issues and projects: waiting, in progress, finished, closed
const STATUS_STYLES: Record<string, string> = {
    pending: 'bg-lozenge-open text-white',
    partial: 'bg-lozenge-progress text-white',
    paid: 'bg-lozenge-resolved text-white',
    cancelled: 'bg-muted text-muted-foreground line-through ring-1 ring-border ring-inset',
};

export function InvoiceStatusBadge({ status }: { status: string }) {
    return (
        <span
            className={cn(
                'inline-flex h-5 items-center rounded-[3px] px-1.5 text-[11px] leading-none font-bold tracking-wide whitespace-nowrap uppercase',
                STATUS_STYLES[status] ?? STATUS_STYLES.cancelled,
            )}
        >
            {t(`invoices:status_${status}`)}
        </span>
    );
}
