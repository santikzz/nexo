import { format } from 'date-fns';
import { Check, ChevronDown } from 'lucide-react';
import type { ReactNode } from 'react';

import { UserAvatar } from '@/components/nebula/user-avatar';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { cn } from '@/lib/utils';
import { IssuePriority, IssueStatusDot, IssueStatusLozenge, TagBadge } from './issue-meta';
import type { AssignableUser, Issue, IssueUser } from './types';

const UNASSIGNED = 'none';

interface Props {
    issue: Issue;
    statuses: string[];
    priorities: string[];
    assignableUsers: AssignableUser[];
    canTriage: boolean;
    onChange: (patch: Partial<{ status: string; priority: string; assigned_to: number | null }>) => void;
}

// solid status button that opens the status menu; staff only
const statusButton: Record<string, string> = {
    open: 'bg-lozenge-open text-white hover:brightness-110',
    in_progress: 'bg-lozenge-progress text-white hover:brightness-110',
    pending_review: 'bg-lozenge-review text-white hover:brightness-110',
    resolved: 'bg-lozenge-resolved text-white hover:brightness-110',
    closed: 'bg-muted text-foreground ring-1 ring-inset ring-border hover:bg-accent',
};

/**
 * Right-hand column of the issue view: the status control on top, then a
 * label / value panel. Triage fields are inline selects for staff and plain
 * values for everyone else.
 */
export function IssueDetailsPanel({ issue, statuses, priorities, assignableUsers, canTriage, onChange }: Props) {
    return (
        <div className="flex flex-col gap-4">
            {canTriage ? (
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <button
                            type="button"
                            className={cn(
                                'flex h-8 w-fit items-center gap-2 rounded-md px-3 text-xs font-bold tracking-wide uppercase transition focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-1 focus-visible:outline-none',
                                statusButton[issue.status] ?? statusButton.closed,
                            )}
                        >
                            {t(`issues:status_${issue.status}`)}
                            <ChevronDown className="size-4" />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="start" className="w-52">
                        {statuses.map((status) => (
                            <DropdownMenuItem key={status} onSelect={() => status !== issue.status && onChange({ status })}>
                                <IssueStatusDot status={status} />
                                {t(`issues:status_${status}`)}
                                {status === issue.status && <Check className="ml-auto size-4 text-primary" />}
                            </DropdownMenuItem>
                        ))}
                    </DropdownMenuContent>
                </DropdownMenu>
            ) : (
                <IssueStatusLozenge status={issue.status} className="h-8 w-fit px-3 text-xs" />
            )}

            <section className="rounded-lg border">
                <h3 className="flex h-10 items-center border-b px-4 text-[13px] font-semibold">{t('issues:details')}</h3>
                <dl className="grid gap-3 p-4 text-sm">
                    <Row label={t('issues:assignee')}>
                        {canTriage ? (
                            <Select
                                value={issue.assignee ? String(issue.assignee.id) : UNASSIGNED}
                                onValueChange={(v) => onChange({ assigned_to: v === UNASSIGNED ? null : Number(v) })}
                            >
                                <SelectTrigger className="-ml-3 h-8 w-[calc(100%+0.75rem)] border-transparent bg-transparent shadow-none hover:bg-accent dark:bg-transparent">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={UNASSIGNED}>{t('issues:unassigned')}</SelectItem>
                                    {assignableUsers.map((u) => (
                                        <SelectItem key={u.id} value={String(u.id)}>
                                            <UserAvatar user={{ name: u.name, avatar: u.avatar ?? undefined }} className="size-5 text-[9px]" />
                                            {u.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        ) : (
                            <Person user={issue.assignee} empty={t('issues:unassigned')} />
                        )}
                    </Row>

                    <Row label={t('issues:priority')}>
                        {canTriage ? (
                            <Select value={issue.priority} onValueChange={(priority) => onChange({ priority })}>
                                <SelectTrigger className="-ml-3 h-8 w-[calc(100%+0.75rem)] border-transparent bg-transparent shadow-none hover:bg-accent dark:bg-transparent">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {priorities.map((p) => (
                                        <SelectItem key={p} value={p}>
                                            <IssuePriority priority={p} />
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        ) : (
                            <IssuePriority priority={issue.priority} />
                        )}
                    </Row>

                    <Row label={t('issues:reporter')}>
                        <Person user={issue.reporter} empty="-" />
                    </Row>

                    <Row label={t('issues:tags')}>
                        {issue.tags.length === 0 ? (
                            <span className="text-muted-foreground">-</span>
                        ) : (
                            <span className="flex flex-wrap gap-1">
                                {issue.tags.map((tag) => (
                                    <TagBadge key={tag.id} tag={tag} />
                                ))}
                            </span>
                        )}
                    </Row>

                    <Row label={t('dashboard:created')}>
                        <span className="tabular-nums">{format(new Date(issue.created_at), 'PPp')}</span>
                    </Row>

                    {issue.resolved_at && (
                        <Row label={t('issues:resolved_at')}>
                            <span className="tabular-nums">{format(new Date(issue.resolved_at), 'PPp')}</span>
                        </Row>
                    )}
                </dl>
            </section>
        </div>
    );
}

function Row({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid min-h-8 grid-cols-[104px_1fr] items-center gap-2">
            <dt className="text-[13px] text-muted-foreground">{label}</dt>
            <dd className="min-w-0">{children}</dd>
        </div>
    );
}

function Person({ user, empty }: { user: IssueUser | null; empty: string }) {
    if (!user) return <span className="text-muted-foreground">{empty}</span>;

    return (
        <span className="flex min-w-0 items-center gap-2">
            <UserAvatar user={{ name: user.name, avatar: user.avatar ?? undefined }} className="size-6 text-[10px]" />
            <span className="truncate">{user.name}</span>
        </span>
    );
}
