<?php

namespace App\Enums;

/**
 * Rows on an issue's timeline. Messages and notes are posts written by a
 * person; the rest are system events recorded when the issue changes.
 */
enum IssueCommentType: string
{
    case Message = 'message';
    case Note = 'note';
    case StatusChanged = 'status_changed';
    case PriorityChanged = 'priority_changed';
    case Assigned = 'assigned';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    // posts a person writes, as opposed to automatic history rows
    public function isPost(): bool
    {
        return in_array($this, [self::Message, self::Note], true);
    }
}
