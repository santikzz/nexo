<?php

namespace Database\Factories;

use App\Models\Folder;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class FolderFactory extends Factory
{
    protected $model = Folder::class;

    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'parent_id' => null,
            'project_id' => Project::factory(),
            'created_by' => User::factory(),
        ];
    }

    // a personal folder with no project: visible to its creator only.
    public function personal(): static
    {
        return $this->state(fn (array $attributes) => [
            'project_id' => null,
        ]);
    }
}
