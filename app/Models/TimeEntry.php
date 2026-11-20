<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class TimeEntry extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'task_id',
        'user_id',
        'minutes',
        'spent_on',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'minutes' => 'integer',
            'spent_on' => 'date',
        ];
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function (TimeEntry $entry) {
            $entry->uuid ??= (string) Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    // ------------------------------------------------------------------------------
    // RELATIONS
    // ------------------------------------------------------------------------------

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
