import { Link } from '@inertiajs/react';
import { formatDistanceToNow } from 'date-fns';
import { MessageSquare } from 'lucide-react';

import { IssuePriority, IssueStatusLozenge } from '@/components/issues/issue-meta';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

export interface RecentIssue {
    uuid: string;
    ref: string;
    title: string;
    status: string;
    priority: string;
    comments_count: number;
    project: { uuid: string; name: string; color: string };
    created_at: string;
}

export function RecentIssues({ issues }: { issues: RecentIssue[] }) {
    return (
        <Card className="flex h-full flex-col gap-0 p-0">
            <CardHeader className="border-b p-5">
                <CardTitle>{t('home:recent_issues')}</CardTitle>
                <CardDescription>{t('home:recent_issues_hint')}</CardDescription>
            </CardHeader>
            <CardContent className="flex h-72 flex-col overflow-y-auto p-0">
                {issues.length === 0 ? (
                    <div className="flex flex-1 items-center justify-center text-sm text-muted-foreground">
                        {t('home:no_open_issues')}
                    </div>
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead className="w-20">{t('issues:ref')}</TableHead>
                                <TableHead>{t('issues:title')}</TableHead>
                                <TableHead>{t('dashboard:projects')}</TableHead>
                                <TableHead>{t('common:status')}</TableHead>
                                <TableHead>{t('issues:priority')}</TableHead>
                                <TableHead className="text-right">{t('issues:comments')}</TableHead>
                                <TableHead>{t('dashboard:created')}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {issues.map((issue) => {
                                const href = `/dashboard/projects/${issue.project.uuid}/issues?issue=${issue.uuid}`;
                                return (
                                    <TableRow key={issue.uuid} className="cursor-pointer">
                                        <TableCell className="text-xs font-semibold text-muted-foreground tabular-nums">
                                            <Link href={href}>#{issue.ref}</Link>
                                        </TableCell>
                                        <TableCell className="font-medium">
                                            <Link href={href}>{issue.title}</Link>
                                        </TableCell>
                                        <TableCell>
                                            <Link
                                                href={`/dashboard/projects/${issue.project.uuid}/issues`}
                                                className="flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                                            >
                                                <span className="size-2.5 shrink-0 rounded-full" style={{ backgroundColor: issue.project.color }} />
                                                {issue.project.name}
                                            </Link>
                                        </TableCell>
                                        <TableCell>
                                            <IssueStatusLozenge status={issue.status} />
                                        </TableCell>
                                        <TableCell>
                                            <IssuePriority priority={issue.priority} />
                                        </TableCell>
                                        <TableCell className="text-right text-sm text-muted-foreground">
                                            <span className="inline-flex items-center gap-1">
                                                <MessageSquare className="size-3.5" />
                                                {issue.comments_count}
                                            </span>
                                        </TableCell>
                                        <TableCell className="text-sm whitespace-nowrap text-muted-foreground">
                                            {formatDistanceToNow(new Date(issue.created_at), { addSuffix: true })}
                                        </TableCell>
                                    </TableRow>
                                );
                            })}
                        </TableBody>
                    </Table>
                )}
            </CardContent>
        </Card>
    );
}
