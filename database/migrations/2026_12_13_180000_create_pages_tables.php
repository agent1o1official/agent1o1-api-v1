<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Run the migrations. */
    public function up(): void
    {
        Schema::create('pages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workflow_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->json('content');
            $table->json('published_content')->nullable();
            $table->json('variant_content')->nullable();
            $table->json('published_variant_content')->nullable();
            $table->unsignedTinyInteger('variant_split')->default(50);
            $table->timestamp('published_at')->nullable();
            $table->foreignUuid('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('access', 16)->default('workspace');
            $table->string('password')->nullable();
            $table->string('public_token', 48)->unique();
            $table->boolean('is_enabled')->default(true);
            $table->unsignedInteger('max_runs_per_day')->nullable();
            $table->string('share_title', 120)->nullable();
            $table->string('share_description', 300)->nullable();
            $table->string('share_image_url', 2048)->nullable();
            $table->boolean('hide_from_search')->default(false);
            $table->unsignedInteger('draft_revision')->default(0);
            $table->timestamps();

            $table->index(['workspace_id', 'updated_at']);
        });

        Schema::create('page_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('page_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('kind', 32);
            $table->string('label', 120)->nullable();
            $table->json('content');
            $table->json('variant_content')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['page_id', 'number']);
        });

        Schema::create('page_sections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 120);
            $table->json('block');
            $table->timestamps();

            $table->index(['workspace_id', 'updated_at']);
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::dropIfExists('page_sections');
        Schema::dropIfExists('page_versions');
        Schema::dropIfExists('pages');
    }
};
