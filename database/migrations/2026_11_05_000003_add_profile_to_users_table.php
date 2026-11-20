<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // public profile shown on /dashboard/people/{user}
        Schema::table('users', function (Blueprint $table) {
            $table->string('title', 80)->nullable()->after('avatar');
            $table->string('pronouns', 40)->nullable()->after('title');
            $table->text('bio')->nullable()->after('pronouns');
            $table->string('timezone', 64)->nullable()->after('bio');
            $table->json('links')->nullable()->after('timezone');
            $table->string('banner_color', 7)->nullable()->after('links');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['title', 'pronouns', 'bio', 'timezone', 'links', 'banner_color']);
        });
    }
};
