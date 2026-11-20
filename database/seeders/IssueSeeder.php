<?php

namespace Database\Seeders;

use App\Enums\IssueStatus;
use App\Enums\TaskPriority;
use App\Models\Issue;
use App\Models\IssueComment;
use App\Models\Project;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Seeder;

class IssueSeeder extends Seeder
{
    public function run(): void
    {
        $tags = Tag::all();

        Project::with('users.roles')->get()->each(function (Project $project) use ($tags) {
            $everyone = $project->users;
            if ($everyone->isEmpty()) {
                return;
            }

            // guests are the typical reporters; staff handle triage and replies.
            $reporters = $everyone->filter(fn (User $u) => $u->hasRole('guest'))->values();
            $reporters = $reporters->isNotEmpty() ? $reporters : $everyone;
            $staff = $everyone->filter(fn (User $u) => $u->hasAnyRole(['admin', 'member']))->values();

            foreach (range(1, fake()->numberBetween(5, 10)) as $i) {
                $status = fake()->randomElement(IssueStatus::cases());
                $assignee = ($staff->isNotEmpty() && fake()->boolean(60)) ? $staff->random() : null;

                $issue = Issue::factory()->create([
                    'project_id' => $project->id,
                    'status' => $status->value,
                    'priority' => fake()->randomElement(TaskPriority::cases())->value,
                    'assigned_to' => $assignee?->id,
                    'created_by' => $reporters->random()->id,
                ]);

                if ($tags->isNotEmpty()) {
                    $issue->tags()->sync($tags->random(fake()->numberBetween(0, 2))->pluck('id'));
                }

                foreach (range(0, fake()->numberBetween(0, 4)) as $c) {
                    IssueComment::factory()->create([
                        'issue_id' => $issue->id,
                        'user_id' => $everyone->random()->id,
                    ]);
                }
            }
        });
    }
}
