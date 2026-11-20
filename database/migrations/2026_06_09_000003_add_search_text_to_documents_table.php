<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            // plain text extracted from rich content blocks or uploaded files,
            // kept in sync by the model and the ExtractDocumentText job. feeds
            // the search index; never exposed to the frontend.
            $table->longText('search_text')->nullable()->after('content');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn('search_text');
        });
    }
};
