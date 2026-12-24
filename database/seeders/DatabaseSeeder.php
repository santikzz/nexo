<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleAndPermissionSeeder::class,
            // UserSeeder::class,
            // ProjectSeeder::class,
            TagSeeder::class,
            // TaskSeeder::class,
            // IssueSeeder::class,
            // TimesheetSnapshotSeeder::class,
            // InvoiceSeeder::class,
            SettingsSeeder::class,
            FormTemplateSeeder::class,
        ]);

    }
}
