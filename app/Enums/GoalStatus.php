<?php

namespace App\Enums;

enum GoalStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Paused = 'paused';
    case Achieved = 'achieved';
    case NotAchieved = 'not_achieved';

    public static function values(): array
    {
        return array_map(fn (self $status) => $status->value, self::cases());
    }
}
