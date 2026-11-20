<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A worked-time entry not tied to any task. Personal to a user; logged straight
 * from the timesheet with just a duration and a description.
 */
class ManualTimeEntry extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'user_id',
        'minutes',
        'spent_on',
        'description',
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

        static::creating(function (ManualTimeEntry $entry) {
            $entry->uuid ??= (string) Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
