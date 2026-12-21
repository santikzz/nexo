export interface TaskTag {
    id: number;
    name: string;
    color: string;
}

export interface TaskAssignee {
    id: number;
    name: string;
    avatar?: string | null;
}

export interface TimeEntry {
    uuid: string;
    minutes: number;
    spent_on: string;
    note: string | null;
    user: { id: number; name: string; avatar?: string | null } | null;
}

export interface Task {
    id: number;
    uuid: string;
    ref: string;
    title: string;
    description: string | null;
    status: string;
    column_id: number | null;
    // null shows the translated status label
    column_name: string | null;
    priority: string;
    position: number;
    estimated_hours: string | number | null;
    planned_starts_at: string | null;
    planned_ends_at: string | null;
    is_all_day: boolean;
    is_archived: boolean;
    is_recurring: boolean;
    recurrence_mode: 'interval' | 'monthly_day' | null;
    recurrence_interval: number | null;
    recurrence_unit: 'days' | 'weeks' | 'months' | null;
    recurrence_day_of_month: number | null;
    recurrence_limit: number | null;
    recurrence_count: number;
    recurrence_next_at: string | null;
    completed_at: string | null;
    updated_at?: string | null;
    actual_minutes: number;
    assignee: TaskAssignee | null;
    creator: TaskAssignee | null;
    tags: TaskTag[];
    time_entries: TimeEntry[];
    created_at: string;
    recurring_children_count?: number;
}

export interface AssignableUser {
    id: number;
    name: string;
    avatar?: string | null;
    role?: string | null;
}

export interface TaskProject {
    uuid: string;
    name: string;
}

// a board column of one project; its status is the kind of column
export interface TaskColumn {
    id: number;
    name: string | null;
    status: string;
}
