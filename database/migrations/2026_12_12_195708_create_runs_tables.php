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
        Schema::create('runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->uuidMorphs('runnable');
            $table->uuid('workflow_id')->nullable()->index();
            $table->uuid('workflow_version_id')->nullable()->index();
            $table->foreignUuid('parent_run_id')->nullable()->index();
            $table->uuid('parent_node_id')->nullable();
            $table->unsignedInteger('loop_index')->nullable();
            $table->uuid('environment_id')->nullable();
            $table->string('status', 32)->default('pending');
            $table->string('trigger_type')->default('manual');
            $table->json('input')->nullable();
            $table->json('output')->nullable();
            $table->text('error')->nullable();
            $table->foreignUuid('triggered_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->foreignUuid('retried_from_run_id')->nullable()->index();
            $table->json('agent_context')->nullable();
            $table->string('entry_node_key')->nullable();
            $table->json('breakpoints')->nullable();
            $table->boolean('step_through')->default(false);
            $table->unsignedBigInteger('credits_accrued')->default(0);
            $table->timestamps();

            $table->index(['workspace_id', 'status']);
            $table->index(['workspace_id', 'created_at']);
            $table->index(['parent_node_id', 'loop_index']);
        });

        Schema::table('runs', function (Blueprint $table): void {
            $table->foreign('parent_run_id')->references('id')->on('runs')->nullOnDelete();
            $table->foreign('retried_from_run_id')->references('id')->on('runs')->nullOnDelete();
        });

        Schema::create('node_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('run_id')->constrained('runs')->cascadeOnDelete();
            $table->string('key');
            $table->string('type');
            $table->string('status', 32)->default('pending');
            $table->json('input')->nullable();
            $table->json('output')->nullable();
            $table->text('error')->nullable();
            $table->json('usage')->nullable();
            $table->unsignedInteger('attempt')->default(1);
            $table->unsignedInteger('max_attempts')->default(1);
            $table->unsignedInteger('retry_delay_seconds')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->string('callback_token')->nullable()->unique();
            $table->timestamp('callback_expires_at')->nullable()->index();
            $table->json('state')->nullable();
            $table->boolean('pending_advance')->default(false);
            $table->timestamps();

            $table->unique(['run_id', 'key']);
            $table->index(['run_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('node_runs');
        Schema::dropIfExists('runs');
    }
};
