<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only record of an access change: who did what to whom, when, from where.
 * Call AuditLog::record() right after the change is saved. Labels are copied at
 * the time of the change, so the log stays readable after renames and deletes.
 * Private content (personal documents, folders, prompts, vaults) is recorded
 * without its title.
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public static function record(string $action, ?Model $subject = null, ?string $label = null, array $changes = [], ?User $actor = null): self
    {
        $actor ??= auth()->user();

        return self::create([
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'subject_label' => $label,
            'changes' => $changes ?: null,
            'ip' => request()->ip(),
        ]);
    }
}
