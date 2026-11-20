<?php

namespace App\Enums;

enum DocumentType: string
{
    case Rich = 'rich';
    case File = 'file';

    public static function values(): array
    {
        return array_map(fn (self $type) => $type->value, self::cases());
    }
}
