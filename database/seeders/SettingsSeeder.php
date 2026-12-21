<?php

namespace Database\Seeders;

use App\Models\Settings;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {

        $defaultSettings = [
            [
                'key' => 'auto_archive_tasks_after',
                'value' => 30,
                'type' => 'integer',
            ],
        ];

        foreach ($defaultSettings as $setting) {
            // an existing setting keeps the value the admin saved
            Settings::firstOrCreate(['key' => $setting['key']], [
                'value' => $setting['value'],
                'type' => $setting['type'],
            ]);
        }

    }
}
