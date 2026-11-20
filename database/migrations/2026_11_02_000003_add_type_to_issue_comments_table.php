<?php

use App\Enums\IssueCommentType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('issue_comments', function (Blueprint $table) {
            $table->string('type')->default(IssueCommentType::Message->value)->after('user_id');
            $table->boolean('is_internal')->default(false)->after('type');
            $table->json('meta')->nullable()->after('body');
            $table->text('body')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('issue_comments', function (Blueprint $table) {
            $table->dropColumn(['type', 'is_internal', 'meta']);
            $table->text('body')->nullable(false)->change();
        });
    }
};
