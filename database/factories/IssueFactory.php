<?php

namespace Database\Factories;

use App\Enums\IssueStatus;
use App\Enums\TaskPriority;
use App\Models\Issue;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

class IssueFactory extends Factory
{
    protected $model = Issue::class;

    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'status' => IssueStatus::Open->value,
            'priority' => TaskPriority::Medium->value,
            'assigned_to' => null,
            'created_by' => null,
        ];
    }
}
