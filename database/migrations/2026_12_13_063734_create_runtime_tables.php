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
        Schema::create('runtime_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('host', 40);
            $table->string('host_id', 64)->nullable();
            $table->string('title')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();

            $table->index(['host', 'host_id']);
            $table->index(['workspace_id', 'last_activity_at']);
        });

        Schema::create('runtime_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('session_id')->constrained('runtime_sessions')->cascadeOnDelete();
            $table->uuid('turn_id')->nullable()->index();
            $table->string('role', 16);
            $table->longText('content');
            $table->json('tool_calls')->nullable();
            $table->json('tool_results')->nullable();
            $table->json('usage')->nullable();
            $table->timestamps();

            $table->index(['session_id', 'created_at']);
        });

        Schema::create('runtime_turns', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('session_id')->constrained('runtime_sessions')->cascadeOnDelete();
            $table->foreignUuid('user_message_id')->constrained('runtime_messages')->cascadeOnDelete();
            $table->foreignUuid('reply_message_id')->nullable()->constrained('runtime_messages')->nullOnDelete();
            $table->string('status', 24);
            $table->string('model')->nullable();
            $table->unsignedInteger('credits')->default(0);
            $table->json('usage')->nullable();
            $table->string('error_code', 40)->nullable();
            $table->text('error')->nullable();
            $table->timestamp('cancel_requested_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['session_id', 'status']);
            $table->index(['status', 'started_at']);
        });

        Schema::create('runtime_tool_calls', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('turn_id')->constrained('runtime_turns')->cascadeOnDelete();
            $table->foreignUuid('session_id')->constrained('runtime_sessions')->cascadeOnDelete();
            $table->string('tool_call_id');
            $table->string('tool');
            $table->json('arguments')->nullable();
            $table->longText('result')->nullable();
            $table->string('status', 24);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['turn_id', 'tool_call_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('runtime_tool_calls');
        Schema::dropIfExists('runtime_turns');
        Schema::dropIfExists('runtime_messages');
        Schema::dropIfExists('runtime_sessions');
    }
};
