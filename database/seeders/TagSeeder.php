<?php

namespace Database\Seeders;

use App\Models\Tag;
use Illuminate\Database\Seeder;

class TagSeeder extends Seeder
{
    public function run(): void
    {
        $tags = [
            ['name' => 'Frontend', 'color' => '#3b82f6'],
            ['name' => 'Backend', 'color' => '#22c55e'],
            ['name' => 'Devops', 'color' => '#a855f7'],
            ['name' => 'Bug', 'color' => '#ef4444'],
        ];

        foreach ($tags as $tag) {
            Tag::firstOrCreate(['name' => $tag['name']], $tag);
        }
    }
}
