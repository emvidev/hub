<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_payments', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('workspace_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('workspace_name');
            $table->string('payer_name')->nullable();
            $table->string('payer_email')->nullable();
            $table->string('order_number', 64)->unique();
            $table->unsignedTinyInteger('months');
            $table->unsignedInteger('amount_idr');
            $table->string('status', 10)->default('pending');
            $table->text('payment_url')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('paid_at')->nullable();
            $table->string('payment_channel', 50)->nullable();
            $table->timestamp('pro_until')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_payments');
    }
};
