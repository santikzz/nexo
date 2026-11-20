<?php

namespace App\Jobs;

use App\Enums\TaskStatus;
use App\Models\Task;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Archives Done tasks that have been completed for longer than the
 * auto_archive_tasks_after setting (in days). A value of 0 or less disables
 * auto-archiving. Already-archived tasks are skipped.
 */
class ArchiveCompletedTasks implements ShouldQueue
{
    use InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;

    public $timeout = 120;

    public function handle(): void
    {
        $days = (int) setting('auto_archive_tasks_after', 30); // days

        if ($days <= 0) {
            return;
        }

        Task::query()
            ->where('status', TaskStatus::Done)
            ->where('is_archived', false)
            ->whereNotNull('completed_at')
            ->where('completed_at', '<=', now()->subDays($days))
            ->update(['is_archived' => true]);
    }
}
