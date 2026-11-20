<?php

namespace App\Enums;

enum VaultItemType: string
{
    case Password = 'password';
    case ApiKey = 'api_key';
    case Env = 'env';
    case Note = 'note';

    public static function values(): array
    {
        return array_map(fn (self $type) => $type->value, self::cases());
    }
}
