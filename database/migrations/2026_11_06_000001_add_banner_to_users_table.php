<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // profile banner image; banner_color stays as the fallback
        Schema::table('users', function (Blueprint $table) {
            $table->string('banner')->nullable()->after('banner_color');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('banner');
        });
    }
};
