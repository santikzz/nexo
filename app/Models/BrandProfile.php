<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BrandProfile extends Model
{
    public const FIELDS = [
        'industry',
        'location',
        'objective',
        'audience',
        'tone',
        'differentiator',
        'primary_conversion',
        'competitors',
        'posting_frequency',
        'notes',
    ];

    protected $fillable = [
        'project_id',
        ...self::FIELDS,
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
