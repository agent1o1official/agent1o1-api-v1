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
        Schema::create('usage_periods', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('subscription_id')->index()->nullable()->constrained()->nullOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->unsignedInteger('credits_used')->default(0);
            $table->unsignedInteger('credits_limit')->nullable();
            $table->unsignedInteger('overage_credits_used')->default(0);
            $table->unsignedInteger('overage_credits_billed')->default(0);
            $table->json('notified_thresholds')->nullable();
            $table->timestamp('out_of_credits_notified_at')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'starts_at']);
            $table->index(['workspace_id', 'ends_at']);
        });

        Schema::create('credit_grants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('usage_period_id')->index()->nullable()->constrained()->nullOnDelete();
            $table->string('source', 20);
            $table->unsignedInteger('amount');
            $table->unsignedInteger('remaining');
            $table->unsignedSmallInteger('priority');
            $table->timestamp('starts_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoke_reason')->nullable();
            $table->nullableUuidMorphs('reference');
            $table->string('payment_reference')->nullable()->index();
            $table->string('idempotency_key')->unique();
            $table->foreignUuid('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'expires_at', 'priority']);
        });

        Schema::create('credit_transactions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('usage_period_id')->index()->nullable()->constrained()->nullOnDelete();
            $table->string('source_type');
            $table->string('source_id');
            $table->unsignedInteger('credits');
            $table->unsignedInteger('overage_credits')->default(0);
            $table->unsignedInteger('debt_credits')->default(0);
            $table->string('reason')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'created_at']);
            $table->unique(['source_type', 'source_id']);
        });

        Schema::create('credit_grant_allocations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('credit_transaction_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('credit_grant_id')->index()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('credits');
            $table->timestamps();

            $table->unique(['credit_transaction_id', 'credit_grant_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('credit_grant_allocations');
        Schema::dropIfExists('credit_transactions');
        Schema::dropIfExists('credit_grants');
        Schema::dropIfExists('usage_periods');
    }
};
