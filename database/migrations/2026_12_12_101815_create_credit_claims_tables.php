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
        Schema::create('free_credit_claims', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('workspace_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('email_hash')->nullable()->index();
            $table->string('oauth_hash')->nullable()->index();
            $table->string('network_hash')->nullable()->index();
            $table->string('decision', 20);
            $table->string('reason')->nullable();
            $table->timestamps();
        });

        Schema::create('trial_claims', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('workspace_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignUuid('subscription_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('email_hash')->nullable()->index();
            $table->string('oauth_hash')->nullable()->index();
            $table->string('card_fingerprint')->nullable()->index();
            $table->string('card_funding', 20)->nullable();
            $table->string('decision', 20);
            $table->string('reason')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trial_claims');
        Schema::dropIfExists('free_credit_claims');
    }
};
