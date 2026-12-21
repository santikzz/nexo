import { format } from 'date-fns';
import { ExternalLink } from 'lucide-react';
import { useMemo, useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';

import { engagementRate, formatNumber, inPeriod, kindOf, metric, PERIODS, type PostKind } from './post-metrics';
import { PostTypeAverages } from './post-type-averages';
import type { SocialPost } from './types';

const KINDS: PostKind[] = ['all', 'reel', 'carousel_album', 'image'];

const SORTS = ['published_at', 'reach', 'views', 'total_interactions', 'engagement', 'saved', 'shares'] as const;
type Sort = (typeof SORTS)[number];

const PAGE = 10;

const sortValue = (post: SocialPost, sort: Sort): number => {
    if (sort === 'published_at') return post.published_at ? new Date(post.published_at).getTime() : 0;
    if (sort === 'engagement') return engagementRate(post) ?? -1;
    return metric(post, sort) ?? -1;
};

export function PostsCard({ posts }: { posts: SocialPost[] }) {
    const [kind, setKind] = useState<PostKind>('all');
    const [days, setDays] = useState<number>(90);
    const [sort, setSort] = useState<Sort>('reach');
    const [visible, setVisible] = useState(PAGE);

    const inRange = useMemo(() => posts.filter((post) => inPeriod(post, days)), [posts, days]);

    const rows = useMemo(
        () => inRange.filter((post) => kind === 'all' || kindOf(post) === kind).sort((a, b) => sortValue(b, sort) - sortValue(a, sort)),
        [inRange, kind, sort],
    );

    if (posts.length === 0) return null;

    const reels = kind === 'reel';

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('marketing:posts_title')}</CardTitle>
                <CardDescription>{t('marketing:posts_description')}</CardDescription>
            </CardHeader>
            <CardContent className="space-y-5">
                <div className="flex flex-wrap items-center gap-2">
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        value={kind}
                        onValueChange={(value) => {
                            if (!value) return;
                            setKind(value as PostKind);
                            setVisible(PAGE);
                        }}
                    >
                        {KINDS.map((value) => (
                            <ToggleGroupItem key={value} value={value} className="px-3 text-xs">
                                {t(`marketing:post_kind_${value}`)}
                            </ToggleGroupItem>
                        ))}
                    </ToggleGroup>

                    <Select value={String(days)} onValueChange={(value) => setDays(Number(value))}>
                        <SelectTrigger className="h-8 w-40 text-xs">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {PERIODS.map((value) => (
                                <SelectItem key={value} value={String(value)}>
                                    {value === 0 ? t('marketing:period_all') : t('marketing:period_days', { count: value })}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select value={sort} onValueChange={(value) => setSort(value as Sort)}>
                        <SelectTrigger className="h-8 w-48 text-xs">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {SORTS.map((value) => (
                                <SelectItem key={value} value={value}>
                                    {t('marketing:sort_by', {
                                        metric: t(`marketing:post_metric_${value}`),
                                    })}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                {kind === 'all' && <PostTypeAverages posts={inRange} />}

                {rows.length === 0 ? (
                    <p className="text-sm text-muted-foreground">{t('marketing:posts_empty')}</p>
                ) : (
                    <div className="rounded-md border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('marketing:post_metric_post')}</TableHead>
                                    <TableHead className="text-right">{t('marketing:post_metric_reach')}</TableHead>
                                    <TableHead className="text-right">{t('marketing:post_metric_views')}</TableHead>
                                    <TableHead className="text-right">{t('marketing:post_metric_total_interactions')}</TableHead>
                                    <TableHead className="text-right">{t('marketing:post_metric_engagement')}</TableHead>
                                    <TableHead className="text-right">{t('marketing:post_metric_saved')}</TableHead>
                                    <TableHead className="text-right">{t('marketing:post_metric_shares')}</TableHead>
                                    {reels && (
                                        <>
                                            <TableHead className="text-right">{t('marketing:post_metric_avg_watch')}</TableHead>
                                            <TableHead className="text-right">{t('marketing:post_metric_skip_rate')}</TableHead>
                                        </>
                                    )}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.slice(0, visible).map((post) => (
                                    <PostRow key={post.id} post={post} reels={reels} />
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}

                {rows.length > visible && (
                    <Button variant="outline" size="sm" onClick={() => setVisible(visible + PAGE * 2)}>
                        {t('marketing:posts_more', { count: rows.length - visible })}
                    </Button>
                )}
            </CardContent>
        </Card>
    );
}

function PostRow({ post, reels }: { post: SocialPost; reels: boolean }) {
    const engagement = engagementRate(post);
    const watchMs = metric(post, 'ig_reels_avg_watch_time');
    const skipRate = metric(post, 'reels_skip_rate');

    return (
        <TableRow>
            <TableCell className="max-w-xs">
                <div className="flex items-center gap-2 text-xs text-muted-foreground">
                    <Badge variant="secondary">{t(`marketing:post_kind_${kindOf(post)}`)}</Badge>
                    {post.published_at && format(new Date(post.published_at), 'dd/MM/yyyy')}
                    {post.permalink && (
                        <a
                            href={post.permalink}
                            target="_blank"
                            rel="noreferrer"
                            aria-label={t('marketing:post_open')}
                            className="hover:text-foreground"
                        >
                            <ExternalLink className="size-3.5" />
                        </a>
                    )}
                </div>
                <p className="mt-1 truncate text-sm">{post.caption ?? '—'}</p>
            </TableCell>
            <TableCell className="text-right tabular-nums">{formatNumber(metric(post, 'reach'))}</TableCell>
            <TableCell className="text-right tabular-nums">{formatNumber(metric(post, 'views'))}</TableCell>
            <TableCell className="text-right tabular-nums">{formatNumber(metric(post, 'total_interactions'))}</TableCell>
            <TableCell className="text-right tabular-nums">{engagement === null ? '—' : `${formatNumber(engagement, 1)}%`}</TableCell>
            <TableCell className="text-right tabular-nums">{formatNumber(metric(post, 'saved'))}</TableCell>
            <TableCell className="text-right tabular-nums">{formatNumber(metric(post, 'shares'))}</TableCell>
            {reels && (
                <>
                    <TableCell className="text-right tabular-nums">{watchMs === null ? '—' : `${formatNumber(watchMs / 1000, 1)} s`}</TableCell>
                    <TableCell className="text-right tabular-nums">{skipRate === null ? '—' : `${formatNumber(skipRate, 1)}%`}</TableCell>
                </>
            )}
        </TableRow>
    );
}
