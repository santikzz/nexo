<?php

namespace App\Models;

use App\Enums\TaskStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A board column of one project. Its status is the kind of column: a task takes
 * the status of the column it sits in, so pending counts, goal progress and
 * completion keep working whatever the column is called. A null name shows the
 * translated status label.
 */
class TaskColumn extends Model
{
    protected $fillable = [
        'project_id',
        'name',
        'status',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'position' => 'integer',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'column_id');
    }

    // the column a task with this status lands in: the first one of that kind,
    // else the first column of the board
    public static function firstFor(int $projectId, TaskStatus $status): ?self
    {
        return static::query()
            ->where('project_id', $projectId)
            ->orderByRaw('status = ? desc', [$status->value])
            ->orderBy('position')
            ->first();
    }

    public function present(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'status' => $this->status->value,
        ];
    }
}
