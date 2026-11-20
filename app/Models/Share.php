<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\MorphPivot;

/**
 * One person's access to one shared item (document, folder or prompt), with a
 * level: read, write, or none (a project-document exception that hides it).
 * Relations attach through this class, so every change fires model events and
 * resets the memoized folder access (Folder::personalAccess).
 */
class Share extends MorphPivot
{
    protected $table = 'shares';

    public $incrementing = true;

    protected static function booted(): void
    {
        static::saved(fn () => Folder::$accessVersion++);
        static::deleted(fn () => Folder::$accessVersion++);
    }
}
