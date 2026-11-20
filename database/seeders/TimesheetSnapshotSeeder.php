<?php

namespace Database\Seeders;

use App\Jobs\GenerateMonthlySnapshots;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Backfills worked time for the last few closed months and freezes each into a
 * timesheet_snapshot, so the history view has demo data on a fresh install.
 */
class TimesheetSnapshotSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::role(['admin', 'member'])->get();

        foreach (range(1, 3) as $monthsAgo) {
            $month = now()->subMonthsNoOverflow($monthsAgo)->startOfMonth();

            $users->each(function (User $user) use ($month) {
                $tasks = Task::whereHas('project.users', fn ($q) => $q->whereKey($user->id))
                    ->inRandomOrder()
                    ->take(fake()->numberBetween(2, 5))
                    ->get();

                foreach ($tasks as $task) {
                    TimeEntry::factory()
                        ->count(fake()->numberBetween(1, 4))
                        ->create([
                            'task_id' => $task->id,
                            'user_id' => $user->id,
                            'spent_on' => fake()->dateTimeBetween($month->copy()->startOfMonth(), $month->copy()->endOfMonth())->format('Y-m-d'),
                        ]);
                }
            });

            GenerateMonthlySnapshots::dispatchSync($month);
        }
    }
}
