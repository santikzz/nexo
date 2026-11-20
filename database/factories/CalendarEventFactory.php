<?php

namespace Database\Factories;

use App\Models\CalendarEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

class CalendarEventFactory extends Factory
{
    protected $model = CalendarEvent::class;

    public function definition(): array
    {
        $start = fake()->dateTimeBetween('now', '+1 month');

        return [
            'user_id' => User::factory(),
            'title' => fake()->sentence(3),
            'description' => fake()->paragraph(),
            'starts_at' => $start,
            'ends_at' => (clone $start)->modify('+1 hour'),
            'is_all_day' => false,
            'timezone' => 'UTC',
        ];
    }

    public function allDay(): static
    {
        return $this->state(function (array $attributes) {
            $day = Carbon::parse($attributes['starts_at'])->startOfDay();

            return [
                'is_all_day' => true,
                'starts_at' => $day,
                'ends_at' => $day->copy()->endOfDay(),
            ];
        });
    }

    public function weekly(): static
    {
        return $this->state(['rrule' => 'FREQ=WEEKLY;INTERVAL=1']);
    }
}
