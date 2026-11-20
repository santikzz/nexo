import { router, usePage } from '@inertiajs/react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { IssueList } from '@/components/issues/issue-list';
import type { GlobalIssue } from '@/components/issues/types';
import type { BreadcrumbItem, SharedData } from '@/types';

interface Props {
    issues: GlobalIssue[];
}

export default function GlobalIssuesIndex({ issues }: Props) {
    const { auth } = usePage<SharedData>().props;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:issues'), href: '/dashboard/issues' },
    ];

    const openIssue = (issue: GlobalIssue) => {
        router.get(`/dashboard/projects/${issue.project.uuid}/issues`, { issue: issue.uuid });
    };

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('dashboard:issues')}>
            <div className="mx-auto w-full max-w-7xl space-y-5">
                <header className="space-y-1">
                    <h1 className="text-2xl font-semibold tracking-tight">{t('issues:all_issues')}</h1>
                    <p className="text-sm text-muted-foreground">{t('issues:all_issues_description')}</p>
                </header>

                <IssueList issues={issues} currentUserId={auth.user.id} onOpen={openIssue} showProject />
            </div>
        </AdminLayout>
    );
}
