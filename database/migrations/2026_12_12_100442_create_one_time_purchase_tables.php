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
        Schema::create('credit_pack_definitions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key')->unique();
            $table->string('label');
            $table->unsignedInteger('credits');
            $table->unsignedInteger('price_cents');
            $table->string('badge', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('credit_packs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('purchased_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('pack_key');
            $table->unsignedInteger('credits_amount');
            $table->unsignedInteger('price_cents');
            $table->string('currency', 3);
            $table->string('gateway', 32)->nullable();
            $table->string('checkout_reference')->nullable()->index();
            $table->string('payment_reference')->nullable()->index();
            $table->string('status')->default('pending');
            $table->timestamp('purchased_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'status']);
        });

        Schema::create('plan_grants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('plan_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignUuid('purchased_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source');
            $table->string('status')->default('pending');
            $table->unsignedInteger('price_cents')->default(0);
            $table->string('currency', 3);
            $table->string('gateway', 32)->nullable();
            $table->string('checkout_reference')->nullable()->index();
            $table->string('payment_reference')->nullable()->index();
            $table->timestamp('granted_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plan_grants');
        Schema::dropIfExists('credit_packs');
        Schema::dropIfExists('credit_pack_definitions');
    }
};
