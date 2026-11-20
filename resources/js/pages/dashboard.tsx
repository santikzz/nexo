import { Deferred, usePage } from '@inertiajs/react';
import { Clock, ListTodo, TicketCheck, Timer } from 'lucide-react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { ActivityFeed } from '@/components/admin/dashboard/activity-feed';
import { ProjectHours, type ProjectHours as ProjectHoursRow } from '@/components/admin/dashboard/project-hours';
import { RecentDocuments, type RecentDocument } from '@/components/admin/dashboard/recent-documents';
import { RecentIssues, type RecentIssue } from '@/components/admin/dashboard/recent-issues';
import { RecentTasks, type RecentTask } from '@/components/admin/dashboard/recent-tasks';
import { StatCard, StatStrip } from '@/components/admin/dashboard/stat-card';
import { UpcomingEvents, type UpcomingEvent } from '@/components/admin/dashboard/upcoming-events';
import { formatHours, formatMinutes } from '@/components/tasks/task-meta';
import { Card, CardContent } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { dashboard } from '@/routes';
import { type AppNotification, type BreadcrumbItem, type SharedData } from '@/types';

interface Stats {
    pending_tasks: number;
    pending_estimated_hours: number;
    open_issues: number;
    worked_minutes_month: number;
}

interface Props {
    stats: Stats;
    can: { tasks: boolean; calendar: boolean; timesheet: boolean };
    // deferred: undefined until the follow-up request resolves them.
    recentTasks?: RecentTask[];
    recentIssues?: RecentIssue[];
    upcomingEvents?: UpcomingEvent[];
    projectHours?: ProjectHoursRow[];
    recentDocuments?: RecentDocument[];
    recentActivity?: AppNotification[];
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: t('dashboard:dashboard'),
        href: dashboard().url,
    },
];

export default function Dashboard({
    stats,
    can,
    recentTasks,
    recentIssues,
    upcomingEvents,
    projectHours,
    recentDocuments,
    recentActivity,
}: Props) {
    const { auth } = usePage<SharedData>().props;

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('dashboard:dashboard')}>
            <div className="flex flex-1 flex-col gap-4">
                <header className="space-y-1">
                    <h1 className="text-2xl font-semibold tracking-tight">{t('home:greeting', { name: auth.user.name })}</h1>
                    <p className="text-sm text-muted-foreground">{t('home:welcome_back')}</p>
                </header>

                <StatStrip className={can.tasks ? 'sm:grid-cols-2 lg:grid-cols-4' : undefined}>
                    {can.tasks && (
                        <>
                            <StatCard
                                icon={ListTodo}
                                label={t('home:pending_tasks')}
                                value={stats.pending_tasks}
                                href="/dashboard/projects"
                            />
                            <StatCard
                                icon={Timer}
                                label={t('home:pending_estimated')}
                                value={formatHours(stats.pending_estimated_hours) ?? '0h'}
                            />
                        </>
                    )}
                    <StatCard
                        icon={TicketCheck}
                        label={t('home:open_issues')}
                        value={stats.open_issues}
                        href="/dashboard/issues"
                    />
                    {can.tasks && (
                        <StatCard
                            icon={Clock}
                            label={t('home:worked_this_month')}
                            value={formatMinutes(stats.worked_minutes_month) ?? '0h'}
                            href={can.timesheet ? '/dashboard/timesheet' : undefined}
                        />
                    )}
                </StatStrip>

                {can.tasks && (
                    <Deferred data="recentTasks" fallback={<CardSkeleton />}>
                        <RecentTasks tasks={recentTasks ?? []} />
                    </Deferred>
                )}

                <Deferred data="recentActivity" fallback={<CardSkeleton />}>
                    <ActivityFeed activity={recentActivity ?? []} />
                </Deferred>

                <div className="grid items-stretch gap-4 md:grid-cols-2">
                    {can.calendar && (
                        <Deferred data="upcomingEvents" fallback={<CardSkeleton />}>
                            <UpcomingEvents events={upcomingEvents ?? []} />
                        </Deferred>
                    )}
                    <Deferred data="recentIssues" fallback={<CardSkeleton />}>
                        <RecentIssues issues={recentIssues ?? []} />
                    </Deferred>
                    <Deferred data="recentDocuments" fallback={<CardSkeleton />}>
                        <RecentDocuments documents={recentDocuments ?? []} />
                    </Deferred>
                    {can.tasks && (
                        <Deferred data="projectHours" fallback={<CardSkeleton />}>
                            <ProjectHours projects={projectHours ?? []} />
                        </Deferred>
                    )}
                </div>
            </div>
        </AdminLayout>
    );
}

function CardSkeleton() {
    return (
        <Card>
            <CardContent className="flex flex-col gap-3 py-2">
                <Skeleton className="h-5 w-40" />
                <Skeleton className="h-4 w-full" />
                <Skeleton className="h-4 w-5/6" />
                <Skeleton className="h-4 w-2/3" />
            </CardContent>
        </Card>
    );
}
