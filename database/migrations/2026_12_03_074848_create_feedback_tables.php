<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feedback', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->string('title', 120);
            $table->text('description');
            $table->string('status', 30)->default('new');
            $table->string('page_url', 500)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('app_version', 64)->nullable();
            $table->timestamp('feature_consent_accepted_at')->nullable();
            $table->string('feature_consent_version', 64)->nullable();
            $table->text('admin_note')->nullable();
            $table->foreignId('duplicate_of_id')->nullable()->constrained('feedback')->nullOnDelete();
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'created_at']);
            $table->index(['type', 'status']);
        });

        Schema::create('feedback_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('feedback_id')->constrained('feedback')->cascadeOnDelete();
            $table->string('disk', 32);
            $table->string('path', 255);
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->unsignedInteger('size_bytes');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_attachments');
        Schema::dropIfExists('feedback');
    }
};
