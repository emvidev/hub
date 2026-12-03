<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('charges', function (Blueprint $table): void {
            $table->string('invoice_number', 50)->nullable()->after('notes');
        });

        Schema::table('workspaces', function (Blueprint $table): void {
            $table->boolean('invoice_reminders_enabled')->default(false)->after('digest_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('charges', function (Blueprint $table): void {
            $table->dropColumn('invoice_number');
        });

        Schema::table('workspaces', function (Blueprint $table): void {
            $table->dropColumn('invoice_reminders_enabled');
        });
    }
};
