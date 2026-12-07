<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->boolean('accepts_payment_links')->default(false)->after('payment_link');
        });

        DB::table('workspaces')
            ->whereNotNull('payment_link')
            ->whereRaw("TRIM(payment_link) != ''")
            ->update(['accepts_payment_links' => true]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropColumn('accepts_payment_links');
        });
    }
};
