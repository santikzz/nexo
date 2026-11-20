<?php

namespace Database\Factories;

use App\Models\GoogleCalendarConnection;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class GoogleCalendarConnectionFactory extends Factory
{
    protected $model = GoogleCalendarConnection::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'google_account_id' => fake()->numerify('####################'),
            'google_email' => fake()->safeEmail(),
            'access_token' => 'fake-access-token',
            'refresh_token' => 'fake-refresh-token',
            'token_expires_at' => now()->addHour(),
            'calendar_id' => 'primary',
            'connected_at' => now(),
            'status' => GoogleCalendarConnection::STATUS_ACTIVE,
        ];
    }

    public function revoked(): static
    {
        return $this->state(['status' => GoogleCalendarConnection::STATUS_REVOKED]);
    }
}
