<?php

namespace Database\Factories;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

class InvoiceFactory extends Factory
{
    protected $model = Invoice::class;

    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'title' => fake()->sentence(3),
            'amount' => fake()->randomFloat(2, 100, 5000),
            'paid_amount' => 0,
            'status' => InvoiceStatus::Pending->value,
            'issued_at' => fake()->dateTimeBetween('-3 months', 'now')->format('Y-m-d'),
            'description' => fake()->optional()->paragraph(),
            'notes' => fake()->optional()->sentence(),
            'task_refs' => [],
        ];
    }
}
