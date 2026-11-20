<?php

namespace Database\Factories;

use App\Models\Prompt;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Prompt>
 */
class PromptFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => fake()->sentence(3),
            'content' => 'Hello {{name}}, in the tone of {{brand_voice}}.',
            'tags' => fake()->randomElements(['marketing', 'email', 'draft', 'system'], 2),
            'is_context' => false,
        ];
    }

    public function context(): static
    {
        return $this->state(['is_context' => true]);
    }
}
