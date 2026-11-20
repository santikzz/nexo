<?php

namespace Database\Seeders;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Project;
use Illuminate\Database\Seeder;

class InvoiceSeeder extends Seeder
{
    public function run(): void
    {
        Project::all()->each(function (Project $project) {
            $taskRefs = $project->tasks()->pluck('ref')->all();

            foreach (range(1, fake()->numberBetween(2, 4)) as $i) {
                $amount = fake()->randomFloat(2, 500, 8000);
                $scenario = fake()->randomElement(['pending', 'partial', 'paid', 'paid', 'cancelled']);

                $invoice = Invoice::factory()->create([
                    'project_id' => $project->id,
                    'amount' => $amount,
                    'status' => InvoiceStatus::Pending->value,
                    'issued_at' => fake()->dateTimeBetween('-4 months', 'now')->format('Y-m-d'),
                    'task_refs' => $taskRefs
                        ? fake()->randomElements($taskRefs, min(count($taskRefs), fake()->numberBetween(1, 3)))
                        : [],
                ]);

                // payments fire InvoicePayment::saved, which recalcs paid_amount and status.
                if ($scenario === 'partial') {
                    $invoice->payments()->create([
                        'amount' => round($amount * 0.4, 2),
                        'paid_at' => fake()->dateTimeBetween('-3 months', 'now')->format('Y-m-d'),
                    ]);
                } elseif ($scenario === 'paid') {
                    $first = round($amount * 0.6, 2);
                    $invoice->payments()->createMany([
                        ['amount' => $first, 'paid_at' => fake()->dateTimeBetween('-3 months', '-1 month')->format('Y-m-d')],
                        ['amount' => round($amount - $first, 2), 'paid_at' => fake()->dateTimeBetween('-1 month', 'now')->format('Y-m-d')],
                    ]);
                } elseif ($scenario === 'cancelled') {
                    // no payments; recalc keeps a manually cancelled status
                    $invoice->update(['status' => InvoiceStatus::Cancelled->value]);
                }
            }
        });
    }
}
