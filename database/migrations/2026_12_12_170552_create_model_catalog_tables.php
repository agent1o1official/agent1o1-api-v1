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
        Schema::create('model_catalog', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('slug')->unique();
            $table->string('display_name');
            $table->string('brand');
            $table->string('description', 500)->nullable();
            $table->json('capabilities')->nullable();
            $table->json('strengths')->nullable();
            $table->string('speed')->nullable();
            $table->unsignedTinyInteger('cost_tier')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_internal')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('retires_at')->nullable();
            $table->string('replacement_slug')->nullable();
            $table->foreignUuid('min_plan_id')->nullable()->constrained('plans')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('model_routes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('model_catalog_id')->constrained('model_catalog')->cascadeOnDelete();
            $table->string('execution_provider');
            $table->string('execution_model_id');
            $table->string('member_label', 60)->nullable();
            $table->boolean('member_selectable')->default(true);
            $table->unsignedInteger('priority')->default(0);
            $table->boolean('is_enabled')->default(true);
            $table->json('options')->nullable();
            $table->unsignedInteger('failure_count')->default(0);
            $table->timestamp('last_failed_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->boolean('last_check_ok')->nullable();
            $table->unsignedInteger('last_check_latency_ms')->nullable();
            $table->string('last_check_message', 500)->nullable();
            $table->timestamps();

            $table->unique(['model_catalog_id', 'execution_provider', 'execution_model_id'], 'model_routes_unique_route');
            $table->index(['model_catalog_id', 'is_enabled', 'priority']);
        });

        Schema::create('model_prices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('provider');
            $table->string('model_id');
            $table->decimal('input_per_mtok', 12, 6);
            $table->decimal('output_per_mtok', 12, 6);
            $table->decimal('cache_read_per_mtok', 12, 6)->nullable();
            $table->decimal('cache_write_per_mtok', 12, 6)->nullable();
            $table->unsignedInteger('long_context_threshold')->nullable();
            $table->decimal('long_input_per_mtok', 12, 6)->nullable();
            $table->decimal('long_output_per_mtok', 12, 6)->nullable();
            $table->string('source')->default('estimate');
            $table->string('status')->default('unverified');
            $table->timestamp('verified_at')->nullable();
            $table->string('verified_by')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->unique(['provider', 'model_id']);
        });

        Schema::create('model_price_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('model_price_id')->nullable()->constrained('model_prices')->nullOnDelete();
            $table->string('provider');
            $table->string('model_id');
            $table->unsignedInteger('version');
            $table->decimal('input_per_mtok', 12, 6);
            $table->decimal('output_per_mtok', 12, 6);
            $table->decimal('cache_read_per_mtok', 12, 6)->nullable();
            $table->decimal('cache_write_per_mtok', 12, 6)->nullable();
            $table->unsignedInteger('long_context_threshold')->nullable();
            $table->decimal('long_input_per_mtok', 12, 6)->nullable();
            $table->decimal('long_output_per_mtok', 12, 6)->nullable();
            $table->string('status');
            $table->string('source');
            $table->string('changed_by')->nullable();
            $table->timestamp('effective_from');
            $table->timestamp('effective_to')->nullable();
            $table->timestamps();

            $table->index(['provider', 'model_id', 'effective_from']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('model_price_versions');
        Schema::dropIfExists('model_prices');
        Schema::dropIfExists('model_routes');
        Schema::dropIfExists('model_catalog');
    }
};
