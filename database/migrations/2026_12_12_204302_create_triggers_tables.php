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
        Schema::create('triggers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->index()->constrained()->cascadeOnDelete();
            $table->uuidMorphs('target');
            $table->string('type', 16);
            $table->string('preset_key')->nullable();
            $table->json('config')->nullable();
            $table->string('token', 64)->nullable()->unique();
            $table->text('signing_secret')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('disabled_reason', 20)->nullable();
            $table->foreignUuid('credential_id')->nullable()->index()->constrained('connector_credentials')->nullOnDelete();
            $table->json('poll_cursor')->nullable();
            $table->unsignedInteger('consecutive_failure_count')->default(0);
            $table->unsignedInteger('consecutive_skip_count')->default(0);
            $table->timestamp('last_run_at')->nullable();
            $table->timestamp('next_run_at')->nullable();
            $table->timestamp('next_poll_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('trigger_node_key')->nullable();
            $table->timestamps();

            $table->index(['type', 'is_active', 'next_run_at']);
            $table->index(['type', 'is_active', 'next_poll_at']);
            $table->unique(['target_type', 'target_id', 'trigger_node_key']);
        });

        Schema::create('trigger_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('trigger_id')->constrained()->cascadeOnDelete();
            $table->string('source', 16);
            $table->string('status', 16)->default('queued');
            $table->foreignUuid('run_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->json('payload')->nullable();
            $table->text('payload_snippet')->nullable();
            $table->json('headers')->nullable();
            $table->text('error')->nullable();
            $table->string('delivery_id')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('duplicate_count')->default(0);
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['trigger_id', 'delivery_id']);
            $table->index(['trigger_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trigger_events');
        Schema::dropIfExists('triggers');
    }
};
