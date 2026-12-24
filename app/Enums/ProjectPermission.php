<?php

namespace App\Enums;

/**
 * Per-project permissions. A member's effective set is the override stored on
 * project_user.permissions or, when null, the defaults of their global role.
 * Admins hold every permission in every project. Code checks these through
 * User::canInProject().
 */
enum ProjectPermission: string
{
    case TasksView = 'tasks.view';
    case TasksManage = 'tasks.manage';
    case GoalsView = 'goals.view';
    case GoalsManage = 'goals.manage';
    case IssuesView = 'issues.view';
    case IssuesCreate = 'issues.create';
    case IssuesTriage = 'issues.triage';
    case IssuesInternal = 'issues.internal';
    case DocumentsView = 'documents.view';
    case DocumentsCreate = 'documents.create';
    case MarketingView = 'marketing.view';
    case MarketingManage = 'marketing.manage';
    case MarketingApprove = 'marketing.approve';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** @return list<string> */
    public static function defaultsFor(?string $role): array
    {
        return match ($role) {
            'admin', 'member' => self::values(),
            'guest' => [
                self::IssuesView->value,
                self::IssuesCreate->value,
                self::DocumentsView->value,
                self::DocumentsCreate->value,
                // clients approve the posts of their project before they go out
                self::MarketingApprove->value,
            ],
            default => [],
        };
    }
}
