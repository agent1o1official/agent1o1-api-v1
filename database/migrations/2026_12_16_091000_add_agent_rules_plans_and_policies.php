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
        Schema::table('agents', function (Blueprint $table): void {
            $table->boolean('test_mode')->default(false);
        });

        Schema::table('agent_tools', function (Blueprint $table): void {
            $table->json('rule')->nullable();
        });

        Schema::table('approvals', function (Blueprint $table): void {
            $table->json('edited_arguments')->nullable();
        });

        Schema::create('agent_policies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('max_autonomy', 16)->nullable();
            $table->boolean('allow_destructive_on_autopilot')->default(false);
            $table->json('guardrails')->nullable();
            $table->unsignedInteger('approval_expires_minutes')->nullable();
            $table->timestamps();
        });

        Schema::create('agent_plans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('conversation_id')->constrained('agent_threads')->cascadeOnDelete();
            $table->text('goal');
            $table->json('steps');
            $table->string('status', 16)->default('active');
            $table->timestamps();

            $table->index(['conversation_id', 'status']);
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::dropIfExists('agent_plans');
        Schema::dropIfExists('agent_policies');

        Schema::table('approvals', function (Blueprint $table): void {
            $table->dropColumn('edited_arguments');
        });

        Schema::table('agent_tools', function (Blueprint $table): void {
            $table->dropColumn('rule');
        });

        Schema::table('agents', function (Blueprint $table): void {
            $table->dropColumn('test_mode');
        });
    }
};
