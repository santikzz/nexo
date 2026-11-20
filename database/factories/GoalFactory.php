<?php

namespace Database\Factories;

use App\Enums\GoalStatus;
use App\Models\Goal;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

class GoalFactory extends Factory
{
    protected $model = Goal::class;

    public function definition(): array
    {
        $initial = fake()->numberBetween(0, 1000);

        return [
            'project_id' => Project::factory(),
            'name' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'platform' => 'instagram',
            'metric' => 'reach',
            'unit' => 'number',
            'initial_value' => $initial,
            'target_value' => $initial + fake()->numberBetween(100, 1000),
            'current_value' => $initial,
            'starts_at' => now()->startOfMonth(),
            'due_at' => now()->endOfMonth(),
            'status' => GoalStatus::Active->value,
            'assigned_to' => null,
            'created_by' => null,
        ];
    }
}
