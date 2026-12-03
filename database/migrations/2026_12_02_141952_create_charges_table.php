<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('charges', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('purchase_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sequence')->default(0);
            $table->string('kind', 20)->default('recurring');
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->date('due_date')->nullable();
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignUlid('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->text('notes')->nullable();
            $table->string('invoice_number', 50)->nullable();
            $table->timestamp('invoice_number_set_at')->nullable();
            $table->timestamp('invoice_sent_at')->nullable();
            $table->timestamps();

            $table->unique(['purchase_id', 'sequence']);
            $table->index(['workspace_id', 'paid_at', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('charges');
    }
};
