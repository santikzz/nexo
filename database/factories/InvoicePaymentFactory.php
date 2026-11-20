<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use Illuminate\Database\Eloquent\Factories\Factory;

class InvoicePaymentFactory extends Factory
{
    protected $model = InvoicePayment::class;

    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory(),
            'amount' => fake()->randomFloat(2, 50, 1000),
            'paid_at' => fake()->dateTimeBetween('-2 months', 'now')->format('Y-m-d'),
            'note' => fake()->optional()->sentence(3),
        ];
    }
}
