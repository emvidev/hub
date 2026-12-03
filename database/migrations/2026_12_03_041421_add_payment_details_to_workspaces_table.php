<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->text('payment_instructions')->nullable()->after('contact_email');
            $table->string('payment_link', 500)->nullable()->after('payment_instructions');
        });
    }

    public function down(): void
    {
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->dropColumn(['payment_instructions', 'payment_link']);
        });
    }
};
