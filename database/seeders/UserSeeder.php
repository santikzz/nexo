<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {

        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@admin.com',
            'password' => Hash::make('123123'),
            'price_per_hour' => 60,
            'currency' => 'USD',
            'accepted_at' => now(),
        ]);
        $admin->assignRole('admin');

        $member = User::create([
            'name' => 'Member One',
            'email' => 'member@member.com',
            'password' => Hash::make('123123'),
            'price_per_hour' => 45,
            'currency' => 'USD',
            'accepted_at' => now(),
        ]);
        $member->assignRole('member');

        $guest = User::create([
            'name' => 'Client One',
            'email' => 'guest@guest.com',
            'password' => Hash::make('123123'),
            'accepted_at' => now(),
        ]);
        $guest->assignRole('guest');

        // extra members and clients so the demo data has varied assignees and audiences
        User::factory()->count(4)
            ->create(['currency' => 'USD', 'price_per_hour' => fn () => fake()->numberBetween(30, 70)])
            ->each(fn (User $user) => $user->assignRole('member'));
        User::factory()->count(2)->create()->each(fn (User $user) => $user->assignRole('guest'));
    }
}
