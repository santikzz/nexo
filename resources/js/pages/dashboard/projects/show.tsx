import { Link, usePage } from '@inertiajs/react';
import { format } from 'date-fns';
import { CircleDot, ListTodo, Settings2, Users } from 'lucide-react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { StatCard, StatStrip } from '@/components/admin/dashboard/stat-card';
import { RoleBadge } from '@/components/admin/role-badge';
import { DetailRow, Panel } from '@/components/nebula/panel';
import { UserAvatar } from '@/components/nebula/user-avatar';
import type { AssignableUser } from '@/components/nebula/user-multi-select';
import { ProjectStatusLozenge } from '@/components/projects/project-meta';
import { MemberName, ProjectMembersPanel, type ProjectMember } from '@/components/projects/project-members-panel';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem, SharedData } from '@/types';

type MemberSummary = Omit<ProjectMember, 'id' | 'locked' | 'permissions' | 'role_permissions' | 'custom_permissions'>;

interface ProjectData<Member> {
    uuid: string;
    name: string;
    description?: string | null;
    status: string;
    color: string;
    currency: string;
    logo?: string | null;
    created_at: string;
    members: Member[];
}

// the access fields and the member picker only reach the people who manage members
type Props =
    | { canManage: false; project: ProjectData<MemberSummary> }
    | { canManage: true; project: ProjectData<ProjectMember>; assignableUsers: AssignableUser[]; permissionCatalog: string[] };

function MemberRow({ member }: { member: MemberSummary }) {
    return (
        <li className="flex items-center gap-3 px-4 py-2.5">
            <UserAvatar user={{ name: member.name, avatar: member.avatar ?? undefined }} className="size-8" />
            <div className="flex min-w-0 flex-1 flex-col">
                <MemberName member={member} />
                {member.title && <span className="truncate text-xs text-muted-foreground">{member.title}</span>}
            </div>
            <div className="flex flex-wrap justify-end gap-1">
                {member.roles.map((role) => (
                    <RoleBadge key={role.name} name={role.name} color={role.color} />
                ))}
            </div>
        </li>
    );
}

export default function ShowProject(props: Props) {
    const { project, canManage } = props;
    const { navProjects } = usePage<SharedData>().props;
    const base = `/dashboard/projects/${project.uuid}`;

    // counts and section access come from the nav entry the layout already loads
    const nav = navProjects?.find((item) => item.uuid === project.uuid);
    const can = (permission: string) => nav?.permissions?.includes(permission) ?? false;

    // only the sections the viewer may open; the strip sizes itself to what is left
    const stats = [
        can('tasks.view') && (
            <StatCard key="tasks" icon={ListTodo} label={t('projects:pending_tasks')} value={nav?.pendingTasks ?? 0} href={`${base}/tasks`} />
        ),
        can('issues.view') && (
            <StatCard key="issues" icon={CircleDot} label={t('projects:open_issues')} value={nav?.openIssues ?? 0} href={`${base}/issues`} />
        ),
        <StatCard key="members" icon={Users} label={t('projects:members')} value={project.members.length} />,
    ].filter(Boolean);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:projects'), href: '/dashboard/projects' },
        { title: project.name, href: base },
    ];

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={project.name}>
            <div className="mx-auto w-full max-w-5xl space-y-4">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex min-w-0 items-center gap-2.5">
                        <h1 className="text-xl font-semibold tracking-tight">{t('projects:details')}</h1>
                        <ProjectStatusLozenge status={project.status} />
                    </div>
                    {canManage && (
                        <Button variant="outline" size="sm" asChild>
                            <Link href={`${base}/edit`}>
                                <Settings2 className="size-4" />
                                {t('projects:settings')}
                            </Link>
                        </Button>
                    )}
                </header>

                <StatStrip className={cn('grid-cols-1', stats.length > 1 && 'sm:grid-cols-2', stats.length > 2 && 'md:grid-cols-3')}>
                    {stats}
                </StatStrip>

                <div className="grid gap-4 lg:grid-cols-[1fr_320px]">
                    <div className="min-w-0 space-y-4">
                        <Panel title={t('projects:about')}>
                            {project.description ? (
                                <p className="max-w-prose text-sm whitespace-pre-line">{project.description}</p>
                            ) : (
                                <p className="text-sm text-muted-foreground">{t('projects:no_description')}</p>
                            )}
                        </Panel>

                        {props.canManage ? (
                            <ProjectMembersPanel
                                projectUuid={project.uuid}
                                members={props.project.members}
                                assignableUsers={props.assignableUsers}
                                catalog={props.permissionCatalog}
                            />
                        ) : (
                            <Panel
                                title={t('projects:members')}
                                actions={<span className="text-xs font-medium text-muted-foreground tabular-nums">{project.members.length}</span>}
                                flush
                            >
                                {project.members.length === 0 ? (
                                    <p className="p-4 text-sm text-muted-foreground">{t('projects:no_members')}</p>
                                ) : (
                                    <ul className="divide-y">
                                        {props.project.members.map((member) => (
                                            <MemberRow key={member.uuid} member={member} />
                                        ))}
                                    </ul>
                                )}
                            </Panel>
                        )}
                    </div>

                    <Panel title={t('people:details')} className="self-start">
                        <dl>
                            <DetailRow label={t('projects:currency')}>
                                <span className="tabular-nums">{project.currency}</span>
                            </DetailRow>
                            <DetailRow label={t('dashboard:created')}>
                                <span className="tabular-nums">{format(new Date(project.created_at), 'PP')}</span>
                            </DetailRow>
                            <DetailRow label={t('projects:color')}>
                                <span className="flex items-center gap-2">
                                    <span className="size-3 shrink-0 rounded-sm" style={{ backgroundColor: project.color }} aria-hidden />
                                    <span className="text-xs uppercase tabular-nums">{project.color}</span>
                                </span>
                            </DetailRow>
                        </dl>
                    </Panel>
                </div>
            </div>
        </AdminLayout>
    );
}
