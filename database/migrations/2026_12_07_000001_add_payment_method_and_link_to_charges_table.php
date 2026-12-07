<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('charges', function (Blueprint $table): void {
            $table->string('payment_method', 16)->nullable()->after('invoice_number_set_at');
            $table->string('payment_link', 500)->nullable()->after('payment_method');
        });
    }

    public function down(): void
    {
        Schema::table('charges', function (Blueprint $table): void {
            $table->dropColumn(['payment_method', 'payment_link']);
        });
    }
};
