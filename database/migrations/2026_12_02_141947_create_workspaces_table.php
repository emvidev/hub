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
            $table->char('country_code', 2)->nullable();
            $table->string('contact_email')->nullable();
            $table->string('plan')->default('free');
            $table->boolean('client_reminders_enabled')->default(false);
            $table->boolean('digest_enabled')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspaces');
    }
};
