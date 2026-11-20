<?php

namespace App\Http\Controllers\Api;

use App\Enums\Permission;
use App\Models\ManualTimeEntry;
use App\Models\TimeEntry;
use Carbon\Carbon;
use Illuminate\Http\Request;

class TimeController extends ApiController
{
    /**
     * My time.
     *
     * The time the token's owner logged between `from` and `to` (default: this
     * month up to today), on tasks and without a task. Needs timesheet.view.
     */
    public function index(Request $request): array
    {
        $user = $request->user();
        abort_unless($user->allows(Permission::TimesheetView), 403, 'You cannot see a timesheet.');

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $today = now($user->timezone ?: config('app.timezone'));
        $range = [
            Carbon::parse($validated['from'] ?? $today->copy()->startOfMonth())->toDateString(),
            Carbon::parse($validated['to'] ?? $today)->toDateString(),
        ];

        $onTasks = $user->timeEntries()
            ->whereDate('spent_on', '>=', $range[0])
            ->whereDate('spent_on', '<=', $range[1])
            ->with('task:id,ref,title,project_id', 'task.project:id,uuid,name')
            ->get()
            ->map(fn (TimeEntry $entry) => [
                'minutes' => $entry->minutes,
                'spent_on' => $entry->spent_on->toDateString(),
                'note' => $entry->note,
                'task' => $entry->task ? ['ref' => $entry->task->ref, 'title' => $entry->task->title] : null,
                'project' => $entry->task?->project ? ['uuid' => $entry->task->project->uuid, 'name' => $entry->task->project->name] : null,
            ]);

        $withoutTask = $user->manualTimeEntries()
            ->whereDate('spent_on', '>=', $range[0])
            ->whereDate('spent_on', '<=', $range[1])
            ->get()
            ->map(fn (ManualTimeEntry $entry) => [
                'minutes' => $entry->minutes,
                'spent_on' => $entry->spent_on->toDateString(),
                'note' => $entry->description,
                'task' => null,
                'project' => null,
            ]);

        $entries = $onTasks->concat($withoutTask)->sortByDesc('spent_on')->values();

        return [
            'from' => $range[0],
            'to' => $range[1],
            'total_minutes' => $entries->sum('minutes'),
            'entries' => $entries->all(),
        ];
    }
}
