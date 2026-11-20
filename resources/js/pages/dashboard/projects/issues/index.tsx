import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Plus } from 'lucide-react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { IssueDetailDialog } from '@/components/issues/issue-detail-dialog';
import { IssueFormDialog } from '@/components/issues/issue-form-dialog';
import { IssueList } from '@/components/issues/issue-list';
import type { AssignableUser, Issue, IssueAbilities, IssueProject, IssueTag } from '@/components/issues/types';
import { Button } from '@/components/ui/button';
import { hasPermission } from '@/lib/utils';
import type { BreadcrumbItem, SharedData, User } from '@/types';

interface Props {
    project: IssueProject;
    issues: Issue[];
    statuses: string[];
    priorities: string[];
    assignableUsers: AssignableUser[];
    tags: IssueTag[];
    can: IssueAbilities;
}

export default function IssuesIndex({ project, issues, statuses, priorities, assignableUsers, tags, can }: Props) {
    const { user } = usePage<SharedData>().props.auth as { user: User };
    const canModerate = hasPermission(user, 'admin.projects');

    const [formOpen, setFormOpen] = useState(false);
    const [formIssue, setFormIssue] = useState<Issue | null>(null);
    const [detailOpen, setDetailOpen] = useState(false);
    const [detailUuid, setDetailUuid] = useState<string | null>(null);

    // resolve from the live issues prop so the dialog reflects new comments
    const detailIssue = issues.find((issue) => issue.uuid === detailUuid) ?? null;

    // deep link: ?issue={uuid|ref} opens the matching issue's detail dialog on load
    useEffect(() => {
        const param = new URLSearchParams(window.location.search).get('issue');
        if (!param) return;
        const target = issues.find((issue) => issue.uuid === param || issue.ref === param);
        if (target) {
            setDetailUuid(target.uuid);
            setDetailOpen(true);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:projects'), href: '/dashboard/projects' },
        { title: project.name, href: `/dashboard/projects/${project.uuid}` },
        { title: t('dashboard:issues'), href: `/dashboard/projects/${project.uuid}/issues` },
    ];

    const openCreate = () => {
        setFormIssue(null);
        setFormOpen(true);
    };

    const openDetail = (issue: Issue) => {
        setDetailUuid(issue.uuid);
        setDetailOpen(true);
    };

    const openEdit = (issue: Issue) => {
        setDetailOpen(false);
        setFormIssue(issue);
        setFormOpen(true);
    };

    const createButton = can.create && (
        <Button onClick={openCreate}>
            <Plus className="size-4" />
            {t('issues:create')}
        </Button>
    );

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={`${project.name} / ${t('dashboard:issues')}`}>
            <div className="mx-auto w-full max-w-7xl space-y-5">
                <header className="flex flex-wrap items-end justify-between gap-3">
                    <div className="space-y-1">
                        <h1 className="text-2xl font-semibold tracking-tight">{t('dashboard:issues')}</h1>
                        <p className="text-sm text-muted-foreground">{t('issues:page_description', { project: project.name })}</p>
                    </div>
                    {createButton}
                </header>

                <IssueList issues={issues} currentUserId={user.id} onOpen={openDetail} emptyAction={createButton} />
            </div>

            <IssueFormDialog
                open={formOpen}
                onOpenChange={setFormOpen}
                project={project}
                issue={formIssue}
                statuses={statuses}
                priorities={priorities}
                assignableUsers={assignableUsers}
                tags={tags}
                canTriage={can.triage}
            />

            <IssueDetailDialog
                open={detailOpen}
                onOpenChange={setDetailOpen}
                issue={detailIssue}
                project={project}
                statuses={statuses}
                priorities={priorities}
                assignableUsers={assignableUsers}
                onEdit={openEdit}
                can={can}
                currentUserId={user.id}
                canModerate={canModerate}
            />
        </AdminLayout>
    );
}
