<?php

namespace App\Models;

use App\Enums\GoalStatus;
use App\Enums\TaskStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Goal extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'project_id',
        'name',
        'description',
        'platform',
        'metric',
        'custom_metric',
        'unit',
        'initial_value',
        'target_value',
        'current_value',
        'starts_at',
        'due_at',
        'status',
        'assigned_to',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => GoalStatus::class,
            'initial_value' => 'decimal:2',
            'target_value' => 'decimal:2',
            'current_value' => 'decimal:2',
            'starts_at' => 'date',
            'due_at' => 'date',
        ];
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Goal $goal) {
            $goal->uuid ??= (string) Str::uuid();
            $goal->current_value ??= $goal->initial_value;
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function tasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class)->withTimestamps();
    }

    public function measurements(): HasMany
    {
        return $this->hasMany(GoalMeasurement::class);
    }

    public function resultProgress(): float
    {
        $range = (float) $this->target_value - (float) $this->initial_value;

        if ($range <= 0) {
            return 0;
        }

        $progress = (((float) $this->current_value - (float) $this->initial_value) / $range) * 100;

        return round(min(100, max(0, $progress)), 1);
    }

    public function executionProgress(): ?float
    {
        $tasks = $this->relationLoaded('tasks') ? $this->tasks : $this->tasks()->get();

        if ($tasks->isEmpty()) {
            return null;
        }

        return round(($tasks->where('status', TaskStatus::Done)->count() / $tasks->count()) * 100, 1);
    }

    public function isOverdue(): bool
    {
        return $this->status === GoalStatus::Active && $this->due_at->endOfDay()->isPast();
    }

    public function isAtRisk(): bool
    {
        if ($this->status !== GoalStatus::Active || now()->lt($this->starts_at) || $this->isOverdue()) {
            return false;
        }

        $duration = max(1, $this->starts_at->diffInDays($this->due_at));
        $elapsed = min($duration, $this->starts_at->diffInDays(now()));
        $timeProgress = ($elapsed / $duration) * 100;

        return $timeProgress >= 50 && $this->resultProgress() < $timeProgress;
    }
}
