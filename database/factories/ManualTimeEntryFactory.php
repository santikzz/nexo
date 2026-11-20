<?php

namespace Database\Factories;

use App\Models\ManualTimeEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class ManualTimeEntryFactory extends Factory
{
    protected $model = ManualTimeEntry::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'minutes' => fake()->numberBetween(15, 480),
            'spent_on' => now()->toDateString(),
            'description' => fake()->sentence(),
        ];
    }
}
