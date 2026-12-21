import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

import { average, engagementRate, formatNumber, kindOf, metric } from './post-metrics';
import type { SocialPost } from './types';

const KINDS = ['reel', 'carousel_album', 'image'] as const;

// average performance of each kind of post in the selected period
export function PostTypeAverages({ posts }: { posts: SocialPost[] }) {
    const rows = KINDS.map((kind) => {
        const group = posts.filter((post) => kindOf(post) === kind);
        return {
            kind,
            count: group.length,
            reach: average(group.map((post) => metric(post, 'reach'))),
            views: average(group.map((post) => metric(post, 'views'))),
            interactions: average(group.map((post) => metric(post, 'total_interactions'))),
            engagement: average(group.map(engagementRate)),
        };
    }).filter((row) => row.count > 0);

    if (rows.length < 2) return null;

    return (
        <div className="space-y-2">
            <h3 className="text-sm font-medium text-muted-foreground">{t('marketing:posts_by_type')}</h3>
            <div className="rounded-md border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('marketing:posts_type')}</TableHead>
                            <TableHead className="text-right">{t('marketing:posts_count')}</TableHead>
                            <TableHead className="text-right">{t('marketing:posts_avg_reach')}</TableHead>
                            <TableHead className="text-right">{t('marketing:posts_avg_views')}</TableHead>
                            <TableHead className="text-right">{t('marketing:posts_avg_interactions')}</TableHead>
                            <TableHead className="text-right">{t('marketing:posts_engagement')}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((row) => (
                            <TableRow key={row.kind}>
                                <TableCell className="font-medium">{t(`marketing:post_kind_${row.kind}`)}</TableCell>
                                <TableCell className="text-right tabular-nums">{row.count}</TableCell>
                                <TableCell className="text-right tabular-nums">{formatNumber(row.reach)}</TableCell>
                                <TableCell className="text-right tabular-nums">{formatNumber(row.views)}</TableCell>
                                <TableCell className="text-right tabular-nums">{formatNumber(row.interactions, 1)}</TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {row.engagement === null ? '—' : `${formatNumber(row.engagement, 1)}%`}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
        </div>
    );
}
