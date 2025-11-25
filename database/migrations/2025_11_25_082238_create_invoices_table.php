<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->char('id', 26)->primary();
            $table->string('prefix', 20);
            $table->string('number', 50);
            $table->string('currency', 10);
            $table->char('website_id', 26);
            $table->string('type', 50);
            $table->date('due_date')->nullable();
            $table->json('client_meta')->nullable();
            $table->string('status', 50);
            $table->timestamps();

            $table->unique(['prefix', 'number', 'website_id']);
            $table->foreign('website_id')->references('id')->on('websites')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
