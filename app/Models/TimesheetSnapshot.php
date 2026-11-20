<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class TimesheetSnapshot extends Model
{
    protected $fillable = [
        'uuid',
        'user_id',
        'user_name',
        'user_avatar',
        'period',
        'estimated_hours',
        'actual_minutes',
        'price_per_hour',
        'currency',
        'total_cost',
        'details',
    ];

    protected function casts(): array
    {
        return [
            // period is a plain 'Y-m-d' string (first of the month); no date cast so
            // stored and queried values stay byte-identical for updateOrCreate/where.
            'estimated_hours' => 'decimal:2',
            'actual_minutes' => 'integer',
            'price_per_hour' => 'decimal:2',
            'total_cost' => 'decimal:2',
            'details' => 'array',
        ];
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function (TimesheetSnapshot $snapshot) {
            $snapshot->uuid ??= (string) Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    // ------------------------------------------------------------------------------
    // RELATIONS
    // ------------------------------------------------------------------------------

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
