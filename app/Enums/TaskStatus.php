<?php

namespace App\Enums;

enum TaskStatus: string
{
    case Backlog = 'backlog';
    case Todo = 'todo';
    case InProgress = 'in_progress';
    case Testing = 'testing';
    case Done = 'done';

    public static function values(): array
    {
        return array_map(fn (self $status) => $status->value, self::cases());
    }
}
