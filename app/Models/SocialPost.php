<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A published instagram post (feed, carousel, reel). metrics holds the latest
 * insights Meta returned; posts older than the refresh window keep their last values.
 */
class SocialPost extends Model
{
    protected $fillable = [
        'social_account_id',
        'external_id',
        'type',
        'caption',
        'permalink',
        'published_at',
        'metrics',
        'metrics_updated_at',
    ];

    protected function casts(): array
    {
        return [
            'metrics' => 'array',
            'published_at' => 'datetime',
            'metrics_updated_at' => 'datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class, 'social_account_id');
    }

    public function present(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'caption' => $this->caption ? Str::limit($this->caption, 140) : null,
            'permalink' => $this->permalink,
            'published_at' => $this->published_at?->toIso8601String(),
            'account' => $this->account?->username ?? $this->account?->name,
            'metrics' => $this->metrics ?? [],
        ];
    }
}
