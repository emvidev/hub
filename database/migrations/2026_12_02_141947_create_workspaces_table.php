<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspaces', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('name');
            $table->char('currency', 3)->default('USD');
            $table->string('timezone')->default('UTC');
            $table->string('contact_email')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('brand_color', 7)->nullable();
            $table->text('payment_instructions')->nullable();
            $table->string('payment_link', 500)->nullable();
            $table->string('plan')->default('free');
            $table->boolean('client_reminders_enabled')->default(false);
            $table->timestamp('client_reminders_enabled_at')->nullable();
            $table->boolean('digest_enabled')->default(true);
            $table->boolean('invoice_reminders_enabled')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspaces');
    }
};
