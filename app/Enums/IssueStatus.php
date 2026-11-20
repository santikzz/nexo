<?php

namespace App\Enums;

enum IssueStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case PendingReview = 'pending_review';
    case Resolved = 'resolved';
    case Closed = 'closed';

    public static function values(): array
    {
        return array_map(fn (self $status) => $status->value, self::cases());
    }
}
