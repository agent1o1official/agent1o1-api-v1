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
        Schema::create('folders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('parent_id')->nullable();
            $table->string('type', 16)->default('workflow');
            $table->string('name');
            $table->string('color', 7)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['workspace_id', 'type', 'parent_id']);
        });

        Schema::table('folders', function (Blueprint $table): void {
            $table->foreign('parent_id')->references('id')->on('folders')->nullOnDelete();
        });

        Schema::create('tags', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('color', 7)->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'name']);
        });

        Schema::create('workflows', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('folder_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->string('status', 16)->default('draft');
            $table->uuid('current_version_id')->nullable();
            $table->boolean('has_unpublished_changes')->default(false);
            $table->unsignedInteger('graph_version')->default(0);
            $table->json('input_schema')->nullable();
            $table->boolean('is_internal')->default(false);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['workspace_id', 'slug']);
        });

        Schema::create('workflow_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workflow_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('graph');
            $table->json('editor_graph')->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignUuid('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['workflow_id', 'version']);
        });

        Schema::table('workflows', function (Blueprint $table): void {
            $table->foreign('current_version_id')->references('id')->on('workflow_versions')->nullOnDelete();
        });

        Schema::create('workflow_nodes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workflow_id')->constrained()->cascadeOnDelete();
            $table->string('key');
            $table->string('type');
            $table->json('config')->nullable();
            $table->json('position')->nullable();
            $table->json('pinned_data')->nullable();
            $table->timestamp('pinned_at')->nullable();
            $table->foreignUuid('pinned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['workflow_id', 'key']);
        });

        Schema::create('workflow_edges', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workflow_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignUuid('from_node_id')->constrained('workflow_nodes')->cascadeOnDelete();
            $table->foreignUuid('to_node_id')->index()->constrained('workflow_nodes')->cascadeOnDelete();
            $table->string('condition')->nullable();
            $table->timestamps();

            $table->unique(['from_node_id', 'to_node_id', 'condition']);
        });

        Schema::create('tag_workflow', function (Blueprint $table): void {
            $table->foreignUuid('tag_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workflow_id')->index()->constrained()->cascadeOnDelete();

            $table->primary(['tag_id', 'workflow_id']);
        });

        Schema::create('workflow_favorites', function (Blueprint $table): void {
            $table->foreignUuid('workflow_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->index()->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['workflow_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workflow_favorites');
        Schema::dropIfExists('tag_workflow');
        Schema::dropIfExists('workflow_edges');
        Schema::dropIfExists('workflow_nodes');
        Schema::table('workflows', function (Blueprint $table): void {
            $table->dropForeign(['current_version_id']);
        });
        Schema::dropIfExists('workflow_versions');
        Schema::dropIfExists('workflows');
        Schema::dropIfExists('tags');
        Schema::dropIfExists('folders');
    }
};
