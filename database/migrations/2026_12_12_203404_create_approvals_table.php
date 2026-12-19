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
        Schema::create('approvals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('source', 32);
            $table->nullableUuidMorphs('subject');
            $table->foreignUuid('run_id')->nullable()->index()->constrained()->cascadeOnDelete();
            $table->foreignUuid('node_run_id')->nullable()->index()->constrained()->cascadeOnDelete();
            $table->string('dedupe_key')->nullable()->unique();
            $table->string('title', 300);
            $table->text('summary')->nullable();
            $table->string('destination', 500)->nullable();
            $table->json('recipients')->nullable();
            $table->text('content_preview')->nullable();
            $table->json('payload')->nullable();
            $table->json('form')->nullable();
            $table->string('recommendation', 16)->nullable();
            $table->text('recommendation_reason')->nullable();
            $table->json('safety_verdict')->nullable();
            $table->json('approver_ids')->nullable();
            $table->string('status', 16)->default('pending');
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('requested_at');
            $table->timestamp('expires_at')->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->json('decision_inputs')->nullable();
            $table->string('decision_channel', 32)->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'status', 'requested_at']);
            $table->index(['status', 'expires_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('approvals');
    }
};
