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
        Schema::create('referral_programs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedSmallInteger('claim_hours')->default(24);
            $table->unsignedSmallInteger('hold_days')->default(14);
            $table->boolean('manual_approval')->default(false);
            $table->unsignedInteger('monthly_credit_cap')->nullable();
            $table->unsignedInteger('monthly_referral_limit')->nullable();
            $table->unsignedSmallInteger('min_account_age_days')->default(0);
            $table->boolean('block_same_domain')->default(true);
            $table->unsignedSmallInteger('network_daily_limit')->default(5);
            $table->timestamps();
        });

        Schema::create('referral_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('program_id')->constrained('referral_programs')->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->string('trigger', 24);
            $table->string('recipient', 16);
            $table->string('reward', 16);
            $table->unsignedInteger('credits')->nullable();
            $table->foreignUuid('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('days')->nullable();
            $table->unsignedSmallInteger('milestone')->nullable();
            $table->unsignedSmallInteger('max_per_person')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['program_id', 'trigger']);
        });

        Schema::create('referral_codes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('code', 32)->unique();
            $table->boolean('is_active')->default(true);
            $table->foreignUuid('reward_workspace_id')->nullable()->constrained('workspaces')->nullOnDelete();
            $table->unsignedInteger('visits')->default(0);
            $table->timestamps();
        });

        Schema::create('referrals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('program_id')->constrained('referral_programs')->cascadeOnDelete();
            $table->foreignUuid('referrer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('referred_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('status', 16)->default('pending');
            $table->string('rejection_reason')->nullable();
            $table->string('network_hash', 64)->nullable();
            $table->json('source')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamps();

            $table->index(['referrer_id', 'status']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('referral_rewards', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('referral_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUuid('rule_id')->nullable()->constrained('referral_rules')->nullOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->nullable()->constrained()->nullOnDelete();
            $table->string('trigger', 24);
            $table->string('reward', 16);
            $table->unsignedInteger('credits')->nullable();
            $table->foreignUuid('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('days')->nullable();
            $table->string('status', 20);
            $table->timestamp('grant_after')->nullable();
            $table->timestamp('granted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('reason')->nullable();
            $table->foreignUuid('credit_grant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('plan_grant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('idempotency_key')->unique();
            $table->timestamps();

            $table->index(['status', 'grant_after']);
            $table->index(['user_id', 'created_at']);
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::dropIfExists('referral_rewards');
        Schema::dropIfExists('referrals');
        Schema::dropIfExists('referral_codes');
        Schema::dropIfExists('referral_rules');
        Schema::dropIfExists('referral_programs');
    }
};
