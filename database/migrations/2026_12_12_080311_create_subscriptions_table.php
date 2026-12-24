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
        Schema::create('billing_customers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('gateway', 32);
            $table->string('gateway_customer_id');
            $table->timestamps();

            $table->unique(['workspace_id', 'gateway']);
            $table->unique(['gateway', 'gateway_customer_id']);
        });

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('plan_id')->index()->nullable()->constrained()->nullOnDelete();
            $table->string('gateway', 32);
            $table->string('gateway_id');
            $table->string('gateway_customer_id')->nullable();
            $table->string('gateway_price')->nullable();
            $table->string('status', 32);
            $table->string('interval', 16)->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('current_period_starts_at')->nullable();
            $table->timestamp('current_period_ends_at')->nullable();
            $table->timestamps();

            $table->unique(['gateway', 'gateway_id']);
            $table->index(['workspace_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('billing_customers');
    }
};
