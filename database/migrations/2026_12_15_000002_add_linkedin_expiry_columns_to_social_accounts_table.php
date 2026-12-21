<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // who connected a linkedin profile (warned before its access runs out) and when they were warned
    public function up(): void
    {
        Schema::table('social_accounts', function (Blueprint $table) {
            $table->foreignId('connected_by')->nullable()->after('project_id')->constrained('users')->nullOnDelete();
            $table->dateTime('expiry_notified_at')->nullable()->after('token_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('social_accounts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('connected_by');
            $table->dropColumn('expiry_notified_at');
        });
    }
};
