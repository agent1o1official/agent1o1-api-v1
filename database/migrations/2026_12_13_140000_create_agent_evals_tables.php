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
        Schema::create('agent_eval_suites', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('agent_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('run_on_publish')->default(true);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['agent_id', 'created_at']);
        });

        Schema::create('agent_eval_cases', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('suite_id')->constrained('agent_eval_suites')->cascadeOnDelete();
            $table->string('name');
            $table->text('input');
            $table->json('assertions');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['suite_id', 'position']);
        });

        Schema::create('agent_eval_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('suite_id')->constrained('agent_eval_suites')->cascadeOnDelete();
            $table->foreignUuid('agent_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('agent_version_id')->nullable()->constrained('agent_versions')->nullOnDelete();
            $table->string('status', 16)->default('running');
            $table->string('trigger', 16)->default('manual');
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('passed')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->boolean('regressed')->default(false);
            $table->text('error')->nullable();
            $table->foreignUuid('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['suite_id', 'created_at']);
        });

        Schema::create('agent_eval_results', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('eval_run_id')->constrained('agent_eval_runs')->cascadeOnDelete();
            $table->foreignUuid('case_id')->constrained('agent_eval_cases')->cascadeOnDelete();
            $table->foreignUuid('conversation_id')->nullable()->constrained('agent_threads')->nullOnDelete();
            $table->string('status', 16)->default('running');
            $table->longText('output')->nullable();
            $table->json('tool_calls')->nullable();
            $table->json('assertions')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->unique(['eval_run_id', 'case_id']);
            $table->index('conversation_id');
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::dropIfExists('agent_eval_results');
        Schema::dropIfExists('agent_eval_runs');
        Schema::dropIfExists('agent_eval_cases');
        Schema::dropIfExists('agent_eval_suites');
    }
};
