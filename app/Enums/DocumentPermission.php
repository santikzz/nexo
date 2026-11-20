<?php

namespace App\Enums;

enum DocumentPermission: string
{
    case Read = 'read';
    case Write = 'write';

    // per-user override that hides a project document from a member the
    // tier matrix would otherwise allow. never used on personal documents.
    case None = 'none';

    public static function values(): array
    {
        return array_map(fn (self $permission) => $permission->value, self::cases());
    }

    // the higher of two grants (write beats read); null when neither grants access
    public static function strongest(?self $a, ?self $b): ?self
    {
        if ($a === self::Write || $b === self::Write) {
            return self::Write;
        }

        return $a === self::Read || $b === self::Read ? self::Read : null;
    }
}
