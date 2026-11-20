<?php

use App\Enums\InvoiceStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('ref')->unique();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->decimal('amount', 12, 2);
            // cached sum of payments; source of truth is the invoice_payments table.
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->string('status')->default(InvoiceStatus::Pending->value);
            $table->date('issued_at');
            $table->text('description')->nullable();
            $table->text('notes')->nullable();
            // list of task refs (e.g. ["100001","100002"]) for milestone tracking.
            $table->json('task_refs')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
