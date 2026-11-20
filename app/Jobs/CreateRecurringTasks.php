<?php

namespace App\Jobs;

use App\Models\Task;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Spawns the next occurrence of every recurring task whose schedule is due.
 * Each due task creates a fresh todo copy (tags included) and advances its
 * recurrence_next_at; tasks that reach their occurrence limit stop recurring.
 */
class CreateRecurringTasks implements ShouldQueue
{
    use InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;

    public $timeout = 120;

    public function handle(): void
    {
        Task::query()
            ->where('is_recurring', true)
            ->whereNotNull('recurrence_next_at')
            ->where('recurrence_next_at', '<=', now())
            ->each(fn (Task $task) => $task->spawnNextOccurrence());
    }
}
