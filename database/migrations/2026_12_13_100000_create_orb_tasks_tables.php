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
        Schema::create('orb_tasks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('thread_id')->nullable()->constrained('orb_threads')->nullOnDelete();
            $table->string('title');
            $table->text('instructions')->nullable();
            $table->string('status', 16)->default('active');
            $table->boolean('needs_input')->default(false);
            $table->string('origin', 16)->default('ask');
            $table->string('preset', 16)->nullable();
            $table->boolean('quiet')->default(false);
            $table->foreignUuid('trigger_id')->nullable()->constrained('triggers')->nullOnDelete();
            $table->timestamp('last_run_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'user_id', 'status']);
        });

        Schema::create('orb_task_steps', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('task_id')->constrained('orb_tasks')->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->string('title');
            $table->timestamp('done_at')->nullable();
            $table->timestamps();

            $table->index(['task_id', 'position']);
        });

        Schema::create('orb_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('schedules_paused_at')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'user_id']);
        });

        Schema::table('runtime_turns', function (Blueprint $table): void {
            $table->foreignUuid('run_id')->nullable()->index()->constrained('runs')->nullOnDelete();
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::table('runtime_turns', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('run_id');
        });

        Schema::dropIfExists('orb_settings');
        Schema::dropIfExists('orb_task_steps');
        Schema::dropIfExists('orb_tasks');
    }
};
