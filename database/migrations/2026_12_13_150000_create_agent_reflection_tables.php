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
        Schema::create('agent_reflection_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('agent_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(false);
            $table->string('cron')->default('0 22 * * *');
            $table->unsignedSmallInteger('min_conversations')->default(5);
            $table->text('extra_instructions')->nullable();
            $table->timestamp('reviewed_until')->nullable();
            $table->timestamp('next_run_at')->nullable();
            $table->timestamps();

            $table->index(['enabled', 'next_run_at']);
        });

        Schema::create('agent_reflection_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('agent_id')->constrained()->cascadeOnDelete();
            $table->string('status', 16)->default('running');
            $table->unsignedInteger('conversations_count')->default(0);
            $table->unsignedInteger('reflections_count')->default(0);
            $table->text('skip_reason')->nullable();
            $table->text('error')->nullable();
            $table->foreignUuid('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['agent_id', 'created_at']);
        });

        Schema::create('agent_reflections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('agent_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('run_id')->constrained('agent_reflection_runs')->cascadeOnDelete();
            $table->string('type', 24);
            $table->string('title');
            $table->text('rationale');
            $table->text('proposed_text')->nullable();
            $table->foreignUuid('target_skill_id')->nullable()->constrained('skills')->nullOnDelete();
            $table->json('evidence')->nullable();
            $table->unsignedTinyInteger('confidence')->default(0);
            $table->unsignedInteger('support_count')->default(0);
            $table->string('status', 16)->default('pending');
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['agent_id', 'status', 'created_at']);
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::dropIfExists('agent_reflections');
        Schema::dropIfExists('agent_reflection_runs');
        Schema::dropIfExists('agent_reflection_settings');
    }
};
