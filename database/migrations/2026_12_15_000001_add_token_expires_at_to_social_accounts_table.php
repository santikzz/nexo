<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // linkedin member tokens last 60 days; meta page tokens do not expire (null)
    public function up(): void
    {
        Schema::table('social_accounts', function (Blueprint $table) {
            $table->dateTime('token_expires_at')->nullable()->after('access_token');
        });
    }

    public function down(): void
    {
        Schema::table('social_accounts', function (Blueprint $table) {
            $table->dropColumn('token_expires_at');
        });
    }
};
