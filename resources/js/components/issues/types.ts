export interface IssueTag {
    id: number;
    name: string;
    color: string;
}

export interface IssueUser {
    id: number;
    name: string;
    avatar?: string | null;
}

export type IssueCommentType = 'message' | 'note' | 'status_changed' | 'priority_changed' | 'assigned';

// one timeline row: a post (message / internal note) or a system event
export interface IssueComment {
    uuid: string;
    type: IssueCommentType;
    is_internal: boolean;
    body: string | null;
    meta: Record<string, string | null> | null;
    created_at: string;
    user: IssueUser | null;
}

export interface Issue {
    id: number;
    uuid: string;
    ref: string;
    title: string;
    description: string | null;
    status: string;
    priority: string;
    resolved_at: string | null;
    comments_count: number;
    assignee: IssueUser | null;
    reporter: IssueUser | null;
    tags: IssueTag[];
    comments: IssueComment[];
    can: { review: boolean; modify: boolean; comment: boolean };
    created_at: string;
}

// what the viewer may do on the project's issues page
export interface IssueAbilities {
    create: boolean;
    triage: boolean;
    internal: boolean;
}

export interface AssignableUser {
    id: number;
    name: string;
    avatar?: string | null;
    role?: string | null;
}

export interface IssueProject {
    uuid: string;
    name: string;
}

// row shape for the cross-project overview page
export interface GlobalIssue {
    uuid: string;
    ref: string;
    title: string;
    status: string;
    priority: string;
    comments_count: number;
    assignee: IssueUser | null;
    reporter: IssueUser | null;
    tags: IssueTag[];
    project: { uuid: string; name: string; color: string };
    created_at: string;
}
