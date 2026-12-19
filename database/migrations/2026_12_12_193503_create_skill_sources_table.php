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
        Schema::create('skill_sources', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('connector_credential_id')->nullable()->constrained()->nullOnDelete();
            $table->string('repo');
            $table->string('branch')->nullable();
            $table->string('path')->nullable();
            $table->boolean('is_shared')->default(true);
            $table->string('status', 32)->default('pending');
            $table->text('last_error')->nullable();
            $table->string('last_commit_sha', 64)->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->unsignedInteger('skills_count')->default(0);
            $table->boolean('two_way')->default(false);
            $table->json('sync_baseline')->nullable();
            $table->json('sync_conflicts')->nullable();
            $table->boolean('publish_once')->default(false);
            $table->boolean('repository_private')->nullable();
            $table->string('upstream_repo')->nullable();
            $table->string('upstream_branch')->nullable();
            $table->json('fork_request')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('skill_sources');
    }
};
