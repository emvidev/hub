<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_settings', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('workspace_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(false);
            $table->timestamp('consent_accepted_at')->nullable();
            $table->string('consent_version', 32)->nullable();
            $table->foreignUlid('consent_accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('prefix', 20)->default('INV-');
            $table->string('number_format', 20)->default('prefix_year_seq');
            $table->unsignedTinyInteger('sequence_padding')->default(4);
            $table->string('sequence_reset', 10)->default('yearly');
            $table->unsignedInteger('next_sequence')->default(1);
            $table->string('sequence_period', 7)->nullable();
            $table->string('business_name', 255)->nullable();
            $table->text('business_address')->nullable();
            $table->string('business_phone', 50)->nullable();
            $table->string('registration_number', 100)->nullable();
            $table->text('footer_note')->nullable();
            $table->boolean('show_logo')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_settings');
    }
};
