<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // the bundle each role grants. null = the built-in defaults of the role name
        // (App\Enums\Permission::defaultsFor / ProjectPermission::defaultsFor, and
        // the guest role for is_client).
        Schema::table('roles', function (Blueprint $table) {
            $table->json('feature_permissions')->nullable()->after('guard_name');
            $table->json('project_permissions')->nullable()->after('feature_permissions');
            $table->boolean('is_client')->nullable()->after('project_permissions');
            $table->string('color', 7)->nullable()->after('is_client');
        });
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn(['feature_permissions', 'project_permissions', 'is_client', 'color']);
        });
    }
};
