<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialAccountSnapshot extends Model
{
    protected $fillable = ['social_account_id', 'date', 'metrics'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'metrics' => 'array',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class, 'social_account_id');
    }
}
