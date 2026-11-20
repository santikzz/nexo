<?php

namespace Database\Seeders;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Tag;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Database\Seeder;

class TaskSeeder extends Seeder
{
    public function run(): void
    {
        $tags = Tag::all();
        $admin = User::where('email', 'admin@admin.com')->first();
        $worked = [TaskStatus::InProgress, TaskStatus::Testing, TaskStatus::Done];

        Project::with('users.roles')->get()->each(function (Project $project) use ($tags, $admin, $worked) {
            // only admins and members can own tasks; guests are excluded.
            $members = $project->users->filter(fn (User $u) => $u->hasAnyRole(['admin', 'member']))->values();
            if ($members->isEmpty()) {
                return;
            }

            foreach (range(1, fake()->numberBetween(8, 14)) as $i) {
                $status = fake()->randomElement(TaskStatus::cases());
                $assignee = fake()->boolean(80) ? $members->random() : null;

                $task = Task::factory()->create([
                    'project_id' => $project->id,
                    'status' => $status->value,
                    'priority' => fake()->randomElement(TaskPriority::cases())->value,
                    'estimated_hours' => fake()->boolean(70) ? fake()->randomElement([1, 2, 3, 4, 6, 8, 12, 16, 24, 40]) : null,
                    'assigned_to' => $assignee?->id,
                    'created_by' => $admin?->id ?? $members->random()->id,
                ]);

                if ($tags->isNotEmpty()) {
                    $task->tags()->sync($tags->random(fake()->numberBetween(0, 2))->pluck('id'));
                }

                // log worked time on progressed tasks, attributed to the assignee
                if ($assignee && in_array($status, $worked, true)) {
                    TimeEntry::factory()
                        ->count(fake()->numberBetween(1, 4))
                        ->create([
                            'task_id' => $task->id,
                            'user_id' => $assignee->id,
                            'spent_on' => fn () => fake()->dateTimeBetween('-30 days', 'now')->format('Y-m-d'),
                        ]);
                }
            }
        });
    }
}
