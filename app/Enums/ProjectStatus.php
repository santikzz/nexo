<?php

namespace App\Enums;

enum ProjectStatus: string
{
    case Active = 'active';
    case OnHold = 'on_hold';
    case Completed = 'completed';
    case Archived = 'archived';

    public static function values(): array
    {
        return array_map(fn (self $status) => $status->value, self::cases());
    }
}
