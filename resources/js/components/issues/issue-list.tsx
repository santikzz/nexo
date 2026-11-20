import { formatDistanceToNowStrict } from 'date-fns';
import { Inbox, MessageSquare } from 'lucide-react';
import { useMemo, useState, type ReactNode } from 'react';

import { UserAvatar } from '@/components/nebula/user-avatar';
import { SearchInput } from '@/components/ui/search-input';
import { cn } from '@/lib/utils';
import { IssuePriority, IssueStatusLozenge, TagBadge, isOpenStatus } from './issue-meta';
import type { IssueTag, IssueUser } from './types';

// the fields both the project page and the cross-project overview carry
export interface IssueRow {
    uuid: string;
    ref: string;
    title: string;
    status: string;
    priority: string;
    comments_count: number;
    assignee: IssueUser | null;
    reporter: IssueUser | null;
    tags: IssueTag[];
    project?: { uuid: string; name: string; color: string };
    created_at: string;
}

type View = 'open' | 'assigned' | 'reported' | 'all';

interface Props<T extends IssueRow> {
    issues: T[];
    currentUserId: number;
    onOpen: (issue: T) => void;
    showProject?: boolean;
    // shown inside the empty state when the list has no issues at all
    emptyAction?: ReactNode;
}

const ago = (date: string) => formatDistanceToNowStrict(new Date(date), { addSuffix: true });

/**
 * Jira-style issue list: quick views + search over the loaded issues, a dense
 * bordered table on desktop and stacked rows on mobile.
 */
export function IssueList<T extends IssueRow>({ issues, currentUserId, onOpen, showProject = false, emptyAction }: Props<T>) {
    const [view, setView] = useState<View>('open');
    const [query, setQuery] = useState('');

    const views: { key: View; label: string; match: (issue: IssueRow) => boolean }[] = [
        { key: 'open', label: t('issues:view_open'), match: (i) => isOpenStatus(i.status) },
        { key: 'assigned', label: t('issues:view_assigned'), match: (i) => i.assignee?.id === currentUserId },
        { key: 'reported', label: t('issues:view_reported'), match: (i) => i.reporter?.id === currentUserId },
        { key: 'all', label: t('issues:view_all'), match: () => true },
    ];

    const active = views.find((v) => v.key === view) ?? views[0];

    const visible = useMemo(() => {
        const term = query.trim().toLowerCase().replace(/^#/, '');
        return issues
            .filter(active.match)
            .filter((i) => term === '' || i.title.toLowerCase().includes(term) || i.ref.includes(term));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [issues, view, query]);

    if (issues.length === 0) {
        return (
            <div className="flex flex-col items-center gap-3 rounded-lg border px-6 py-16 text-center">
                <span className="flex size-10 items-center justify-center rounded-full bg-muted">
                    <Inbox className="size-5 text-muted-foreground" />
                </span>
                <div className="space-y-1">
                    <p className="font-medium">{t('issues:empty')}</p>
                    <p className="max-w-sm text-sm text-muted-foreground">{t('issues:empty_hint')}</p>
                </div>
                {emptyAction}
            </div>
        );
    }

    return (
        <div className="space-y-3">
            <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div role="tablist" aria-label={t('issues:views')} className="flex flex-wrap gap-1">
                    {views.map((v) => {
                        const count = issues.filter(v.match).length;
                        const selected = v.key === view;
                        return (
                            <button
                                key={v.key}
                                type="button"
                                role="tab"
                                aria-selected={selected}
                                onClick={() => setView(v.key)}
                                className={cn(
                                    'flex h-8 shrink-0 items-center gap-1.5 rounded-md px-3 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                    selected ? 'bg-accent text-foreground' : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                )}
                            >
                                {v.label}
                                <span className="text-xs text-muted-foreground tabular-nums">{count}</span>
                            </button>
                        );
                    })}
                </div>
                <SearchInput value={query} onChange={setQuery} placeholder={t('issues:search')} className="sm:w-64" />
            </div>

            {visible.length === 0 ? (
                <p className="rounded-lg border px-6 py-10 text-center text-sm text-muted-foreground">{t('issues:no_matches')}</p>
            ) : (
                <>
                    {/* desktop table */}
                    <div className="hidden overflow-hidden rounded-lg border md:block">
                        <table className="w-full text-sm">
                            <thead className="bg-muted text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">
                                <tr className="h-9 text-left">
                                    <th className="w-24 px-3 font-semibold">{t('issues:key')}</th>
                                    <th className="px-3 font-semibold">{t('issues:summary')}</th>
                                    {showProject && <th className="px-3 font-semibold">{t('issues:project')}</th>}
                                    <th className="w-36 px-3 font-semibold">{t('common:status')}</th>
                                    <th className="w-28 px-3 font-semibold">{t('issues:priority')}</th>
                                    <th className="w-44 px-3 font-semibold">{t('issues:assignee')}</th>
                                    <th className="w-32 px-3 font-semibold">{t('dashboard:created')}</th>
                                    <th className="w-14 px-3 text-right font-semibold">
                                        <MessageSquare className="ml-auto size-3.5" aria-label={t('issues:comments')} />
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {visible.map((issue) => (
                                    <tr
                                        key={issue.uuid}
                                        tabIndex={0}
                                        onClick={() => onOpen(issue)}
                                        onKeyDown={(e) => e.key === 'Enter' && onOpen(issue)}
                                        className="h-11 cursor-pointer transition-colors hover:bg-accent focus-visible:bg-accent focus-visible:outline-none"
                                    >
                                        <td className="px-3 text-xs font-semibold text-muted-foreground tabular-nums">#{issue.ref}</td>
                                        <td className="max-w-0 px-3">
                                            <div className="flex items-center gap-2">
                                                <span className="truncate font-medium">{issue.title}</span>
                                                {issue.tags.map((tag) => (
                                                    <TagBadge key={tag.id} tag={tag} />
                                                ))}
                                            </div>
                                        </td>
                                        {showProject && (
                                            <td className="px-3">
                                                {issue.project && (
                                                    <span className="flex items-center gap-2 text-muted-foreground">
                                                        <span className="size-2.5 shrink-0 rounded-[3px]" style={{ backgroundColor: issue.project.color }} />
                                                        <span className="truncate">{issue.project.name}</span>
                                                    </span>
                                                )}
                                            </td>
                                        )}
                                        <td className="px-3">
                                            <IssueStatusLozenge status={issue.status} />
                                        </td>
                                        <td className="px-3">
                                            <IssuePriority priority={issue.priority} />
                                        </td>
                                        <td className="px-3">
                                            <Person user={issue.assignee} />
                                        </td>
                                        <td className="px-3 text-xs whitespace-nowrap text-muted-foreground">{ago(issue.created_at)}</td>
                                        <td className="px-3 text-right text-xs text-muted-foreground tabular-nums">{issue.comments_count}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    {/* mobile rows */}
                    <ul className="divide-y rounded-lg border md:hidden">
                        {visible.map((issue) => (
                            <li key={issue.uuid}>
                                <button type="button" onClick={() => onOpen(issue)} className="flex w-full flex-col gap-2 p-3 text-left hover:bg-accent">
                                    <span className="flex items-center gap-2">
                                        <span className="text-xs font-semibold text-muted-foreground tabular-nums">#{issue.ref}</span>
                                        <IssueStatusLozenge status={issue.status} />
                                        <IssuePriority priority={issue.priority} iconOnly className="ml-auto" />
                                    </span>
                                    <span className="font-medium">{issue.title}</span>
                                    <span className="flex items-center justify-between gap-2 text-xs text-muted-foreground">
                                        <span className="truncate">{showProject && issue.project ? issue.project.name : ago(issue.created_at)}</span>
                                        <Person user={issue.assignee} compact />
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </div>
    );
}

function Person({ user, compact = false }: { user: IssueUser | null; compact?: boolean }) {
    if (!user) {
        return <span className="text-muted-foreground">{t('issues:unassigned')}</span>;
    }

    return (
        <span className="flex min-w-0 items-center gap-2">
            <UserAvatar user={{ name: user.name, avatar: user.avatar ?? undefined }} className="size-6 text-[10px]" />
            {!compact && <span className="truncate">{user.name}</span>}
        </span>
    );
}
