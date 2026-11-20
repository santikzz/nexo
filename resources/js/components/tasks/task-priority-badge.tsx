import { Flag } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';

// flag color per priority tier: low blue, medium green, high orange, urgent red. the label names the tier
const tierStyle: Record<string, string> = {
    low: 'text-blue-600 dark:text-blue-400',
    medium: 'text-emerald-600 dark:text-emerald-400',
    high: 'text-amber-600 dark:text-amber-400',
    urgent: 'text-red-600 dark:text-red-400',
};

export function TaskPriorityBadge({ priority, className }: { priority: string; className?: string }) {
    return (
        <Badge variant="outline" className={cn('gap-1 bg-card capitalize', className)}>
            <Flag className={cn('size-3', tierStyle[priority])} />
            {t(`tasks:priority_${priority}`)}
        </Badge>
    );
}
