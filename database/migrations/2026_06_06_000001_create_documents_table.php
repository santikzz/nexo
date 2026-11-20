<?php

use App\Enums\DocumentType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            // null project = a personal document owned by its creator and shared
            // through the document_user pivot (invites) rather than the role matrix.
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type')->default(DocumentType::Rich->value);
            $table->string('title');

            // rich documents store BlockNote block JSON; file documents store the raw
            // relative path on the media disk plus the original filename/metadata.
            $table->longText('content')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->nullable();

            // per-document visibility matrix for assigned project members/guests
            // (project documents only). admins and the creator always have full
            // access regardless of these. default: members read/write, guests none.
            $table->boolean('member_read')->default(true);
            $table->boolean('member_write')->default(true);
            $table->boolean('guest_read')->default(false);
            $table->boolean('guest_write')->default(false);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
