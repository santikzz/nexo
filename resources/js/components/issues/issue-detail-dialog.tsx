import { router } from '@inertiajs/react';
import { Link2, MoreHorizontal, SquarePen, Trash2 } from 'lucide-react';
import { useState } from 'react';
import toast from 'react-hot-toast';

import { ConfirmDeleteDialog } from '@/components/nebula/confirm-delete-dialog';
import { RichTextContent } from '@/components/nebula/rich-text';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import { IssueComposer } from './issue-composer';
import { IssueDetailsPanel } from './issue-details-panel';
import { IssueReviewBanner } from './issue-review-banner';
import { IssueTimeline, isPost, type ActivityFilter } from './issue-timeline';
import type { AssignableUser, Issue, IssueAbilities, IssueProject } from './types';

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    issue: Issue | null;
    project: IssueProject;
    statuses: string[];
    priorities: string[];
    assignableUsers: AssignableUser[];
    onEdit: (issue: Issue) => void;
    can: IssueAbilities;
    currentUserId: number;
    canModerate: boolean; // may delete any post
}

/**
 * The issue view, Jira layout: summary, description and activity on the left,
 * the status control and the details panel on the right. Staff triage inline
 * from the panel; edit/delete live in the overflow menu.
 */
export function IssueDetailDialog({ open, onOpenChange, issue, project, statuses, priorities, assignableUsers, onEdit, can, currentUserId, canModerate }: Props) {
    const [filter, setFilter] = useState<ActivityFilter>('all');
    const [deleteOpen, setDeleteOpen] = useState(false);

    if (!issue) return null;

    const base = `/dashboard/projects/${project.uuid}/issues/${issue.uuid}`;
    const posts = issue.comments.filter(isPost).length;

    const handleDelete = () => {
        router.delete(base, {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    const deleteComment = (uuid: string) => {
        router.delete(`${base}/comments/${uuid}`, { preserveScroll: true, preserveState: true, only: ['issues'] });
    };

    // the update endpoint takes the full issue; send it with the changed field
    const triage = (patch: Partial<{ status: string; priority: string; assigned_to: number | null }>) => {
        router.put(
            base,
            {
                title: issue.title,
                description: issue.description,
                status: issue.status,
                priority: issue.priority,
                assigned_to: issue.assignee?.id ?? null,
                tag_ids: issue.tags.map((tag) => tag.id),
                ...patch,
            },
            { preserveScroll: true, preserveState: true, only: ['issues'] },
        );
    };

    const copyLink = () => {
        const url = `${window.location.origin}/dashboard/projects/${project.uuid}/issues?issue=${issue.uuid}`;
        navigator.clipboard.writeText(url).then(() => toast.success(t('issues:link_copied')));
    };

    const filters: { key: ActivityFilter; label: string }[] = [
        { key: 'all', label: t('issues:filter_all') },
        { key: 'comments', label: `${t('issues:filter_comments')} ${posts}` },
        { key: 'history', label: t('issues:filter_history') },
    ];

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="flex h-[92vh] max-w-[calc(100%-1rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[min(1200px,94vw)]">
                {/* top bar: where am I + actions */}
                <div className="flex h-12 shrink-0 items-center gap-2 border-b pr-12 pl-4 text-sm">
                    <span className="truncate text-muted-foreground">{project.name}</span>
                    <span className="text-muted-foreground">/</span>
                    <span className="font-semibold tabular-nums">#{issue.ref}</span>
                    <div className="ml-auto flex items-center gap-1">
                        <Button variant="ghost" size="sm" onClick={copyLink}>
                            <Link2 className="size-4" />
                            <span className="hidden sm:inline">{t('issues:copy_link')}</span>
                        </Button>
                        {issue.can.modify && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="ghost" size="icon" className="size-8" aria-label={t('projects:options')}>
                                        <MoreHorizontal className="size-4" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem onSelect={() => onEdit(issue)}>
                                        <SquarePen className="size-4" />
                                        {t('common:edit')}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem onSelect={() => setDeleteOpen(true)} className="text-destructive focus:text-destructive">
                                        <Trash2 className="size-4 text-destructive" />
                                        {t('common:delete')}
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        )}
                    </div>
                </div>

                <div className="grid min-h-0 flex-1 overflow-y-auto lg:grid-cols-[minmax(0,1fr)_340px] lg:overflow-hidden">
                    {/* main column */}
                    <div className="flex min-h-0 flex-col gap-6 px-4 py-5 sm:px-6 lg:overflow-y-auto">
                        <DialogTitle className="text-xl leading-snug font-semibold text-balance sm:text-2xl">{issue.title}</DialogTitle>
                        <DialogDescription className="sr-only">{t('issues:form_description')}</DialogDescription>

                        {issue.can.review && <IssueReviewBanner url={`${base}/review`} />}

                        {/* details sit under the title on small screens */}
                        <div className="lg:hidden">
                            <IssueDetailsPanel
                                issue={issue}
                                statuses={statuses}
                                priorities={priorities}
                                assignableUsers={assignableUsers}
                                canTriage={can.triage}
                                onChange={triage}
                            />
                        </div>

                        <section className="space-y-2">
                            <h3 className="text-base font-semibold">{t('issues:description')}</h3>
                            {issue.description ? (
                                <RichTextContent html={issue.description} />
                            ) : (
                                <p className="text-sm text-muted-foreground">{t('issues:no_description')}</p>
                            )}
                        </section>

                        <section className="space-y-4">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h3 className="text-base font-semibold">{t('issues:activity')}</h3>
                                <div role="tablist" aria-label={t('issues:activity')} className="flex gap-1">
                                    {filters.map((f) => (
                                        <button
                                            key={f.key}
                                            type="button"
                                            role="tab"
                                            aria-selected={filter === f.key}
                                            onClick={() => setFilter(f.key)}
                                            className={cn(
                                                'h-7 rounded-md px-2.5 text-[13px] font-medium transition-colors',
                                                filter === f.key ? 'bg-accent text-foreground' : 'text-muted-foreground hover:bg-muted',
                                            )}
                                        >
                                            {f.label}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            <IssueTimeline comments={issue.comments} filter={filter} currentUserId={currentUserId} canModerate={canModerate} onDelete={deleteComment} />

                            <IssueComposer url={`${base}/comments`} canNote={can.internal} canReopen={can.triage} disabled={!issue.can.comment} />
                        </section>
                    </div>

                    {/* side column */}
                    <aside className="hidden border-l bg-sidebar p-5 lg:block lg:overflow-y-auto">
                        <IssueDetailsPanel
                            issue={issue}
                            statuses={statuses}
                            priorities={priorities}
                            assignableUsers={assignableUsers}
                            canTriage={can.triage}
                            onChange={triage}
                        />
                    </aside>
                </div>
            </DialogContent>

            <ConfirmDeleteDialog
                open={deleteOpen}
                onOpenChange={setDeleteOpen}
                onConfirm={handleDelete}
                title={t('issues:delete_title')}
                description={t('issues:delete_description')}
            />
        </Dialog>
    );
}
