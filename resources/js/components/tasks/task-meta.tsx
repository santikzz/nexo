import { format, isSameDay } from 'date-fns';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { Task, TaskTag } from './types';
import { readableInk } from '@/lib/utils';

// dot colour shown next to a kanban column header and on status badges
const statusDot: Record<string, string> = {
    backlog: 'bg-zinc-300',
    todo: 'bg-slate-400',
    in_progress: 'bg-blue-500',
    testing: 'bg-violet-500',
    done: 'bg-emerald-500',
};

export function StatusDot({ status, className }: { status: string; className?: string }) {
    return <span className={cn('size-2 rounded-full', statusDot[status] ?? 'bg-slate-400', className)} />;
}

// a column shows its own name, or the status label while it has none
export const columnLabel = (column: { name: string | null; status: string }) => column.name || t(`tasks:status_${column.status}`);

export function StatusBadge({ status, label }: { status: string; label?: string | null }) {
    return (
        <Badge variant="outline" className="gap-1.5">
            <StatusDot status={status} />
            {columnLabel({ name: label ?? null, status })}
        </Badge>
    );
}

export function TagBadge({ tag }: { tag: TaskTag }) {
    return (
        <span
            className="inline-flex items-center rounded-[3px] px-1.5 py-0.5 text-xs font-medium"
            style={{ backgroundColor: tag.color, color: readableInk(tag.color) }}
        >
            {tag.name}
        </span>
    );
}

// human description of a task's recurrence rule, e.g. "Every 2 weeks" or "Day 1 of each month"
export function recurrenceSummary(task: Pick<Task, 'recurrence_mode' | 'recurrence_interval' | 'recurrence_unit' | 'recurrence_day_of_month'>): string {
    if (task.recurrence_mode === 'monthly_day') {
        return t('tasks:recurrence_summary_monthly', { day: task.recurrence_day_of_month });
    }
    const unit = t(`tasks:recurrence_${task.recurrence_unit}`).toLowerCase();
    return t('tasks:recurrence_summary_interval', { count: task.recurrence_interval, unit });
}

// compact planned-date label for cards/tables, e.g. "Jul 20" or "Jul 20, 10:00 – 12:00"
export function formatPlannedDate(task: Pick<Task, 'planned_starts_at' | 'planned_ends_at' | 'is_all_day'>): string | null {
    if (!task.planned_starts_at) return null;

    const start = new Date(task.planned_starts_at);
    const end = task.planned_ends_at ? new Date(task.planned_ends_at) : null;

    if (task.is_all_day) {
        if (end && !isSameDay(start, end)) return `${format(start, 'MMM d')} – ${format(end, 'MMM d')}`;
        return format(start, 'MMM d');
    }

    if (end) return `${format(start, 'MMM d, HH:mm')} – ${format(end, isSameDay(start, end) ? 'HH:mm' : 'MMM d, HH:mm')}`;
    return format(start, 'MMM d, HH:mm');
}

// plain-text snippet from rich-text html, for compact previews (cards, tables)
export function stripHtml(html: string | null | undefined): string {
    if (!html) return '';
    if (typeof document === 'undefined') return html.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
    // DOMParser builds an inert document: unlike innerHTML, no handler or image load runs
    const parsed = new DOMParser().parseFromString(html, 'text/html');
    return (parsed.body.textContent ?? '').replace(/\s+/g, ' ').trim();
}

// render whole minutes as "1h 30m" / "2h" / "45m"
function formatMins(totalMinutes: number): string | null {
    const m = Math.round(totalMinutes);
    if (Number.isNaN(m) || m <= 0) return null;
    const h = Math.floor(m / 60);
    const min = m % 60;
    if (h && min) return `${h}h ${min}m`;
    if (h) return `${h}h`;
    return `${min}m`;
}

// value already in minutes (logged time)
export function formatMinutes(value: string | number | null): string | null {
    if (value === null || value === undefined || value === '') return null;
    const n = typeof value === 'string' ? parseFloat(value) : value;
    return Number.isNaN(n) ? null : formatMins(n);
}

// value in decimal hours (estimates) -> shown in the same "Xh Ym" shape
export function formatHours(value: string | number | null): string | null {
    if (value === null || value === undefined || value === '') return null;
    const n = typeof value === 'string' ? parseFloat(value) : value;
    return Number.isNaN(n) ? null : formatMins(n * 60);
}

// parse a duration input into whole minutes. accepts "1:30" (h:m) or "1.5" (decimal hours)
export function parseDuration(input: string): number | null {
    const s = input.trim();
    if (!s) return null;
    if (s.includes(':')) {
        const [h, m] = s.split(':');
        const hh = parseInt(h || '0', 10);
        const mm = parseInt(m || '0', 10);
        if (Number.isNaN(hh) || Number.isNaN(mm) || mm > 59) return null;
        const total = hh * 60 + mm;
        return total > 0 ? total : null;
    }
    const n = parseFloat(s.replace(',', '.'));
    if (Number.isNaN(n) || n <= 0) return null;
    return Math.round(n * 60);
}
