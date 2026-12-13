<?php

declare(strict_types=1);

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
        Schema::create('workflow_builder_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workflow_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->string('title')->default('Untitled workflow');
            $table->json('draft_graph')->nullable();
            $table->unsignedInteger('draft_lock_version')->default(0);
            $table->string('status', 20)->default('active');
            $table->string('workflow_graph_hash', 64)->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'user_id', 'status']);
            $table->index(['workspace_id', 'status']);
        });

        Schema::create('workflow_builder_draft_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('session_id')->constrained('workflow_builder_sessions')->cascadeOnDelete();
            $table->foreignUuid('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('graph_snapshot');
            $table->string('label')->nullable();
            $table->timestamps();

            $table->index(['session_id', 'created_at']);
        });

        Schema::create('workflow_builder_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('session_id')->constrained('workflow_builder_sessions')->cascadeOnDelete();
            $table->foreignUuid('draft_version_id')->nullable()->constrained('workflow_builder_draft_versions')->nullOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('model_catalog_id')->nullable()->constrained('model_catalog')->nullOnDelete();
            $table->string('role', 20);
            $table->string('mode', 16)->default('build');
            $table->longText('content');
            $table->json('actions')->nullable();
            $table->json('context')->nullable();
            $table->string('processing_status', 20)->default('completed');
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['session_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workflow_builder_messages');
        Schema::dropIfExists('workflow_builder_draft_versions');
        Schema::dropIfExists('workflow_builder_sessions');
    }
};
