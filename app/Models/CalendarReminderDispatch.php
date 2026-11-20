<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CalendarReminderDispatch extends Model
{
    protected $fillable = [
        'calendar_event_id',
        'occurrence_starts_at',
        'minutes_before',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'occurrence_starts_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(CalendarEvent::class, 'calendar_event_id');
    }
}
