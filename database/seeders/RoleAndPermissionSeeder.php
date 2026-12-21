<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleAndPermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // findOrCreate keeps the seeder safe to run again on a seeded database
        foreach (['admin', 'member', 'guest'] as $name) {
            Role::findOrCreate($name, 'web');
        }

    }
}
